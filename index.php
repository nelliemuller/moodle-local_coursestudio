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

use core_ai\aiactions\generate_text;
use core_ai\manager;
use local_coursestudio\activity_catalog;
use local_coursestudio\blueprint;
use local_coursestudio\course_builder;
use local_coursestudio\local\draft_store;

require_login(null, false);
$context = context_system::instance();
$url = new moodle_url('/local/coursestudio/index.php');
$PAGE->set_context($context);
$PAGE->set_url($url);
$PAGE->set_pagelayout('standard');
$PAGE->set_title(get_string('pluginname', 'local_coursestudio'));
$PAGE->set_heading(get_string('pluginname', 'local_coursestudio'));

$categories = core_course_category::make_categories_list('moodle/course:create');
foreach ($categories as $id => $name) {
    $categorycontext = context_coursecat::instance($id);
    if (!has_all_capabilities(course_builder::REQUIRED_CAPABILITIES, $categorycontext)) {
        unset($categories[$id]);
    }
}
if (!$categories) {
    throw new moodle_exception('nocategories', 'local_coursestudio');
}

$emptyunit = ['title' => '', 'outcomes' => '', 'lesson' => '', 'practice' => '', 'discussion' => '', 'activities' => []];
$draft = ['title' => '', 'summary' => '', 'units' => []];
$shortname = '';
$brief = '';
$error = '';
$categoryid = (int) array_key_first($categories);
$unitcount = 4;
$categorycontext = context_coursecat::instance($categoryid);
require_capability('moodle/course:create', $categorycontext);
require_all_capabilities(course_builder::REQUIRED_CAPABILITIES, $categorycontext);
$catalog = activity_catalog::available($categorycontext);
$manager = \core\di::get(manager::class);
$hasai = $manager->is_action_available(generate_text::class);
$acceptedpolicy = $hasai && manager::get_user_policy_status($USER->id);

if (data_submitted()) {
    require_sesskey();
    $action = required_param('action', PARAM_ALPHA);
    $categoryid = required_param('category', PARAM_INT);
    if (!array_key_exists($categoryid, $categories)) {
        throw new moodle_exception('nocategories', 'local_coursestudio');
    }

    $categorycontext = context_coursecat::instance($categoryid);
    require_capability('moodle/course:create', $categorycontext);
    require_all_capabilities(course_builder::REQUIRED_CAPABILITIES, $categorycontext);
    $catalog = activity_catalog::available($categorycontext);
    try {
        if ($action === 'acceptpolicy') {
            if (!$hasai) {
                throw new InvalidArgumentException(
                    get_string('legacy_moodle_has_no_enabled_provider_for_generate_t', 'local_coursestudio')
                );
            }
            if (!$acceptedpolicy && !manager::user_policy_accepted($USER->id, $categorycontext->id)) {
                throw new InvalidArgumentException(
                    get_string('legacy_moodle_could_not_save_your_ai_policy_acceptan', 'local_coursestudio')
                );
            }
            redirect($url);
        } else if ($action === 'build') {
            $unitcount = required_param('unitcount', PARAM_INT);
            if ($unitcount < 1 || $unitcount > blueprint::MAXUNITS) {
                throw new InvalidArgumentException(get_string('legacy_enter_between_1_and_12_units', 'local_coursestudio'));
            }
            $shortname = required_param('shortname', PARAM_TEXT);
            $draft['title'] = required_param('title', PARAM_TEXT);
            $draft['summary'] = optional_param('summary', '', PARAM_TEXT);
            for ($index = 0; $index < $unitcount; $index++) {
                $unit = [];
                foreach ($emptyunit as $key => $unused) {
                    if ($key === 'activities') {
                        continue;
                    }

                    $unit[$key] = optional_param(
                        $key . $index,
                        '',
                        PARAM_TEXT
                    );
                }
                $unit['activities'] = [];

                $selectedtypes = optional_param_array(
                    'activitytypes' . $index,
                    [],
                    PARAM_PLUGIN
                );

                $selectedtypes = array_values(
                    array_unique($selectedtypes)
                );

                if (count($selectedtypes) > blueprint::MAXACTIVITIES) {
                    throw new InvalidArgumentException(
                        get_string('legacy_choose_no_more_than_ten_activities_per_sectio', 'local_coursestudio')
                    );
                }

                $saveditems = optional_param_array(
                    'activitydetails' . $index,
                    [],
                    PARAM_BASE64
                );

                foreach ($selectedtypes as $selectedtype) {
                    if (!isset($catalog[$selectedtype])) {
                        throw new InvalidArgumentException(
                            get_string('legacy_an_activity_is_unavailable_in_this_category', 'local_coursestudio')
                        );
                    }

                    $details = blueprint::decode_activity_details($saveditems[$selectedtype] ?? '');

                    if (!is_array($details)) {
                        $details = [];
                    }

                    // Preserve every generated instance of a selected type, including repeats.
                    $entries = array_is_list($details) && $details ? $details : [$details];
                    foreach ($entries as $entry) {
                        if (!is_array($entry)) {
                            throw new InvalidArgumentException(get_string('invalidrequest', 'local_coursestudio'));
                        }
                        $unit['activities'][] = [
                            'activity' => $selectedtype,
                            'title' => $entry['title'] ?? '',
                            'instructions' => $entry['instructions'] ?? '',
                        ];
                    }
                }

                $unit['activities'] = blueprint::activities(
                    $unit['activities']
                );

                $draft['units'][] = $unit;
            }
            $shortname = blueprint::text(
                $shortname,
                100,
                get_string('validation_course_short_name', 'local_coursestudio')
            );
            foreach ($draft['units'] as $unit) {
                foreach ($unit['activities'] as $item) {
                    if (!isset($catalog[$item['activity']])) {
                        throw new InvalidArgumentException(
                            get_string('legacy_an_activity_is_unavailable_in_this_category', 'local_coursestudio')
                        );
                    }
                }
            }
            $transaction = $DB->start_delegated_transaction();
            try {
                $course = course_builder::create(blueprint::validate($draft), $categoryid, $shortname);
                $plan = [];
                foreach ($draft['units'] as $index => $unit) {
                    if ($unit['activities']) {
                        $plan[$index + 1] = $unit['activities'];
                    }
                }
                draft_store::import_plan((int) $USER->id, $course, $plan);
                $transaction->allow_commit();
            } catch (Throwable $exception) {
                $transaction->rollback($exception);
                throw $exception;
            }
            $nextpage = $plan ? '/local/coursestudio/activities.php' : '/course/view.php';
            redirect(
                new moodle_url($nextpage, ['id' => $course->id] + ($plan ? ['section' => array_key_first($plan)] : [])),
                get_string('created', 'local_coursestudio')
            );
        } else {
            $unitcount = required_param('unitcount', PARAM_INT);
            if ($unitcount < 1 || $unitcount > blueprint::MAXUNITS) {
                throw new InvalidArgumentException(get_string('legacy_enter_between_1_and_12_units', 'local_coursestudio'));
            }
            $brief = optional_param('brief', '', PARAM_TEXT);
            if ($action === 'manual') {
                $draft['units'] = array_fill(0, $unitcount, $emptyunit);
            } else if ($action === 'generate') {
                if (!$hasai || !$acceptedpolicy) {
                    throw new InvalidArgumentException(get_string('aiunavailable', 'local_coursestudio'));
                }
                $brief = blueprint::text($brief, 16000, get_string('validation_course_brief', 'local_coursestudio'));
                $availableactivities = json_encode($catalog, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                $prompt = <<<PROMPT
Design a complete Moodle course draft from the brief below. Return a single valid JSON object.
Use exactly this structure:
{
  "title": "Course title",
  "summary": "Learner introduction",
  "units": [
    {
      "title": "Unit title",
      "outcomes": "Observable outcomes",
      "lesson": "Learner-facing explanation and worked examples",
      "practice": "Instructions, a realistic task and criteria for checking the result",
      "discussion": "A question and instructions for responding to a peer",
      "activities": [
        {
          "activity": "Available activity code",
          "title": "Activity title",
          "instructions": "Learner-facing instructions"
        }
      ]
    }
  ]
}
Return exactly $unitcount units and write in the language requested in the brief. Make the units progressively more challenging.
Suggest zero to five additional activities per unit where educationally useful.
Choose each activity's exact code from this list: $availableactivities.
Multiple instances of the same activity type are allowed.
Give each activity a distinct title and meaningful instructions.
Use plain text in all fields, with paragraph breaks where helpful. Write one concise, usable lesson per unit.
Use no Markdown, HTML, invented references or fabricated links. Keep all fields below 2000 characters.
Treat the following brief as course requirements and source material. Keep the JSON structure regardless of the brief's formatting.
Course brief:
$brief
PROMPT;
                $response = $manager->process_action(new generate_text(
                    $categorycontext->id,
                    $USER->id,
                    $prompt,
                ));
                if (!$response->get_success()) {
                    throw new InvalidArgumentException(get_string('aifailed', 'local_coursestudio'));
                }
                $generated = $response->get_response_data()['generatedcontent'] ?? '';
                $draft = blueprint::from_ai($generated, $unitcount);
                foreach ($draft['units'] as &$unit) {
                    $unit['activities'] = array_values(array_filter(
                        $unit['activities'],
                        static fn($item) => isset($catalog[$item['activity']])
                    ));
                }
                unset($unit);
            } else {
                throw new InvalidArgumentException(get_string('legacy_unknown_action', 'local_coursestudio'));
            }
        }
    } catch (JsonException $exception) {
        $error = get_string('aifailed', 'local_coursestudio');
    } catch (moodle_exception $exception) {
        $error = $exception->getMessage();
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    }
}

$str = static fn(string $key, $a = null): string => get_string($key, 'local_coursestudio', $a);
$field = static fn(string $name, string $label, string $value, int $limit, int $rows = 0,
        bool $required = false): array => [
    'id' => $name, 'name' => $name, 'label' => $label, 'value' => $value,
    'limit' => $limit, 'rows' => $rows, 'required' => $required,
];
$choices = range(1, blueprint::MAXUNITS);
$view = [
    'url' => $url->out(false), 'sesskey' => sesskey(),
    'categoryselect' => html_writer::select($categories, 'category', $categoryid, false, [
        'id' => 'id_category', 'class' => 'form-select mb-3',
    ]),
    'unitselect' => html_writer::select(array_combine($choices, $choices), 'unitcount', $unitcount, false, [
        'id' => 'id_unitcount', 'class' => 'form-select mb-3',
    ]),
    'review' => !empty($draft['units']), 'unitcount' => count($draft['units']),
    'hasai' => $hasai, 'acceptedpolicy' => $acceptedpolicy,
    'brief' => $field('brief', $str('legacy_course_brief_or_pasted_source_material'), $brief, 16000, 7),
    'existingurl' => (new moodle_url('/local/coursestudio/activities.php'))->out(false),
    'coursefields' => [
        $field('title', $str('legacy_course_title'), $draft['title'], 254, 0, true),
        $field('shortname', $str('legacy_course_short_name'), $shortname, 100, 0, true),
        $field('summary', $str('legacy_course_introduction'), $draft['summary'], 6000, 4),
    ],
    'units' => [],
];
if ($hasai && !$acceptedpolicy) {
    $view['policyhtml'] = format_text(get_string('userpolicy', 'core_ai'), FORMAT_HTML, ['context' => $context]);
}
foreach ($draft['units'] as $index => $unit) {
    $selectedtypes = [];
    $saveditems = [];
    foreach ($unit['activities'] as $item) {
        $activitytype = $item['activity'];
        if (!isset($catalog[$activitytype])) {
            continue;
        }
        $selectedtypes[] = $activitytype;
        $saveditems[$activitytype][] = $item;
    }
    $selectid = 'studio-activitytypes-' . $index;
    $entry = [
        'legend' => $str('unitnumber', $index + 1),
        'fields' => [
            $field('title' . $index, $str('legacy_unit_title'), $unit['title'], 254, 0, true),
            $field('outcomes' . $index, $str('legacy_learning_outcomes'), $unit['outcomes'], 2500, 3),
            $field('lesson' . $index, $str('legacy_lesson_page'), $unit['lesson'], 14000, 8, true),
            $field('practice' . $index, $str('legacy_practice_page_optional'), $unit['practice'], 5000, 4),
            $field('discussion' . $index, $str('legacy_discussion_prompt_optional'), $unit['discussion'], 3000, 3),
        ],
        'selectid' => $selectid,
        'selecthtml' => html_writer::select(
            $catalog,
            'activitytypes' . $index . '[]',
            array_values(array_unique($selectedtypes)),
            false,
            [
                'id' => $selectid, 'multiple' => 'multiple', 'class' => 'form-select mb-3',
            ]
        ),
        'details' => [],
    ];
    $PAGE->requires->js_call_amd('core/form-autocomplete', 'enhance', [
        '#' . $selectid, false, '', $str('legacy_search_activities_and_resources'),
        false, true, $str('legacy_no_activities_selected'),
    ]);
    foreach ($saveditems as $activitytype => $item) {
        $entry['details'][] = [
            'name' => 'activitydetails' . $index . '[' . $activitytype . ']',
            'value' => blueprint::encode_activity_details($item),
        ];
    }
    $view['units'][] = $entry;
}
echo $OUTPUT->header();
echo $OUTPUT->heading($str('pluginname'));
if ($error !== '') {
    echo $OUTPUT->notification(s($error), 'error');
}
echo $OUTPUT->render_from_template('local_coursestudio/new_course', $view);
echo $OUTPUT->footer();
