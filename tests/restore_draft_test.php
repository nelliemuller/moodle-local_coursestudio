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
 * AI Course Studio.
 *
 * @package    local_coursestudio
 * @copyright  2026 Nellie Deutsch
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace local_coursestudio;

use local_coursestudio\local\draft_store;
use local_coursestudio\local\restore_draft;

/**
 * Regression tests for private backup data and constrained authoring form transport.
 *
 * @covers \local_coursestudio\local\restore_draft
 * @covers \local_coursestudio\blueprint
 */
final class restore_draft_test extends \advanced_testcase {
    /**
     * Preserve text and map only activities that actually exist in the restored section.
     */
    public function test_restore_maps_history_without_old_ids(): void {
        $state = draft_store::initial('Subject', "First line\nSecond line");
        $state['activities'] = ['forum', 'quiz'];
        $state['items'] = [['activity' => 'book', 'title' => 'Book', 'instructions' => 'Draft']];
        $state['history'] = [
            ['activity' => 'page', 'title' => 'Page', 'instructions' => 'A', 'cmid' => 11, 'status' => 'created'],
            ['activity' => 'forum', 'title' => 'Forum', 'instructions' => 'B', 'cmid' => 12, 'status' => 'created'],
        ];
        $restored = restore_draft::decode(
            json_encode($state, JSON_THROW_ON_ERROR),
            static fn(int $id, string $type): int => $id === 11 && $type === 'page' ? 501 : 0
        );
        $this->assertSame($state['description'], $restored['description']);
        $this->assertSame($state['items'], $restored['items']);
        $this->assertSame(501, $restored['history'][0]['cmid']);
        $this->assertSame('created', $restored['history'][0]['status']);
        $this->assertSame(0, $restored['history'][1]['cmid']);
        $this->assertSame('pending', $restored['history'][1]['status']);
    }

    /**
     * Reject a malformed module code rather than trusting an external backup.
     */
    public function test_restore_rejects_invalid_module(): void {
        $state = draft_store::initial();
        $state['activities'] = ['../bad'];
        $this->expectException(\InvalidArgumentException::class);
        restore_draft::decode(json_encode($state, JSON_THROW_ON_ERROR), static fn(): int => 0);
    }

    /**
     * Moodle's PARAM_BASE64 accepts 64-character lines; preserve long Unicode and repeated items.
     */
    public function test_form_transport_roundtrip(): void {
        $items = [
            ['activity' => 'page', 'title' => 'One', 'instructions' => str_repeat("שלום <example> \n", 30)],
            ['activity' => 'page', 'title' => 'Two', 'instructions' => 'Text'],
        ];
        $encoded = blueprint::encode_activity_details($items);
        $cleaned = clean_param($encoded, PARAM_BASE64);
        $this->assertNotEmpty($cleaned);
        $this->assertSame($items, blueprint::decode_activity_details($cleaned));
    }
}
