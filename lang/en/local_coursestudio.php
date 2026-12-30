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

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'AI Course Studio';
$string['nocategories'] = 'You need permission to create, edit and view hidden courses and add Pages in a Moodle course category.';
$string['created'] = 'Your hidden course is ready to review and edit.';
$string['aiunavailable'] = 'AI drafting requires an enabled Moodle text generation provider and acceptance of Moodle’s AI policy through an enabled AI tool, such as Generate text in the Moodle editor.';
$string['aidisclosure'] = 'Generating a draft sends your brief to the AI provider configured for this Moodle site. Use material you are authorized to share.';
$string['aifailed'] = 'The AI provider did not return a complete draft. Try a shorter brief or fewer units, or start with blank units.';
$string['invalidactivity'] = 'This activity or section is unavailable in the course.';

$string['draftbusy'] = 'This section draft is busy. Please try again.';
$string['staledraft'] = 'This draft was saved in another tab. The most recent saved version is shown. Copy any unsaved changes from the other tab before trying again.';
$string['draftsaved'] = 'Section draft saved.';
$string['draftlimit'] = 'You can review up to ten new items at a time. Create or remove some items before adding more.';
$string['selectitems'] = 'Choose at least one activity or resource.';
$string['sectionposition'] = 'Section {$a->current} of {$a->total}';
$string['previoussection'] = 'Previous section';
$string['nextsection'] = 'Next section';
$string['subject'] = 'Subject';
$string['description'] = 'Description';
$string['activities'] = 'Activities';
$string['resources'] = 'Resources';
$string['selectactivities'] = 'Search activities';
$string['selectresources'] = 'Search resources';
$string['nonechosen'] = 'None selected';
$string['instructions'] = 'Additional AI instructions (optional)';
$string['generate'] = 'Generate with AI';
$string['manual'] = 'Prepare without AI';
$string['save'] = 'Save draft';
$string['savedlabel'] = 'Saved in this course';
$string['review'] = 'Review new items';
$string['refine'] = 'Refine with AI';
$string['remove'] = 'Remove draft item';
$string['duplicate'] = 'Add another of this type';
$string['title'] = 'Title';
$string['content'] = 'Content and instructions';
$string['automatic'] = 'Automatic creation (hidden)';
$string['nativesetup'] = 'Native Moodle setup required';
$string['insert'] = 'Create items and continue';
$string['insertlast'] = 'Create items';
$string['createditems'] = '{$a->created} hidden items created; {$a->pending} saved for Moodle setup.';
$string['history'] = 'Saved and created items';
$string['overview'] = 'Course progress';
$string['sectionstatus'] = '{$a->draft} new drafts, {$a->created} created or linked, {$a->pending} awaiting setup';
$string['openactivity'] = 'Open Moodle activity';
$string['opensetup'] = 'Open Moodle setup in a new tab';
$string['linkactivity'] = 'Link the activity you created';
$string['linkexisting'] = 'Select the matching activity in this section';
$string['linked'] = 'Activity linked to your saved plan.';
$string['alreadyused'] = 'That Moodle activity is already linked to an item.';
$string['deletedactivity'] = 'Moodle activity no longer exists in this section; saved content retained.';
$string['unavailabletype'] = 'This type is no longer available. Saved content is retained.';
$string['invalidrow'] = 'Select a valid draft item.';
$string['invalidrequest'] = 'An invalid request was received. Your saved draft has been retained.';
$string['acceptpolicy'] = 'Accept AI policy';
$string['opencourse'] = 'Open course';
$string['emptyhistory'] = 'No items have been created or prepared in this section.';
$string['sectionhelp'] = 'Choose multiple activities and resources from this site. Add optional AI instructions, review the drafts, and create them. Save or move between sections to keep your work.';
$string['nativehelp'] = 'Pages, forums and text and media areas can be created automatically. Other types remain saved until you configure them in Moodle. Copy the saved content into the native setup form and then link the resulting activity.';
$string['savehelp'] = 'Changes are saved when you use Save draft, generate, review, create, or move between sections. Save before closing the page.';
$string['privacy:metadata:drafts'] = 'Private authoring drafts, including course section content and generated or configured item history.';
$string['privacy:metadata:userid'] = 'The user who authored the draft.';
$string['privacy:metadata:courseid'] = 'The course containing the draft.';
$string['privacy:metadata:sectionid'] = 'The stable course section record identifier.';
$string['privacy:metadata:revision'] = 'The draft revision used to prevent conflicting edits.';
$string['privacy:metadata:draftdata'] = 'Subject, description, prompts, selections, reviewed content, pending and linked activities.';
$string['privacy:metadata:timemodified'] = 'The last time the draft was saved.';
$string['privacy:metadata:ai'] = 'On request, the Moodle AI subsystem processes the supplied authoring brief and course context through the configured AI provider.';

$string['coursestudio:use'] = 'Use AI Course Studio in a course';
$string['editpending'] = 'Return to review';

$string['legacy_moodle_has_no_enabled_provider_for_generate_t'] = 'Moodle has no enabled provider for Generate text.';
$string['legacy_moodle_could_not_save_your_ai_policy_acceptan'] = 'Moodle could not save your AI policy acceptance.';
$string['legacy_enter_between_1_and_12_units'] = 'Enter between 1 and 12 units.';
$string['legacy_choose_no_more_than_ten_activities_per_sectio'] = 'Choose no more than ten activities per section.';
$string['legacy_an_activity_is_unavailable_in_this_category'] = 'An activity is unavailable in this category.';
$string['legacy_unknown_action'] = 'Unknown action.';
$string['legacy_course_category'] = 'Course category';
$string['legacy_number_of_units'] = 'Number of units';
$string['legacy_generate_draft_with_ai'] = 'Generate draft with AI';
$string['legacy_accept_ai_policy'] = 'Accept AI policy';
$string['legacy_start_with_blank_units'] = 'Start with blank units';
$string['legacy_plan_multiple_additional_activities_and_resou'] = 'Plan multiple additional activities and resources for each unit. After course creation, open its Moodle setup form from your activity plan. The plan is saved in your course authoring workspace.';
$string['legacy_unit'] = 'Unit ';
$string['legacy_select_activities_and_resources'] = 'Select activities and resources';
$string['legacy_select_up_to_ten_different_activities_or_reso'] = 'Select up to ten different activities or resources.';
$string['legacy_create_hidden_moodle_course'] = 'Create hidden Moodle course';
$string['legacy_course_id_the_number_at_the_end_of_the_course'] = 'Course ID (the number at the end of the course URL)';
$string['legacy_choose_activities'] = 'Choose activities';
$string['legacy_review_your_course'] = 'Review your course';
$string['legacy_additional_activities_and_resources'] = 'Additional activities and resources';
$string['legacy_add_to_an_existing_course'] = 'Add to an existing course';
$string['legacy_course_brief_or_pasted_source_material'] = 'Course brief or pasted source material';
$string['legacy_course_title'] = 'Course title';
$string['legacy_course_short_name'] = 'Course short name';
$string['legacy_course_introduction'] = 'Course introduction';
$string['legacy_unit_title'] = 'Unit title';
$string['legacy_learning_outcomes'] = 'Learning outcomes';
$string['legacy_lesson_page'] = 'Lesson page';
$string['legacy_practice_page_optional'] = 'Practice page (optional)';
$string['legacy_discussion_prompt_optional'] = 'Discussion prompt (optional)';
$string['legacy_search_activities_and_resources'] = 'Search activities and resources';
$string['legacy_no_activities_selected'] = 'No activities selected';
$string['legacy_too_many_additional_activities'] = 'Too many additional activities.';
$string['legacy_invalid_activity'] = 'Invalid activity.';
$string['legacy_invalid_activity_type'] = 'Invalid activity type.';
$string['legacy_each_unit_needs_its_own_fields'] = 'Each unit needs its own fields.';
$string['legacy_invalid_activity_list'] = 'Invalid activity list.';
$string['legacy_the_ai_response_did_not_contain_a_course_draf'] = 'The AI response did not contain a course draft.';
$string['legacy_the_ai_returned_a_different_number_of_units_t'] = 'The AI returned a different number of units. Try again with fewer units.';
$string['legacy_another_course_is_being_created_try_again_sho'] = 'Another course is being created. Try again shortly.';
$string['legacy_that_short_name_is_already_in_use_enter_a_dif'] = 'That short name is already in use. Enter a different short name.';
$string['legacy_select_a_regular_moodle_course'] = 'Select a regular Moodle course.';
$string['legacy_select_a_standard_course_section'] = 'Select a standard course section.';
$string['legacy_select_at_least_one_activity'] = 'Select at least one activity.';
$string['legacy_this_activity_requires_moodle_setup'] = 'This activity requires Moodle setup.';
$string['legacy_the_course_is_busy_try_again_shortly'] = 'The course is busy. Try again shortly.';

$string['invalidtext'] = 'Enter valid text for {$a}.';
$string['textlimit'] = 'Check {$a->label}. The maximum is {$a->limit} characters.';

$string['unitnumber'] = 'Unit {$a}';
$string['validation_activity_content'] = 'activity content';
$string['validation_activity_instructions'] = 'activity instructions';
$string['validation_activity_title'] = 'activity title';
$string['validation_activity_type'] = 'activity type';
$string['validation_content'] = 'content';
$string['validation_course_brief'] = 'course brief';
$string['validation_course_introduction'] = 'course introduction';
$string['validation_course_short_name'] = 'course short name';
$string['validation_course_title'] = 'course title';
$string['validation_description'] = 'description';
$string['validation_instructions'] = 'instructions';
$string['validation_subject'] = 'subject';
$string['validation_title'] = 'title';
$string['validation_unit_discussion'] = 'Unit {$a} discussion';
$string['validation_unit_lesson'] = 'Unit {$a} lesson';
$string['validation_unit_outcomes'] = 'Unit {$a} outcomes';
$string['validation_unit_practice'] = 'Unit {$a} practice';
$string['validation_unit_title'] = 'Unit {$a} title';


$string['privacy:metadata:id'] = 'The saved draft record identifier.';
$string['privacy:metadata:aicontext'] = 'The course or category context in which AI is requested.';
$string['privacy:metadata:aiprompt'] = 'Teacher authoring instructions and relevant course context sent for generation.';
$string['privacy:metadata:airesponse'] = 'Text generated by the configured AI provider.';

$string['restoreinvaliddraft'] = 'An invalid AI Course Studio draft was skipped during restore.';
