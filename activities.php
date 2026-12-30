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

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/course/lib.php');

use core_ai\aiactions\generate_text;
use core_ai\manager;
use local_coursestudio\activity_catalog;
use local_coursestudio\blueprint;
use local_coursestudio\course_builder;
use local_coursestudio\local\ai_author;
use local_coursestudio\local\draft_store;

$courseid = required_param('id', PARAM_INT);
$course = get_course($courseid);
require_login($course);
$context = context_course::instance($courseid);
require_capability('moodle/course:manageactivities', $context);
require_capability('local/coursestudio:use', $context);
if ($courseid == SITEID) {
    throw new moodle_exception('invalidactivity', 'local_coursestudio');
}

$userid = (int) $USER->id;
$component = 'local_coursestudio';
$str = static fn(string $key, $a = null) => get_string($key, $component, $a);
$sections = [];
foreach (get_fast_modinfo($course)->get_section_info_all() as $section) {
    if (empty($section->component) && $section->uservisible) {
        $sections[$section->section] = $section;
    }
}
if (!$sections) {
    throw new moodle_exception('invalidactivity', $component);
}
// Reopening the course workspace returns to the last saved accessible section.
$defaultsection = (int) array_key_first($sections);
$latest = $DB->get_records(
    draft_store::TABLE,
    ['userid' => $userid, 'courseid' => $courseid],
    'timemodified DESC, id DESC',
    'id, sectionid'
);
foreach ($latest as $record) {
    foreach ($sections as $number => $info) {
        if ((int) $info->id === (int) $record->sectionid) {
            $defaultsection = $number;
            break 2;
        }
    }
}
$sectionnum = optional_param('section', $defaultsection, PARAM_INT);
if (!isset($sections[$sectionnum])) {
    throw new moodle_exception('invalidactivity', $component);
}
$section = $sections[$sectionnum];
$sectionid = (int) $section->id;
$sectionkeys = array_keys($sections);
$position = array_search($sectionnum, $sectionkeys, true);
$previous = $sectionkeys[$position - 1] ?? null;
$next = $sectionkeys[$position + 1] ?? null;
$sectionurl = static fn(int $number) => new moodle_url('/local/coursestudio/activities.php', [
    'id' => $courseid, 'section' => $number,
]);
$url = $sectionurl($sectionnum);
$PAGE->set_url($url);
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title($str('pluginname'));
$PAGE->set_heading(format_string($course->fullname));

$options = activity_catalog::available($context, $course);
$activityoptions = [];
$resourceoptions = [];
foreach ($options as $code => $name) {
    if (plugin_supports('mod', $code, FEATURE_MOD_ARCHETYPE, MOD_ARCHETYPE_OTHER) == MOD_ARCHETYPE_RESOURCE) {
        $resourceoptions[$code] = $name;
    } else {
        $activityoptions[$code] = $name;
    }
}
$automatic = array_intersect_key($options, array_flip(['page', 'forum', 'label']));
$aimanager = \core\di::get(manager::class);
$hasai = $aimanager->is_action_available(generate_text::class);
$acceptedpolicy = $hasai && manager::get_user_policy_status($userid);
$error = '';
$notice = '';

$load = static function () use ($userid, $courseid, $sectionid, $course, $section): array {
    $saved = draft_store::load($userid, $courseid, $sectionid);
    if (!$saved['revision']) {
        $saved['data'] = draft_store::initial(
            \core_text::substr(get_section_name($course, $section), 0, 254),
            \core_text::substr(trim(strip_tags($section->summary ?? '')), 0, 6000)
        );
    }
    return $saved;
};

$saved = $load();
$state = $saved['data'];
$revision = $saved['revision'];

// The same form handles editing, saving and section navigation, with optimistic revision checking.
if (data_submitted()) {
    require_sesskey();
    $action = optional_param('studioaction', '', PARAM_ALPHA);
    $row = -1;
    $rowaction = optional_param('rowaction', '', PARAM_ALPHANUMEXT);
    if ($rowaction !== '') {
        if (!preg_match('/^(remove|duplicate|refine|link|navigate|editpending)_([0-9]+)$/D', $rowaction, $matches)) {
            throw new moodle_exception('invalidrow', $component);
        }
        $action = $matches[1];
        $row = (int) $matches[2];
    }
    $lock = draft_store::lock($userid, $courseid, $sectionid);
    $redirecturl = null;
    try {
        $saved = $load();
        $state = $saved['data'];
        $revision = $saved['revision'];
        if (
            required_param('sectionid', PARAM_INT) !== $sectionid ||
                required_param('revision', PARAM_INT) !== $revision
        ) {
            throw new moodle_exception('staledraft', $component);
        }

        // Only the editable fields are accepted from the browser. History is server-owned.
        $state['subject'] = blueprint::text(
            optional_param('subject', '', PARAM_TEXT),
            254,
            get_string('validation_subject', 'local_coursestudio'),
            false
        );
        $state['description'] = blueprint::text(
            optional_param('description', '', PARAM_TEXT),
            6000,
            get_string('validation_description', 'local_coursestudio'),
            false
        );
        $state['brief'] = blueprint::text(
            optional_param('brief', '', PARAM_TEXT),
            16000,
            get_string('validation_instructions', 'local_coursestudio'),
            false
        );
        $chosenactivities = array_values(array_unique(optional_param_array('activities', [], PARAM_PLUGIN)));
        $chosenresources = array_values(array_unique(optional_param_array('resources', [], PARAM_PLUGIN)));
        // Retain types that were already saved but have subsequently been disabled.
        $state['activities'] = array_values(array_unique(array_merge(
            array_diff($state['activities'], array_keys($activityoptions)),
            $chosenactivities
        )));
        $state['resources'] = array_values(array_unique(array_merge(
            array_diff($state['resources'], array_keys($resourceoptions)),
            $chosenresources
        )));
        if (
            array_diff($chosenactivities, array_keys($activityoptions)) ||
                array_diff($chosenresources, array_keys($resourceoptions))
        ) {
            throw new moodle_exception('invalidactivity', $component);
        }
        foreach ($state['items'] as $i => &$item) {
            // The module type is immutable for this row; changing it cannot be forged by a form submission.
            $item['title'] = blueprint::text(
                required_param('title' . $i, PARAM_TEXT),
                254,
                get_string('validation_title', 'local_coursestudio'),
                false
            );
            $item['instructions'] = blueprint::text(
                required_param('content' . $i, PARAM_TEXT),
                3000,
                get_string('validation_content', 'local_coursestudio'),
                false
            );
        }
        unset($item);
        $requested = array_values(array_merge($chosenactivities, $chosenresources));
        if (count($requested) > blueprint::MAXACTIVITIES) {
            throw new moodle_exception('draftlimit', $component);
        }

        // Commit the teacher's changes before calling an AI provider or creating modules.
        $revision = draft_store::save($userid, $courseid, $sectionid, $revision, $state);
        $notice = $str('draftsaved');
        $coursecontext = format_string($course->fullname) . "\n" .
            \core_text::substr(strip_tags($course->summary ?? ''), 0, 6000) . "\n" .
            get_section_name($course, $section) . "\n" .
            \core_text::substr(strip_tags($section->summary ?? ''), 0, 6000);

        if ($action === 'save') {
            $redirecturl = $url;
        } else if ($action === 'previous' || $action === 'next') {
            $target = $action === 'previous' ? $previous : $next;
            $redirecturl = $target !== null ? $sectionurl($target) : $url;
        } else if ($action === 'navigate') {
            if (!isset($sections[$row])) {
                throw new moodle_exception('invalidactivity', $component);
            }
            $redirecturl = $sectionurl($row);
        } else if ($action === 'acceptpolicy') {
            if (!$hasai || (!$acceptedpolicy && !manager::user_policy_accepted($userid, $context->id))) {
                throw new moodle_exception('aiunavailable', $component);
            }
            $redirecturl = $url;
        } else if ($action === 'manual' || $action === 'generate') {
            if (!$requested) {
                throw new moodle_exception('selectitems', $component);
            }
            if (count($state['items']) + count($requested) > blueprint::MAXACTIVITIES) {
                throw new moodle_exception('draftlimit', $component);
            }
            if ($action === 'generate') {
                if (!$acceptedpolicy) {
                    throw new moodle_exception('aiunavailable', $component);
                }
                $items = ai_author::generate($aimanager, $context->id, $userid, $coursecontext, $state, $requested);
            } else {
                $items = array_map(static fn($type) => [
                    'activity' => $type, 'title' => '', 'instructions' => '',
                ], $requested);
            }
            $state['items'] = array_merge($state['items'], $items);
            $state['activities'] = array_values(array_diff($state['activities'], $chosenactivities));
            $state['resources'] = array_values(array_diff($state['resources'], $chosenresources));
            $revision = draft_store::save($userid, $courseid, $sectionid, $revision, $state);
            $redirecturl = $url;
        } else if (in_array($action, ['remove', 'duplicate', 'refine'], true)) {
            // Each button carries its own validated row index, not user-controlled item contents.
            if (!isset($state['items'][$row])) {
                throw new moodle_exception('invalidrow', $component);
            }
            $item = $state['items'][$row];
            if ($action === 'remove') {
                array_splice($state['items'], $row, 1);
            } else if ($action === 'duplicate') {
                if (count($state['items']) >= blueprint::MAXACTIVITIES) {
                    throw new moodle_exception('draftlimit', $component);
                }
                if (!isset($options[$item['activity']])) {
                    throw new moodle_exception('invalidactivity', $component);
                }
                $state['items'][] = ['activity' => $item['activity'], 'title' => '', 'instructions' => ''];
            } else {
                if (!$acceptedpolicy || !isset($options[$item['activity']])) {
                    throw new moodle_exception('aiunavailable', $component);
                }
                $generated = ai_author::generate(
                    $aimanager,
                    $context->id,
                    $userid,
                    $coursecontext,
                    $state,
                    [$item['activity']],
                    [$item]
                );
                $state['items'][$row] = $generated[0];
            }
            $revision = draft_store::save($userid, $courseid, $sectionid, $revision, $state);
            $redirecturl = $url;
        } else if ($action === 'insert') {
            if (!$state['items']) {
                throw new moodle_exception('selectitems', $component);
            }
            $items = blueprint::activities($state['items']);
            $direct = [];
            foreach ($items as $item) {
                if (!isset($options[$item['activity']])) {
                    throw new moodle_exception('invalidactivity', $component);
                }
                blueprint::text($item['title'], 254, get_string('validation_title', 'local_coursestudio'));
                blueprint::text($item['instructions'], 3000, get_string('validation_content', 'local_coursestudio'));
                if (isset($automatic[$item['activity']])) {
                    $direct[] = $item;
                }
            }
            // Module creation and recording its IDs are atomic. Stale requests cannot create a second copy.
            $transaction = $DB->start_delegated_transaction();
            try {
                $ids = $direct ? course_builder::create_items($course, $sectionnum, $direct) : [];
                $createdcount = count($ids);
                foreach ($items as $item) {
                    $cmid = isset($automatic[$item['activity']]) ? array_shift($ids) : 0;
                    $state['history'][] = $item + ['status' => $cmid ? 'created' : 'pending', 'cmid' => $cmid];
                }
                $state['items'] = [];
                $revision = draft_store::save($userid, $courseid, $sectionid, $revision, $state);
                $transaction->allow_commit();
            } catch (Throwable $exception) {
                $transaction->rollback($exception);
                throw $exception;
            }
            $notice = $str('createditems', (object) ['created' => $createdcount, 'pending' => count($items) - $createdcount]);
            $redirecturl = $next !== null ? $sectionurl($next) : $url;
        } else if ($action === 'editpending') {
            if (!isset($state['history'][$row]) || $state['history'][$row]['status'] !== 'pending') {
                throw new moodle_exception('invalidrow', $component);
            }
            if (count($state['items']) >= blueprint::MAXACTIVITIES) {
                throw new moodle_exception('draftlimit', $component);
            }
            $item = $state['history'][$row];
            $state['items'][] = array_intersect_key($item, array_flip(['activity', 'title', 'instructions']));
            array_splice($state['history'], $row, 1);
            $revision = draft_store::save($userid, $courseid, $sectionid, $revision, $state);
            $redirecturl = $url;
        } else if ($action === 'link') {
            if (!isset($state['history'][$row]) || $state['history'][$row]['status'] !== 'pending') {
                throw new moodle_exception('invalidrow', $component);
            }
            $item = $state['history'][$row];
            $cmid = required_param('linkcm' . $row, PARAM_INT);
            $cm = get_fast_modinfo($course)->get_cm($cmid);
            if (
                (int) $cm->section !== $sectionid || $cm->modname !== $item['activity'] ||
                    !$cm->uservisible || !isset($options[$item['activity']])
            ) {
                throw new moodle_exception('invalidactivity', $component);
            }
            if (in_array($cmid, array_map('intval', array_column($state['history'], 'cmid')), true)) {
                throw new moodle_exception('alreadyused', $component);
            }
            $state['history'][$row]['cmid'] = $cmid;
            $state['history'][$row]['status'] = 'created';
            $revision = draft_store::save($userid, $courseid, $sectionid, $revision, $state);
            $notice = $str('linked');
            $redirecturl = $url;
        } else {
            throw new moodle_exception('invalidrequest', $component);
        }
    } catch (JsonException $exception) {
        $error = $str('aifailed');
        $saved = $load();
        $state = $saved['data'];
        $revision = $saved['revision'];
    } catch (moodle_exception | InvalidArgumentException $exception) {
        $error = $exception->getMessage();
        // Reload the committed version if a concurrent request or failed creation changed the state.
        $saved = $load();
        if ($saved['revision'] !== $revision || $action === 'insert') {
            $state = $saved['data'];
            $revision = $saved['revision'];
        }
    } catch (Throwable $exception) {
        $error = $str('invalidrequest');
        $saved = $load();
        $state = $saved['data'];
        $revision = $saved['revision'];
    } finally {
        $lock->release();
    }
    if ($redirecturl) {
        redirect($redirecturl, $notice, null, \core\output\notification::NOTIFY_SUCCESS);
    }
}

// Prepare view data; the Mustache template owns the workspace markup.
$field = static fn(string $name, string $label, string $value, int $limit, int $rows = 0): array => [
    'id' => 'studio-' . $name, 'name' => $name, 'label' => $label, 'value' => $value,
    'limit' => $limit, 'rows' => $rows,
];
$typelabel = static fn(string $type): string => $options[$type] ?? $type;
$view = [
    'courseurl' => (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false),
    'url' => $url->out(false), 'sesskey' => sesskey(), 'sectionid' => $sectionid, 'revision' => $revision,
    'hasprevious' => $previous !== null, 'hasnext' => $next !== null,
    'sectionname' => get_section_name($course, $section),
    'position' => $str('sectionposition', (object) ['current' => $position + 1, 'total' => count($sections)]),
    'fields' => [
        $field('subject', $str('subject'), $state['subject'], 254),
        $field('description', $str('description'), $state['description'], 6000, 4),
    ],
    'brief' => $field('brief', $str('instructions'), $state['brief'], 16000, 3),
    'briefopen' => $state['brief'] !== '',
    'hasai' => $hasai, 'acceptedpolicy' => $acceptedpolicy,
    'hasitems' => !empty($state['items']),
    'insertlabel' => $next === null ? $str('insertlast') : $str('insert'),
    'overview' => [], 'selectors' => [], 'items' => [], 'history' => [],
];
if ($hasai && !$acceptedpolicy) {
    $view['policyhtml'] = format_text(get_string('userpolicy', 'core_ai'), FORMAT_HTML, ['context' => $context]);
}
foreach ($sections as $number => $info) {
    $data = draft_store::load($userid, $courseid, $info->id)['data'];
    $completed = count(array_filter($data['history'], static fn($item) => $item['status'] === 'created'));
    $view['overview'][] = [
        'number' => $number, 'name' => get_section_name($course, $info), 'current' => $number === $sectionnum,
        'status' => $str('sectionstatus', (object) [
            'draft' => count($data['items']) + count($data['activities']) + count($data['resources']),
            'created' => $completed, 'pending' => count($data['history']) - $completed,
        ]),
    ];
}
foreach (['activities' => $activityoptions, 'resources' => $resourceoptions] as $key => $values) {
    $id = 'studio-' . $key;
    $view['selectors'][] = [
        'id' => $id, 'label' => $str($key),
        'selecthtml' => html_writer::select($values, $key . '[]', $state[$key], false, [
            'id' => $id, 'multiple' => 'multiple', 'class' => 'form-select',
        ]),
        'unavailable' => !empty(array_diff($state[$key], array_keys($values))),
    ];
    $PAGE->requires->js_call_amd('core/form-autocomplete', 'enhance', [
        '#' . $id, false, '', $str('select' . $key), false, true, $str('nonechosen'),
    ]);
}
foreach ($state['items'] as $i => $item) {
    $type = $item['activity'];
    $view['items'][] = [
        'index' => $i, 'type' => $typelabel($type),
        'setup' => isset($automatic[$type]) ? $str('automatic') : $str('nativesetup'),
        'available' => isset($options[$type]), 'canrefine' => $acceptedpolicy && isset($options[$type]),
        'fields' => [
            $field('title' . $i, $str('title'), $item['title'], 254),
            $field('content' . $i, $str('content'), $item['instructions'], 3000, 5),
        ],
    ];
}
$cms = get_fast_modinfo($course)->get_cms();
$used = array_map('intval', array_column($state['history'], 'cmid'));
foreach ($state['history'] as $i => $item) {
    $type = $item['activity'];
    $cmid = (int) $item['cmid'];
    $entry = [
        'index' => $i, 'title' => $item['title'] ?: $typelabel($type),
        'type' => $typelabel($type), 'contenthtml' => nl2br(s($item['instructions'])),
    ];
    if ($cmid) {
        if (isset($cms[$cmid]) && $cms[$cmid]->uservisible && (int) $cms[$cmid]->section === $sectionid) {
            if ($cms[$cmid]->url) {
                $entry['activityurl'] = $cms[$cmid]->url->out(false);
            } else {
                $entry['message'] = $str('savedlabel');
            }
        } else {
            $entry['message'] = $str('deletedactivity');
        }
    } else if (isset($options[$type])) {
        $entry['message'] = $str('nativesetup');
        $entry['setupurl'] = (new moodle_url('/course/modedit.php', [
            'add' => $type, 'course' => $courseid, 'section' => $sectionnum,
        ]))->out(false);
        $candidates = [];
        foreach ($cms as $cm) {
            if (
                $cm->uservisible && (int) $cm->section === $sectionid && $cm->modname === $type &&
                    !in_array((int) $cm->id, $used, true)
            ) {
                $candidates[$cm->id] = format_string($cm->name);
            }
        }
        if ($candidates) {
            $entry['linkselect'] = html_writer::select($candidates, 'linkcm' . $i, '', ['' => $str('nonechosen')], [
                'id' => 'linkcm' . $i, 'class' => 'form-select',
            ]);
        }
    } else {
        $entry['message'] = $str('unavailabletype');
    }
    $view['history'][] = $entry;
}
echo $OUTPUT->header();
echo $OUTPUT->heading($str('pluginname'));
if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error');
}
echo $OUTPUT->render_from_template('local_coursestudio/section_workspace', $view);
echo $OUTPUT->footer();
