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
 * Settings for the Meilisearch engine.
 *
 * @package    search_meilisearch
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new admin_setting_configtext(
        'search_meilisearch/serverurl',
        new lang_string('serverurl', 'search_meilisearch'),
        new lang_string('serverurl_desc', 'search_meilisearch'),
        'http://127.0.0.1:7700',
        PARAM_URL
    ));
    $settings->add(new admin_setting_configpasswordunmask(
        'search_meilisearch/apikey',
        new lang_string('apikey', 'search_meilisearch'),
        new lang_string('apikey_desc', 'search_meilisearch'),
        ''
    ));
    $settings->add(new admin_setting_configtext(
        'search_meilisearch/indexname',
        new lang_string('indexname', 'search_meilisearch'),
        new lang_string('indexname_desc', 'search_meilisearch'),
        'moodle',
        '/^[A-Za-z0-9_-]{1,400}$/'
    ));
}
