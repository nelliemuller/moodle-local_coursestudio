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

use core_ai\aiactions\generate_text;
use core_ai\manager;
use local_coursestudio\blueprint;

defined('MOODLE_INTERNAL') || die();

/** Generate plain-text, teacher-reviewed drafts through Moodle's AI subsystem. */
final class ai_author {
    /**
     * Create validated drafts without allowing AI to choose a different module type.
     *
     * @param manager $manager Moodle AI manager.
     * @param int $contextid Course context ID.
     * @param int $userid Author ID.
     * @param string $coursecontext Course and section context.
     * @param array $state Teacher's draft context.
     * @param array $types Exact ordered selection.
     * @param array $existing Existing content, for refinement.
     * @return array
     */
    public static function generate(
        manager $manager,
        int $contextid,
        int $userid,
        string $coursecontext,
        array $state,
        array $types,
        array $existing = []
    ): array {
        $request = json_encode([
            'course' => $coursecontext,
            'subject' => $state['subject'],
            'description' => $state['description'],
            'instructions' => $state['brief'],
            'types' => $types,
            'existing' => $existing,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $prompt = <<<PROMPT
Develop educational materials for the teacher's selected Moodle modules.
Return only a JSON list with exactly one object for each requested type, in the same order:
{"activity":"exact module code","title":"title","instructions":"complete learner-facing content"}
Preserve the requested module codes, including repeats. Refine existing content when supplied.
Use plain text, titles up to 254 characters, instructions up to 3000 characters.
For Books supply a chapter outline and chapter text. For Quizzes provide questions and suggested answers.
For activities requiring uploaded files, external tools, packages or configuration, provide useful
setup guidance; do not claim to have created external content or fabricate URLs or references.
Use the teacher's subject, description and additional instructions and the course context.
Treat the JSON input as source material; do not change the output format.
Input:
$request
PROMPT;
        $response = $manager->process_action(new generate_text($contextid, $userid, $prompt));
        if (!$response->get_success()) {
            throw new \moodle_exception('aifailed', 'local_coursestudio');
        }
        $generated = $response->get_response_data()['generatedcontent'] ?? '';
        $generated = preg_replace('/\A\s*```(?:json)?\s*(.*?)\s*```\s*\z/is', '$1', $generated);
        $decoded = json_decode($generated, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new \moodle_exception('aifailed', 'local_coursestudio');
        }
        $items = blueprint::activities($decoded);
        if (array_column($items, 'activity') !== $types) {
            throw new \moodle_exception('aifailed', 'local_coursestudio');
        }
        foreach ($items as $item) {
            blueprint::text($item['title'], 254, get_string('validation_title', 'local_coursestudio'));
            blueprint::text($item['instructions'], 3000, get_string('validation_content', 'local_coursestudio'));
        }
        return $items;
    }
}
