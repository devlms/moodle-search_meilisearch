<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace search_meilisearch;

use core_search\manager;

/**
 * Moodle global search on a Meilisearch server.
 *
 * Documents are stored in one Meilisearch index whose primary key is Moodle's document id. Meilisearch processes
 * writes in the background (tasks); searches see them once processed, usually within a second.
 *
 * @package    search_meilisearch
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class engine extends \core_search\engine {
    /** @var string[] fields people search in */
    private const SEARCHABLE = ['title', 'content', 'description1', 'description2'];

    /** @var string[] fields used in filters */
    private const FILTERABLE = ['areaid', 'contextid', 'courseid', 'owneruserid', 'modified', 'itemid'];

    /** @var string[] Moodle fields stored as numbers, so number filters work */
    private const NUMERIC = ['itemid', 'contextid', 'courseid', 'owneruserid', 'userid', 'modified', 'type'];

    /** @var int how many pages of results to read while filling a page of results the user can see */
    private const MAX_PAGES = 5;

    /** @var int|null total of the last query */
    protected $totalresults = null;

    /** @var bool whether the index exists with our settings, checked once per request */
    private bool $indexready = false;

    /**
     * Nothing to install in PHP.
     *
     * @return bool
     */
    public function is_installed() {
        return true;
    }

    /**
     * The index name, as configured.
     *
     * @return string
     */
    private function index(): string {
        return (string)($this->config->indexname ?? 'moodle') ?: 'moodle';
    }

    /**
     * Call the Meilisearch API.
     *
     * @param string $method
     * @param string $path starting with /
     * @param mixed $body sent as JSON when not null
     * @return array [status code, decoded body]
     */
    private function call(string $method, string $path, $body = null): array {
        $url = rtrim((string)($this->config->serverurl ?? ''), '/') . $path;
        $options = ['headers' => ['Content-Type' => 'application/json'], 'timeout' => 30, 'http_errors' => false];
        if (!empty($this->config->apikey)) {
            $options['headers']['Authorization'] = 'Bearer ' . $this->config->apikey;
        }
        if ($body !== null) {
            $options['body'] = json_encode($body);
        }
        try {
            // The server URL is infrastructure set by site administrators, like the database host, and usually on
            // 127.0.0.1 or a private network, which Moodle's HTTP security blocks by default. Core's Solr engine does
            // not go through that check either.
            $response = (new \core\http_client(['ignoresecurity' => true]))->request($method, $url, $options);
        } catch (\Throwable $e) {
            return [0, ['message' => $e->getMessage()]];
        }
        return [$response->getStatusCode(), json_decode((string)$response->getBody(), true) ?? []];
    }

    /**
     * Call the API and throw on failure.
     *
     * @param string $method
     * @param string $path
     * @param mixed $body
     * @return array decoded body
     */
    private function call_ok(string $method, string $path, $body = null): array {
        [$status, $result] = $this->call($method, $path, $body);
        if ($status < 200 || $status >= 300) {
            throw new \core_search\engine_exception(
                'engineserverstatus',
                'search',
                '',
                ($result['message'] ?? '') . " (HTTP $status)"
            );
        }
        return $result;
    }

    /**
     * Create the index with the id primary key and our settings when it is missing.
     *
     * Meilisearch cannot guess the primary key of Moodle documents: areaid and contextid also end in "id".
     */
    private function ensure_index(): void {
        if ($this->indexready) {
            return;
        }
        [$status] = $this->call('GET', '/indexes/' . rawurlencode($this->index()));
        if ($status === 404) {
            $this->call_ok('POST', '/indexes', ['uid' => $this->index(), 'primaryKey' => 'id']);
            $this->call_ok('PATCH', '/indexes/' . rawurlencode($this->index()) . '/settings', [
                'searchableAttributes' => self::SEARCHABLE,
                'filterableAttributes' => self::FILTERABLE,
            ]);
        }
        $this->indexready = true;
    }

    /**
     * Whether the server answers, the key works and the index is usable.
     *
     * @return true|string
     */
    public function is_server_ready() {
        if (empty($this->config->serverurl)) {
            return get_string('noserverurl', 'search_meilisearch');
        }
        [$status, $health] = $this->call('GET', '/health');
        if ($status !== 200 || ($health['status'] ?? '') !== 'available') {
            return get_string('servernotready', 'search_meilisearch', $health['message'] ?? "HTTP $status");
        }
        [$status, $result] = $this->call('GET', '/indexes/' . rawurlencode($this->index()));
        if ($status === 401 || $status === 403) {
            return get_string('badkey', 'search_meilisearch', $result['message'] ?? "HTTP $status");
        }
        try {
            $this->ensure_index();
        } catch (\core_search\engine_exception $e) {
            return $e->getMessage();
        }
        return true;
    }

    /**
     * A Moodle document as stored in Meilisearch.
     *
     * @param \core_search\document $document
     * @return array
     */
    private function to_meili(\core_search\document $document): array {
        $doc = $document->export_for_engine();
        foreach (self::NUMERIC as $field) {
            if (isset($doc[$field])) {
                $doc[$field] = (int)$doc[$field];
            }
        }
        return $doc;
    }

    /**
     * Add or replace one document.
     *
     * @param \core_search\document $document
     * @param bool $fileindexing files are not indexed by this engine
     * @return bool
     */
    public function add_document($document, $fileindexing = false) {
        return $this->add_document_batch([$document], $fileindexing)[0] === 1;
    }

    /**
     * Documents are sent in batches.
     *
     * @return bool
     */
    public function supports_add_document_batch(): bool {
        return true;
    }

    /**
     * Add or replace documents in one request.
     *
     * @param \core_search\document[] $documents
     * @param bool $fileindexing
     * @return int[] added, failed, batches
     */
    public function add_document_batch(array $documents, bool $fileindexing = false): array {
        if (!$documents) {
            return [0, 0, 0];
        }
        try {
            $this->ensure_index();
            $this->call_ok(
                'POST',
                '/indexes/' . rawurlencode($this->index()) . '/documents?primaryKey=id',
                array_map(fn($document) => $this->to_meili($document), array_values($documents))
            );
        } catch (\core_search\engine_exception $e) {
            debugging('Meilisearch could not add documents: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return [0, count($documents), 1];
        }
        return [count($documents), 0, 1];
    }

    /**
     * Quote a string for a Meilisearch filter.
     *
     * @param string $value
     * @return string
     */
    private static function quote(string $value): string {
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"';
    }

    /**
     * Turn Moodle's search filters and the user's access into a Meilisearch filter.
     *
     * @param \stdClass $filters from the search form
     * @param array|bool $usercontexts true for everything, else area id => context ids the user can access
     * @param int $userid
     * @return string|null null when the user can access nothing that matches
     */
    public static function build_filter(\stdClass $filters, $usercontexts, int $userid): ?string {
        $parts = ['(owneruserid = ' . manager::NO_OWNER_ID . ' OR owneruserid = ' . $userid . ')'];

        if ($usercontexts !== true) {
            $contexts = [];
            foreach ((array)$usercontexts as $areaid => $areacontexts) {
                if (!empty($filters->areaids) && !in_array($areaid, $filters->areaids)) {
                    continue;
                }
                foreach ($areacontexts as $contextid) {
                    $contexts[(int)$contextid] = (int)$contextid;
                }
            }
            if (!$contexts) {
                return null;
            }
            sort($contexts);
            $parts[] = 'contextid IN [' . implode(', ', $contexts) . ']';
        }
        if (!empty($filters->areaids)) {
            $parts[] = 'areaid IN [' . implode(', ', array_map(fn($a) => self::quote((string)$a), $filters->areaids)) . ']';
        }
        if (!empty($filters->courseids)) {
            $parts[] = 'courseid IN [' . implode(', ', array_map('intval', $filters->courseids)) . ']';
        }
        if (!empty($filters->timestart)) {
            $parts[] = 'modified >= ' . (int)$filters->timestart;
        }
        if (!empty($filters->timeend)) {
            $parts[] = 'modified <= ' . (int)$filters->timeend;
        }
        return implode(' AND ', $parts);
    }

    /**
     * Search, keeping only results the user may see.
     *
     * @param \stdClass $filters
     * @param array|bool $usercontexts
     * @param int $limit
     * @return \core_search\document[]
     */
    public function execute_query($filters, $usercontexts, $limit = 0) {
        global $USER;

        if ($this->is_server_ready() !== true) {
            throw new \core_search\engine_exception('engineserverstatus', 'search');
        }
        $limit = $limit ?: manager::MAX_RESULTS;
        $this->totalresults = 0;
        $filter = self::build_filter($filters, $usercontexts, (int)$USER->id);
        if ($filter === null) {
            return [];
        }
        $title = !empty($filters->title) ? \core_text::strtolower(trim(str_replace('%', '', $filters->title))) : '';

        $docs = [];
        for ($page = 1; $page <= self::MAX_PAGES && count($docs) < $limit; $page++) {
            $result = $this->call_ok('POST', '/indexes/' . rawurlencode($this->index()) . '/search', [
                'q' => (string)($filters->q ?? ''),
                'filter' => $filter,
                'page' => $page,
                'hitsPerPage' => $limit,
            ]);
            if ($page === 1) {
                $this->totalresults = (int)($result['totalHits'] ?? 0);
            }
            foreach ($result['hits'] ?? [] as $hit) {
                if ($title !== '' && !str_contains(\core_text::strtolower((string)($hit['title'] ?? '')), $title)) {
                    $this->totalresults--;
                    continue;
                }
                $searcharea = $this->get_search_area($hit['areaid'] ?? '');
                if (!$searcharea) {
                    $this->totalresults--;
                    continue;
                }
                $access = $searcharea->check_access($hit['itemid']);
                if ($access === manager::ACCESS_DELETED) {
                    $this->delete_by_id($hit['id']);
                    $this->totalresults--;
                } else if ($access === manager::ACCESS_DENIED) {
                    $this->totalresults--;
                } else if ($access === manager::ACCESS_GRANTED && count($docs) < $limit) {
                    $docs[] = $this->to_document($searcharea, $hit);
                }
            }
            if ($page >= (int)($result['totalPages'] ?? 0)) {
                break;
            }
        }
        $this->totalresults = max($this->totalresults, count($docs));
        return $docs;
    }

    /**
     * Total of the last query, after access checks on the pages read.
     *
     * @return int
     */
    public function get_query_total_count() {
        return (int)$this->totalresults;
    }

    /**
     * Delete one document.
     *
     * @param string $id Moodle document id
     */
    public function delete_by_id($id) {
        $this->call('DELETE', '/indexes/' . rawurlencode($this->index()) . '/documents/' . rawurlencode((string)$id));
    }

    /**
     * Delete the documents of one area, or all documents.
     *
     * @param string|null $areaid
     */
    public function delete($areaid = null) {
        $index = '/indexes/' . rawurlencode($this->index());
        if ($areaid) {
            $this->call_ok('POST', "$index/documents/delete", ['filter' => 'areaid = ' . self::quote((string)$areaid)]);
        } else {
            $this->call_ok('DELETE', "$index/documents");
        }
    }

    /**
     * Delete the documents of a deleted context.
     *
     * @param int $oldcontextid
     * @return bool
     */
    public function delete_index_for_context(int $oldcontextid) {
        $this->call_ok(
            'POST',
            '/indexes/' . rawurlencode($this->index()) . '/documents/delete',
            ['filter' => 'contextid = ' . $oldcontextid]
        );
        return true;
    }

    /**
     * Delete the documents of a deleted course.
     *
     * @param int $oldcourseid
     * @return bool
     */
    public function delete_index_for_course(int $oldcourseid) {
        $this->call_ok(
            'POST',
            '/indexes/' . rawurlencode($this->index()) . '/documents/delete',
            ['filter' => 'courseid = ' . $oldcourseid]
        );
        return true;
    }

    /**
     * Wait until Meilisearch has processed every write sent to this index (tests, and the CLI).
     *
     * @param int $timeout seconds
     * @return bool false if tasks were still running at the timeout
     */
    public function wait_for_tasks(int $timeout = 30): bool {
        $path = '/tasks?indexUids=' . rawurlencode($this->index()) . '&statuses=enqueued,processing&limit=1';
        $end = microtime(true) + $timeout;
        do {
            [$status, $result] = $this->call('GET', $path);
            if ($status === 200 && empty($result['results'])) {
                return true;
            }
            usleep(100000);
        } while (microtime(true) < $end);
        return false;
    }

    /**
     * Remove the whole index (tests).
     */
    public function drop_index(): void {
        $this->call('DELETE', '/indexes/' . rawurlencode($this->index()));
        $this->indexready = false;
    }
}
