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

/**
 * Behat steps that point Moodle at the Meilisearch test server.
 *
 * @package    search_meilisearch
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.
require_once(__DIR__ . '/../../../../../lib/behat/behat_base.php');

use Moodle\BehatExtension\Exception\SkippedException;

/**
 * Steps for the Meilisearch engine.
 */
class behat_search_meilisearch extends behat_base {
    /**
     * Use the test server from TEST_SEARCH_MEILISEARCH_URL with a fresh index.
     *
     * @Given /^Meilisearch is the global search engine$/
     */
    public function meilisearch_is_the_global_search_engine(): void {
        if (!defined('TEST_SEARCH_MEILISEARCH_URL')) {
            throw new SkippedException('Define TEST_SEARCH_MEILISEARCH_URL in config.php to run this scenario.');
        }
        set_config('enableglobalsearch', 1);
        set_config('searchengine', 'meilisearch');
        set_config('serverurl', TEST_SEARCH_MEILISEARCH_URL, 'search_meilisearch');
        set_config('apikey', defined('TEST_SEARCH_MEILISEARCH_KEY') ? TEST_SEARCH_MEILISEARCH_KEY : '', 'search_meilisearch');
        set_config('indexname', 'behat_' . random_string(8), 'search_meilisearch');
    }

    /**
     * Wait until Meilisearch has processed what Moodle sent.
     *
     * @Given /^Meilisearch has processed the index$/
     */
    public function meilisearch_has_processed_the_index(): void {
        (new \search_meilisearch\engine())->wait_for_tasks();
    }

    /**
     * Remove the index made for the scenario.
     *
     * @Given /^the Meilisearch test index is removed$/
     */
    public function the_meilisearch_test_index_is_removed(): void {
        (new \search_meilisearch\engine())->drop_index();
    }
}
