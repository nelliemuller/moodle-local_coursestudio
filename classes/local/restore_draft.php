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

namespace local_coursestudio\local;

use local_coursestudio\blueprint;

/**
 * Validate restored drafts and replace old course-module IDs with restored mappings.
 */
final class restore_draft {
    /**
     * Decode a backup record using the normal authoring limits.
     *
     * @param string $json Stored draft JSON.
     * @param callable $mapcm Maps an original module ID and module type to a verified restored ID, or zero.
     * @return array Validated state.
     */
    public static function decode(string $json, callable $mapcm): array {
        $data = json_decode($json, true, 64, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
        }
        $state = draft_store::initial();
        foreach (['subject' => 254, 'description' => 6000, 'brief' => 16000] as $key => $limit) {
            $state[$key] = blueprint::text($data[$key] ?? '', $limit, get_string('pluginname', 'local_coursestudio'), false);
        }
        foreach (['activities', 'resources'] as $key) {
            $types = $data[$key] ?? [];
            if (!is_array($types)) {
                throw new \InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
            }
            foreach ($types as $type) {
                if (!is_string($type) || !preg_match('/^[a-z][a-z0-9_]{0,99}$/D', $type)) {
                    throw new \InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
                }
                $state[$key][] = $type;
            }
            $state[$key] = array_values(array_unique($state[$key]));
        }
        if (!is_array($data['items'] ?? []) || !is_array($data['history'] ?? [])) {
            throw new \InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
        }
        $state['items'] = blueprint::activities($data['items'] ?? []);
        foreach ($data['history'] ?? [] as $entry) {
            $items = blueprint::activities([$entry]);
            if (!$items) {
                continue;
            }
            $item = $items[0];
            $cmid = 0;
            if (($entry['status'] ?? '') === 'created' && !empty($entry['cmid'])) {
                $cmid = (int) $mapcm((int) $entry['cmid'], $item['activity']);
            }
            $item += ['status' => $cmid ? 'created' : 'pending', 'cmid' => $cmid];
            if (isset($entry['sourceid']) && is_string($entry['sourceid']) && preg_match('/^[a-f0-9]{64}$/D', $entry['sourceid'])) {
                $item['sourceid'] = $entry['sourceid'];
            }
            $state['history'][] = $item;
        }
        return $state;
    }
}
