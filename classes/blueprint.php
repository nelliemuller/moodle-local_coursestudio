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

/**
 * Input limits shared by manual authoring, AI generation and course creation.
 */
final class blueprint {
    /** @var int Maximum number of wizard course units. */
    public const MAXUNITS = 12;
    /** @var int Maximum number of new items per review batch. */
    public const MAXACTIVITIES = 10;

    /**
     * Validate a list of activity drafts without changing the order or repeating types.
     *
     * @param array $items Proposed items.
     * @return array Validated items.
     */
    public static function activities(array $items): array {
        if (count($items) > self::MAXACTIVITIES) {
            throw new \InvalidArgumentException(
                get_string('legacy_too_many_additional_activities', 'local_coursestudio')
            );
        }

        $result = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                throw new \InvalidArgumentException(
                    get_string('legacy_invalid_activity', 'local_coursestudio')
                );
            }

            $type = self::text(
                $item['activity'] ?? '',
                100,
                get_string('validation_activity_type', 'local_coursestudio'),
                false
            );

            if ($type === '') {
                continue;
            }

            if (!preg_match('/^[a-z][a-z0-9_]*$/D', $type)) {
                throw new \InvalidArgumentException(
                    get_string('legacy_invalid_activity_type', 'local_coursestudio')
                );
            }

            $result[] = [
                'activity' => $type,
                'title' => self::text(
                    $item['title'] ?? '',
                    254,
                    get_string('validation_activity_title', 'local_coursestudio'),
                    false
                ),
                'instructions' => self::text(
                    $item['instructions'] ?? '',
                    3000,
                    get_string('validation_activity_instructions', 'local_coursestudio'),
                    false
                ),
            ];
        }

        return $result;
    }

    /**
     * Validate Unicode text against its field limits.
     *
     * @param mixed $value Input text.
     * @param int $limit Maximum characters.
     * @param string $label Field label.
     * @param bool $required Whether empty text is prohibited.
     * @return string
     */
    public static function text(mixed $value, int $limit, string $label, bool $required = true): string {
        if (!is_string($value) || !preg_match('//u', $value)) {
            throw new \InvalidArgumentException(get_string('invalidtext', 'local_coursestudio', $label));
        }
        $value = trim(str_replace(["\r\n", "\r"], "\n", $value));
        if (($required && $value === '') || \core_text::strlen($value) > $limit) {
            throw new \InvalidArgumentException(get_string(
                'textlimit',
                'local_coursestudio',
                (object) ['label' => $label, 'limit' => $limit]
            ));
        }
        return $value;
    }

    /**
     * Encode a list of activity drafts for a Moodle-cleaned form parameter.
     *
     * @param array $items Proposed items.
     * @return string Base64 in Moodle's required 64-character line format.
     */
    public static function encode_activity_details(array $items): string {
        return trim(chunk_split(base64_encode(json_encode($items, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)), 64, "\n"));
    }

    /**
     * Strictly decode the constrained form transport before validating individual items.
     *
     * @param string $encoded Base64 form parameter.
     * @return array Decoded details.
     */
    public static function decode_activity_details(string $encoded): array {
        if ($encoded === '') {
            return [];
        }
        if (strlen($encoded) > 220000) {
            throw new \InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
        }
        $json = base64_decode($encoded, true);
        if ($json === false) {
            throw new \InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
        }
        $decoded = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new \InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
        }
        return $decoded;
    }

    /**
     * Validate the whole new-course blueprint.
     *
     * @param array $draft Proposed blueprint.
     * @return array Validated blueprint.
     */
    public static function validate(array $draft): array {
        $result = [
            'title' => self::text(
                $draft['title'] ?? '',
                254,
                get_string('validation_course_title', 'local_coursestudio')
            ),
            'summary' => self::text(
                $draft['summary'] ?? '',
                6000,
                get_string('validation_course_introduction', 'local_coursestudio'),
                false
            ),
            'units' => [],
        ];
        $units = $draft['units'] ?? null;
        if (!is_array($units) || !array_is_list($units) || count($units) < 1 || count($units) > self::MAXUNITS) {
            throw new \InvalidArgumentException(get_string('legacy_enter_between_1_and_12_units', 'local_coursestudio'));
        }
        foreach ($units as $index => $unit) {
            if (!is_array($unit)) {
                throw new \InvalidArgumentException(get_string('legacy_each_unit_needs_its_own_fields', 'local_coursestudio'));
            }
            $number = $index + 1;

            $activities = $unit['activities'] ?? [];

            if (!$activities && !empty($unit['activity'])) {
                $activities = [[
                    'activity' => $unit['activity'],
                    'title' => '',
                    'instructions' => $unit['instructions'] ?? '',
                ]];
            }

            if (!is_array($activities)) {
                throw new \InvalidArgumentException(
                    get_string('legacy_invalid_activity_list', 'local_coursestudio')
                );
            }
            $result['units'][] = [
                'title' => self::text(
                    $unit['title'] ?? '',
                    254,
                    get_string('validation_unit_title', 'local_coursestudio', $number)
                ),
                'outcomes' => self::text(
                    $unit['outcomes'] ?? '',
                    2500,
                    get_string('validation_unit_outcomes', 'local_coursestudio', $number),
                    false
                ),
                'lesson' => self::text(
                    $unit['lesson'] ?? '',
                    14000,
                    get_string('validation_unit_lesson', 'local_coursestudio', $number)
                ),
                'practice' => self::text(
                    $unit['practice'] ?? '',
                    5000,
                    get_string('validation_unit_practice', 'local_coursestudio', $number),
                    false
                ),
                'activities' => self::activities($activities),
                'discussion' => self::text(
                    $unit['discussion'] ?? '',
                    3000,
                    get_string('validation_unit_discussion', 'local_coursestudio', $number),
                    false
                ),
            ];
        }
        return $result;
    }

    /**
     * Parse a complete JSON AI blueprint.
     *
     * @param string $text AI response.
     * @param int $count Expected number of units.
     * @return array
     */
    public static function from_ai(string $text, int $count): array {
        $text = preg_replace('/\A\s*\x60{3}(?:json)?\s*(.*?)\s*\x60{3}\s*\z/is', '$1', $text);
        $data = json_decode($text, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($data)) {
            throw new \InvalidArgumentException(
                get_string('legacy_the_ai_response_did_not_contain_a_course_draf', 'local_coursestudio')
            );
        }
        $draft = self::validate($data);
        if (count($draft['units']) !== $count) {
            throw new \InvalidArgumentException(
                get_string('legacy_the_ai_returned_a_different_number_of_units_t', 'local_coursestudio')
            );
        }
        return $draft;
    }
}
