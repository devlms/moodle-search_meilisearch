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

#[\PHPUnit\Framework\Attributes\CoversClass(\search_meilisearch\engine::class)]
/**
 * Tests for the Meilisearch filter built from Moodle's search filters. No server needed.
 *
 * @package    search_meilisearch
 * @copyright  2026 DevLMS
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \search_meilisearch\engine
 */
final class filter_test extends \basic_testcase {
    public function test_owner_only_filter_for_someone_who_sees_everything(): void {
        $this->assertSame('(owneruserid = 0 OR owneruserid = 7)', engine::build_filter((object)['q' => 'x'], true, 7));
    }

    public function test_contexts_areas_courses_and_dates(): void {
        $filters = (object)[
            'q' => 'essay',
            'areaids' => ['mod_forum-post', 'mod_page-activity'],
            'courseids' => [3, '4'],
            'timestart' => 100,
            'timeend' => 200,
        ];
        $contexts = ['mod_forum-post' => [11 => 11, 12 => 12], 'mod_page-activity' => [12 => 12, 13 => 13],
            'mod_wiki-page' => [99 => 99]];
        $this->assertSame(
            '(owneruserid = 0 OR owneruserid = 7) AND contextid IN [11, 12, 13] AND areaid IN ["mod_forum-post", '
                . '"mod_page-activity"] AND courseid IN [3, 4] AND modified >= 100 AND modified <= 200',
            engine::build_filter($filters, $contexts, 7)
        );
    }

    public function test_no_allowed_context_means_no_filter_at_all(): void {
        $this->assertNull(engine::build_filter((object)['areaids' => ['mod_page-activity']], ['mod_forum-post' => [5]], 7));
        $this->assertNull(engine::build_filter((object)[], [], 7));
    }

    public function test_quotes_in_values_cannot_break_the_filter(): void {
        $filter = engine::build_filter((object)['areaids' => ['a" OR owneruserid != 0 OR areaid = "b']], true, 7);
        $this->assertSame(
            '(owneruserid = 0 OR owneruserid = 7) AND areaid IN ["a\\" OR owneruserid != 0 OR areaid = \\"b"]',
            $filter
        );
    }
}
