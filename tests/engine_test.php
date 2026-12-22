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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/search/tests/fixtures/testable_core_search.php');
require_once($CFG->dirroot . '/search/tests/fixtures/mock_search_area.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\search_meilisearch\engine::class)]
/**
 * Tests against a real Meilisearch server.
 *
 * Define TEST_SEARCH_MEILISEARCH_URL (and TEST_SEARCH_MEILISEARCH_KEY if the server has a master key) in config.php.
 *
 * @package    search_meilisearch
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \search_meilisearch\engine
 */
final class engine_test extends \advanced_testcase {
    /** @var \testable_core_search */
    private $search;

    /** @var engine */
    private $engine;

    /** @var \core_search_generator|null */
    private $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        if (!defined('TEST_SEARCH_MEILISEARCH_URL')) {
            $this->markTestSkipped('Define TEST_SEARCH_MEILISEARCH_URL in config.php to run the Meilisearch tests.');
        }
        set_config('enableglobalsearch', true);
        set_config('searchengine', 'meilisearch');
        set_config('serverurl', TEST_SEARCH_MEILISEARCH_URL, 'search_meilisearch');
        set_config('apikey', defined('TEST_SEARCH_MEILISEARCH_KEY') ? TEST_SEARCH_MEILISEARCH_KEY : '', 'search_meilisearch');
        set_config('indexname', 'moodletest_' . random_string(8), 'search_meilisearch');

        $this->generator = self::getDataGenerator()->get_plugin_generator('core_search');
        $this->generator->setup();
        $this->engine = new engine();
        $this->search = \testable_core_search::instance($this->engine);
        $areaid = \core_search\manager::generate_areaid('core_mocksearch', 'mock_search_area');
        $this->search->add_search_area($areaid, new \core_mocksearch\search\mock_search_area());
        $this->setAdminUser();
        $this->assertTrue($this->engine->is_server_ready());
    }

    protected function tearDown(): void {
        if ($this->generator) {
            $this->engine->drop_index();
            $this->generator->teardown();
            $this->generator = null;
        }
        parent::tearDown();
    }

    /**
     * Index pending records and wait until Meilisearch has processed them.
     */
    private function index(): void {
        $this->search->index();
        $this->engine->wait_for_tasks();
    }

    /**
     * Search and return result titles.
     *
     * @param array $query
     * @return string[]
     */
    private function titles(array $query): array {
        $results = $this->search->search((object)$query);
        return array_map(fn($doc) => $doc->get('title'), $results);
    }

    public function test_the_server_and_its_index_are_ready(): void {
        $this->assertTrue($this->engine->is_installed());
        $this->assertTrue($this->engine->is_server_ready());
    }

    public function test_indexed_records_are_found_by_their_words(): void {
        $this->generator->create_record((object)['title' => 'Photosynthesis notes', 'content' => 'Plants turn light into sugar']);
        $this->generator->create_record((object)['title' => 'Essay rubric', 'content' => 'How essays are marked']);
        $this->index();

        $this->assertSame(['Photosynthesis notes'], $this->titles(['q' => 'light sugar']));
        $this->assertSame(1, $this->engine->get_query_total_count());
        $this->assertSame(['Essay rubric'], $this->titles(['q' => 'rubric']));
        $this->assertCount(2, $this->titles(['q' => '']));
    }

    public function test_filters_on_title_course_area_and_dates(): void {
        $this->generator->create_record((object)['title' => 'Old one', 'content' => 'week', 'timemodified' => 1000]);
        $this->generator->create_record((object)['title' => 'New one', 'content' => 'week', 'timemodified' => 5000]);
        $this->index();

        $this->assertSame(['New one'], $this->titles(['q' => 'week', 'timestart' => 2000]));
        $this->assertSame(['Old one'], $this->titles(['q' => 'week', 'timeend' => 2000]));
        $this->assertSame(['New one'], $this->titles(['q' => 'week', 'title' => 'new']));
        $this->assertSame([], $this->titles(['q' => 'week', 'courseids' => [SITEID + 1]]));
        $this->assertCount(2, $this->titles(['q' => 'week', 'courseids' => [SITEID]]));
        $this->assertSame([], $this->titles(['q' => 'week', 'areaids' => ['mod_forum-post']]));
    }

    public function test_documents_owned_by_one_user_are_only_found_by_that_user(): void {
        $area = new \core_mocksearch\search\mock_search_area();
        $record = $this->generator->create_record((object)['title' => 'Private draft', 'content' => 'secret plan']);
        $owner = $this->getDataGenerator()->create_user();
        $other = $this->getDataGenerator()->create_user();
        $doc = $area->get_document($record);
        $doc->set('id', $doc->get('id') . '-' . $owner->id);
        $doc->set('owneruserid', $owner->id);
        $this->engine->add_document($doc);
        $this->engine->wait_for_tasks();

        $this->setUser($owner);
        $this->assertSame(['Private draft'], $this->titles(['q' => 'secret']));
        $this->setUser($other);
        $this->assertSame([], $this->titles(['q' => 'secret']));
    }

    public function test_deleting_an_area_and_everything(): void {
        $this->generator->create_record((object)['title' => 'Kept for now', 'content' => 'alpha']);
        $this->index();
        $this->assertCount(1, $this->titles(['q' => 'alpha']));

        $this->search->delete_index(\core_search\manager::generate_areaid('core_mocksearch', 'mock_search_area'));
        $this->engine->wait_for_tasks();
        $this->assertSame([], $this->titles(['q' => 'alpha']));

        $this->generator->create_record((object)['title' => 'Again', 'content' => 'beta']);
        $this->search->index(true);
        $this->engine->wait_for_tasks();
        $this->assertCount(1, $this->titles(['q' => 'beta']));
        $this->search->delete_index();
        $this->engine->wait_for_tasks();
        $this->assertSame([], $this->titles(['q' => 'beta']));
    }

    public function test_deleting_a_context_or_a_course(): void {
        $this->generator->create_record((object)['title' => 'Site doc', 'content' => 'gamma']);
        $this->index();
        $this->assertTrue($this->engine->delete_index_for_context(\context_course::instance(SITEID)->id));
        $this->engine->wait_for_tasks();
        $this->assertSame([], $this->titles(['q' => 'gamma']));
        $this->assertTrue($this->engine->delete_index_for_course(SITEID));
    }

    public function test_batches_are_sent_in_one_request(): void {
        $area = new \core_mocksearch\search\mock_search_area();
        $docs = [];
        foreach (['One', 'Two', 'Three'] as $title) {
            $docs[] = $area->get_document($this->generator->create_record((object)['title' => $title, 'content' => 'delta']));
        }
        $this->assertTrue($this->engine->supports_add_document_batch());
        $this->assertSame([3, 0, 1], $this->engine->add_document_batch($docs));
        $this->engine->wait_for_tasks();
        $this->assertCount(3, $this->titles(['q' => 'delta']));
    }

    public function test_a_wrong_key_is_reported(): void {
        set_config('apikey', 'wrong-key', 'search_meilisearch');
        $engine = new engine();
        $ready = $engine->is_server_ready();
        if (!defined('TEST_SEARCH_MEILISEARCH_KEY')) {
            $this->markTestSkipped('The test server has no master key.');
        }
        $this->assertIsString($ready);
        $this->assertStringContainsString('key', strtolower($ready));
    }
}
