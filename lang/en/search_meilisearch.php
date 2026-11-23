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
 * Strings for the Meilisearch engine.
 *
 * @package    search_meilisearch
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['apikey'] = 'API key';
$string['apikey_desc'] = 'A Meilisearch key that can read and write documents and manage this index (the master key, or a key with documents.*, indexes.*, settings.*, search and tasks.get actions). Leave empty for a server without a master key, only on a private network.';
$string['badkey'] = 'Meilisearch refused the API key: {$a}';
$string['indexname'] = 'Index name';
$string['indexname_desc'] = 'The Meilisearch index that holds this site\'s documents. Use a different name for each Moodle site sharing a server. Letters, numbers, - and _ only.';
$string['noserverurl'] = 'Set the Meilisearch server URL first.';
$string['pluginname'] = 'Meilisearch';
$string['privacy:metadata'] = 'This plugin sends the content Moodle indexes for global search to a Meilisearch server. It stores no data in Moodle.';
$string['privacy:metadata:data'] = 'Indexed content passed on from the search subsystem, which can include personal data.';
$string['searchinfo'] = 'Search queries';
$string['searchinfo_help'] = 'Type the words you are looking for; small typos are forgiven. Put words in double quotes to find them together ("cell wall"), and put a minus sign before a word to leave out results with it (plants -night).';
$string['servernotready'] = 'The Meilisearch server is not available: {$a}';
$string['serverurl'] = 'Server URL';
$string['serverurl_desc'] = 'For example http://127.0.0.1:7700 or https://search.example.org. Only site administrators can set it, so it may be on 127.0.0.1 or a private network.';
