<?php
// This file is part of the customcert module for Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Customcert module core interaction API
 *
 * @package    mod_customcert
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use core\output\inplace_editable;
use mod_customcert\edit_element_form;
use mod_customcert\event\issue_deleted;
use mod_customcert\service\certificate_download_service;
use mod_customcert\service\element_factory;
use mod_customcert\service\element_repository;
use mod_customcert\service\form_service;
use mod_customcert\service\issue_repository;
use mod_customcert\service\page_repository;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use mod_customcert\template;

/**
 * Add customcert instance.
 *
 * @param stdClass $data
 * @param mod_customcert_mod_form $mform
 * @return int new customcert instance id
 */
function customcert_add_instance($data, $mform) {
    global $DB;

    $context = context_module::instance($data->coursemodule);
    $template = template::create($data->name, $context->id);

    $data->templateid = $template->get_id();
    $data->protection = form_service::set_protection($data);
    $data->timecreated = time();
    $data->timemodified = $data->timecreated;
    $data->id = $DB->insert_record('customcert', $data);

    $service = template_service::create();
    $service->add_page($template, false);

    return $data->id;
}

/**
 * Update customcert instance.
 *
 * @param stdClass $data
 * @param mod_customcert_mod_form $mform
 * @return bool true
 */
function customcert_update_instance($data, $mform) {
    global $DB;

    $data->protection = form_service::set_protection($data);
    $data->timemodified = time();
    $data->id = $data->instance;

    return $DB->update_record('customcert', $data);
}

/**
 * Given an ID of an instance of this module,
 * this function will permanently delete the instance
 * and any data that depends on it.
 *
 * @param int $id
 * @return bool true if successful
 */
function customcert_delete_instance($id) {
    global $CFG, $DB;

    if (!$customcert = $DB->get_record('customcert', ['id' => $id])) {
        return false;
    }

    // Get the course module as it is used when deleting files.
    if (!$cm = get_coursemodule_from_instance('customcert', $id)) {
        return false;
    }

    $context = context_module::instance($cm->id);

    $issuerepo = new issue_repository();
    $issues = $issuerepo->list_by_certificate($id);
    foreach ($issues as $issue) {
        $event = issue_deleted::create([
            'objectid' => $issue->id,
            'context' => $context,
            'relateduserid' => $issue->userid,
        ]);
        $event->trigger();
    }
    $issuerepo->delete_by_certificate($id);

    if (($templaterecord = (new template_repository())->get_by_id((int)$customcert->templateid)) !== null) {
        $templateservice = template_service::create();
        $templateservice->delete(template::from_record($templaterecord));
    }

    if (!$DB->delete_records('customcert', ['id' => $id])) {
        return false;
    }

    $fs = get_file_storage();
    $fs->delete_area_files($context->id);

    return true;
}

/**
 * This function is used by the reset_course_userdata function in moodlelib.
 * This function will remove all posts from the specified customcert
 * and clean up any related data.
 *
 * @param stdClass $data the data submitted from the reset course.
 * @return array status array
 */
function customcert_reset_userdata($data) {
    $componentstr = get_string('modulenameplural', 'customcert');
    $status = [];

    if (!empty($data->reset_customcert)) {
        (new issue_repository())->delete_by_course((int)$data->courseid);
        $status[] = ['component' => $componentstr, 'item' => get_string('deleteissuedcertificates', 'customcert'),
            'error' => false];
    }

    return $status;
}

/**
 * Implementation of the function for printing the form elements that control
 * whether the course reset functionality affects the customcert.
 *
 * @param mod_customcert_mod_form $mform form passed by reference
 */
function customcert_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'customcertheader', get_string('modulenameplural', 'customcert'));
    $mform->addElement('advcheckbox', 'reset_customcert', get_string('deleteissuedcertificates', 'customcert'));
}

/**
 * Course reset form defaults.
 *
 * @param stdClass $course
 * @return array
 */
function customcert_reset_course_form_defaults($course) {
    return ['reset_customcert' => 1];
}

/**
 * Returns information about received customcert.
 * Used for user activity reports.
 *
 * @param stdClass $course
 * @param stdClass $user
 * @param stdClass $mod
 * @param stdClass $customcert
 * @return stdClass the user outline object
 */
function customcert_user_outline($course, $user, $mod, $customcert) {
    $result = new stdClass();
    if ($issue = (new issue_repository())->find_by_user_certificate((int)$customcert->id, (int)$user->id)) {
        $result->info = get_string('receiveddate', 'customcert');
        $result->time = $issue->timecreated;
    } else {
        $result->info = get_string('notissued', 'customcert');
    }

    return $result;
}

/**
 * Returns information about received customcert.
 * Used for user activity reports.
 *
 * @param stdClass $course
 * @param stdClass $user
 * @param stdClass $mod
 * @param stdClass $customcert
 * @return string the user complete information
 */
function customcert_user_complete($course, $user, $mod, $customcert) {
    global $OUTPUT;
    if ($issue = (new issue_repository())->find_by_user_certificate((int)$customcert->id, (int)$user->id)) {
        echo $OUTPUT->box_start();
        echo get_string('receiveddate', 'customcert') . ": ";
        echo userdate($issue->timecreated);
        echo $OUTPUT->box_end();
    } else {
        print_string('notissued', 'customcert');
    }
}

/**
 * Serves certificate issues and other files.
 *
 * $course and $cm may be null for system-context requests.
 *
 * @param stdClass|null $course
 * @param stdClass|null $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @return bool|null false if file not found, does not return anything if found - just send the file
 */
function customcert_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload) {
    global $CFG, $USER;

    require_once($CFG->libdir . '/filelib.php');

    if ($filearea === 'image') {
        switch ($context->contextlevel) {
            case CONTEXT_MODULE:
                require_login($course, false, $cm);
                break;
            case CONTEXT_COURSE:
                require_login($course, false);
                break;
            case CONTEXT_SYSTEM:
                if (!has_capability('mod/customcert:manage', $context)) {
                    return false;
                }
                break;
            default:
                return false;
        }

        $relativepath = implode('/', $args);
        $fullpath = '/' . $context->id . '/mod_customcert/image/' . $relativepath;

        $fs = get_file_storage();
        $file = $fs->get_file_by_hash(sha1($fullpath));
        if (!$file || $file->is_directory()) {
            return false;
        }

        send_stored_file($file, 0, 0, $forcedownload);
    } else if ($filearea === certificate_download_service::SITE_DOWNLOAD_FILEAREA) {
        // The generated site-wide "download all certificates" archive, only ever served to the
        // user it was generated for.
        if ($context->contextlevel != CONTEXT_SYSTEM) {
            return false;
        }

        require_login();

        if (!has_capability('mod/customcert:viewallcertificates', $context)) {
            return false;
        }

        $itemid = (int) array_shift($args);
        if ($itemid !== (int) $USER->id) {
            return false;
        }

        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'mod_customcert', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }

        send_stored_file($file, 0, 0, true);
    } else if ($filearea === certificate_download_service::INSTANCE_DOWNLOAD_FILEAREA) {
        // The generated "download all issued certificates" archive for an activity, only ever
        // served to the user it was generated for.
        if ($context->contextlevel != CONTEXT_MODULE) {
            return false;
        }

        require_login($course, false, $cm);

        if (!has_capability('mod/customcert:viewreport', $context)) {
            return false;
        }

        $itemid = (int) array_shift($args);
        if ($itemid !== (int) $USER->id) {
            return false;
        }

        $filename = array_pop($args);
        $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

        $fs = get_file_storage();
        $file = $fs->get_file($context->id, 'mod_customcert', $filearea, $itemid, $filepath, $filename);
        if (!$file || $file->is_directory()) {
            return false;
        }

        if (!$cm || !customcert_is_instance_archive_authorised($cm, $file)) {
            return false;
        }

        send_stored_file($file, 0, 0, true);
    }
}

/**
 * Whether the current user may still download an activity's "download all issued certificates" archive.
 *
 * The archive's manifest records the group and the users it was generated for. Every one of those users
 * must still be visible to the current user under the report visibility rules, so access that was lost
 * since the archive was generated (a group change, a deleted issue, ...) is respected. If the manifest is
 * missing or invalid the archive is refused.
 *
 * @param stdClass $cm The certificate course module.
 * @param stored_file $archive The archive being requested.
 * @return bool
 */
function customcert_is_instance_archive_authorised(stdClass $cm, stored_file $archive): bool {
    if ($archive->get_filename() === certificate_download_service::INSTANCE_DOWNLOAD_MANIFEST) {
        return false;
    }

    $manifestfile = get_file_storage()->get_file(
        $archive->get_contextid(),
        $archive->get_component(),
        $archive->get_filearea(),
        $archive->get_itemid(),
        $archive->get_filepath(),
        certificate_download_service::INSTANCE_DOWNLOAD_MANIFEST
    );
    $manifest = $manifestfile ? json_decode($manifestfile->get_content()) : null;
    if (
        !is_object($manifest)
        || !isset($manifest->groupid) || !is_int($manifest->groupid)
        || !isset($manifest->userids) || !is_array($manifest->userids) || !$manifest->userids
    ) {
        return false;
    }
    foreach ($manifest->userids as $userid) {
        if (!is_int($userid) || $userid < 1) {
            return false;
        }
    }

    $visible = (new issue_repository())->get_visible_user_ids((int) $cm->instance, $cm, $manifest->groupid);

    return !array_diff_key(array_flip($manifest->userids), array_flip($visible));
}

/**
 * The features this activity supports.
 *
 * @uses FEATURE_GROUPS
 * @uses FEATURE_GROUPINGS
 * @uses FEATURE_GROUPMEMBERSONLY
 * @uses FEATURE_MOD_INTRO
 * @uses FEATURE_COMPLETION_TRACKS_VIEWS
 * @uses FEATURE_COMPLETION_HAS_RULES
 * @uses FEATURE_GRADE_HAS_GRADE
 * @uses FEATURE_GRADE_OUTCOMES
 * @param string $feature FEATURE_xx constant for requested feature
 * @return mixed True if module supports feature, null if doesn't know
 */
function customcert_supports($feature) {
    switch ($feature) {
        case FEATURE_GROUPINGS:
        case FEATURE_MOD_INTRO:
        case FEATURE_SHOW_DESCRIPTION:
        case FEATURE_COMPLETION_TRACKS_VIEWS:
        case FEATURE_COMPLETION_HAS_RULES:
        case FEATURE_BACKUP_MOODLE2:
        case FEATURE_GROUPS:
            return true;
        case FEATURE_MOD_PURPOSE:
            return MOD_PURPOSE_OTHER;
        default:
            return null;
    }
}

/**
 * Populates the custom completion rules so core completion can evaluate
 * mod_customcert\completion\custom_completion for this instance.
 *
 * Without this, cm_info::get_custom_data() never contains 'completionemailed', and core
 * completion silently skips the rule instead of evaluating it.
 *
 * Also provides the description for display on the course page, as core only does this
 * itself when a module has no get_coursemodule_info callback.
 *
 * @param stdClass $coursemodule The coursemodule object (record).
 * @return cached_cm_info|false
 */
function customcert_get_coursemodule_info($coursemodule) {
    global $DB;

    $customcert = $DB->get_record(
        'customcert',
        ['id' => $coursemodule->instance],
        'id, name, intro, introformat, completionemailed'
    );
    if (!$customcert) {
        return false;
    }

    $info = new cached_cm_info();
    $info->name = $customcert->name;

    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('customcert', $customcert, $coursemodule->id, false);
    }

    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionemailed'] = $customcert->completionemailed;
    }

    return $info;
}

/**
 * Used for course participation report (in case customcert is added).
 *
 * @return array
 */
function customcert_get_view_actions() {
    return ['view', 'view all', 'view report'];
}

/**
 * Used for course participation report (in case customcert is added).
 *
 * @return array
 */
function customcert_get_post_actions() {
    return ['received'];
}

/**
 * Function to be run periodically according to the moodle cron.
 */
function customcert_cron() {
    return true;
}

/**
 * Serve the edit element as a fragment.
 *
 * @param array $args List of named arguments for the fragment loader.
 * @return string
 */
function mod_customcert_output_fragment_editelement($args) {
    $factory = element_factory::build_with_defaults();
    $elementrepo = new element_repository($factory);

    if (empty($args['elementid']) || empty($args['templateid'])) {
        throw new moodle_exception('nopermissions', 'error', '', 'editelement');
    }

    // Verify the supplied templateid belongs to the supplied fragment context.
    $templaterepo = new template_repository();
    $templaterecord = $templaterepo->get_by_id_or_fail((int)$args['templateid']);
    $authorisedcontext = \context::instance_by_id((int)$args['context']->id);
    if ((int)$templaterecord->contextid !== (int)$authorisedcontext->id) {
        throw new moodle_exception('nopermissions', 'error', '', 'editelement');
    }

    // Only users who can manage this template may view the admin edit-element form.
    template::from_record($templaterecord)->require_manage();

    // Load the element, verifying it belongs to the authorised template.
    $element = $elementrepo->get_for_template_or_fail((int)$args['templateid'], (int)$args['elementid']);

    $pageurl = new moodle_url('/mod/customcert/rearrange.php', ['pid' => $element->pageid]);
    $form = new edit_element_form($pageurl, ['element' => $element]);

    return $form->render();
}

/**
 * This function extends the settings navigation block for the site.
 *
 * It is safe to rely on PAGE here as we will only ever be within the module
 * context when this is called.
 *
 * @param settings_navigation $settings
 * @param navigation_node $customcertnode
 */
function customcert_extend_settings_navigation(settings_navigation $settings, navigation_node $customcertnode) {
    global $DB, $PAGE;

    $keys = $customcertnode->get_children_key_list();
    $beforekey = null;
    $i = array_search('modedit', $keys);
    if ($i === false && array_key_exists(0, $keys)) {
        $beforekey = $keys[0];
    } else if (array_key_exists($i + 1, $keys)) {
        $beforekey = $keys[$i + 1];
    }

    if (has_capability('mod/customcert:manage', $settings->get_page()->cm->context)) {
        $templateid = $DB->get_field('customcert', 'templateid', ['id' => $settings->get_page()->cm->instance]);
        $node = navigation_node::create(
            get_string('editcustomcert', 'customcert'),
            new moodle_url('/mod/customcert/edit.php', ['tid' => $templateid]),
            navigation_node::TYPE_SETTING,
            null,
            'mod_customcert_edit',
            new pix_icon('t/edit', '')
        );
        $customcertnode->add_node($node, $beforekey);
    }

    if (has_capability('mod/customcert:verifycertificate', $settings->get_page()->cm->context)) {
        $node = navigation_node::create(
            get_string('verifycertificate', 'customcert'),
            new moodle_url('/mod/customcert/verify_certificate.php', ['contextid' => $settings->get_page()->cm->context->id]),
            navigation_node::TYPE_SETTING,
            null,
            'mod_customcert_verify_certificate',
            new pix_icon('t/check', '')
        );
        $customcertnode->add_node($node, $beforekey);
    }

    return $customcertnode->trim_if_empty();
}

/**
 * Add nodes to myprofile page.
 *
 * @param \core_user\output\myprofile\tree $tree Tree object
 * @param stdClass $user user object
 * @param bool $iscurrentuser
 * @param stdClass $course Course object
 * @return void
 */
function mod_customcert_myprofile_navigation(core_user\output\myprofile\tree $tree, $user, $iscurrentuser, $course) {
    global $USER;

    if (
        ($user->id != $USER->id)
            && !has_capability('mod/customcert:viewallcertificates', context_system::instance())
    ) {
        return;
    }

    $params = [
        'userid' => $user->id,
    ];
    if ($course) {
        $params['course'] = $course->id;
    }
    $url = new moodle_url('/mod/customcert/my_certificates.php', $params);
    $node = new core_user\output\myprofile\node(
        'miscellaneous',
        'mycustomcerts',
        get_string('mycertificates', 'customcert'),
        null,
        $url
    );
    $tree->add_node($node);
}

/**
 * Handles editing the 'name' of the element in a list.
 *
 * @param string $itemtype
 * @param int $itemid
 * @param string $newvalue
 * @return \core\output\inplace_editable
 */
function mod_customcert_inplace_editable($itemtype, $itemid, $newvalue) {
    global $PAGE;

    if ($itemtype === 'elementname') {
        $factory = element_factory::build_with_defaults();
        $elementrepo = new element_repository($factory);

        // This callback receives only $itemid with no template context; ownership is resolved by walking
        // element -> page -> template immediately after. customcert-allow-raw-element-lookup.
        $element = $elementrepo->get_by_id_or_fail((int)$itemid); // phpcs:ignore
        $page = (new page_repository())->get_by_id_or_fail((int)$element->pageid);

        $template = template::from_record((new template_repository())->get_by_id_or_fail((int)$page->templateid));
        if ($cm = $template->get_cm()) {
            require_login($cm->course, false, $cm);
        } else {
            $PAGE->set_context(context_system::instance());
            require_login();
        }
        $template->require_manage();

        $newname = clean_param($newvalue, PARAM_TEXT);
        $elementrepo->update_name((int)$element->id, $newname, (int)$template->get_contextid());

        return new inplace_editable(
            'mod_customcert',
            'elementname',
            $element->id,
            true,
            $newname,
            $newname
        );
    }
}

/**
 * Get icon mapping for font-awesome.
 */
function mod_customcert_get_fontawesome_icon_map() {
    return [
        'mod_customcert:download' => 'fa-download',
    ];
}

/**
 * Determine which language should be used for this certificate or email.
 *
 * Precedence:
 *   1. Certificate's forced language.
 *   2. Course language.
 *   3. Current session language, only when $usesessionlang is true and the language is installed.
 *   4. User profile language.
 *   5. Site default.
 *
 * @param stdClass $customcert Certificate record.
 * @param stdClass|null $user Target user - falls back to global $USER if not specified.
 * @param string|null $courselang Course language, if available.
 * @param bool $usesessionlang Honour the session language. Ignored unless $user is the current user.
 * @return string Language code to use.
 */
function mod_customcert_get_language_to_use(
    stdClass $customcert,
    ?stdClass $user = null,
    ?string $courselang = null,
    bool $usesessionlang = false
): string {
    global $CFG, $SESSION, $USER;

    if (empty($user)) {
        $user = $USER;
    }

    if (!empty($customcert->language)) {
        return $customcert->language;
    }

    if (!empty($courselang)) {
        return $courselang;
    }

    if (
        $usesessionlang
        && !empty($USER->id)
        && !empty($user->id)
        && (int)$user->id === (int)$USER->id
        && !empty($SESSION->lang)
        && array_key_exists($SESSION->lang, get_string_manager()->get_list_of_translations())
    ) {
        return $SESSION->lang;
    }

    if (!empty($user) && !empty($user->lang)) {
        return $user->lang;
    }

    return $CFG->lang;
}

/**
 * Apply a runtime language switch for the current execution context.
 *
 * @param string $language The language code (e.g. 'es_co')
 * @return bool True if language was switched.
 */
function mod_customcert_apply_runtime_language(string $language): bool {
    if (empty($language)) {
        return false;
    }

    $activelangs = get_string_manager()->get_list_of_translations();
    $current = current_language();

    if (array_key_exists($language, $activelangs) && $language !== $current) {
        force_current_language($language);
        return true;
    }

    return false;
}

/**
 * Restore a forced language override captured before applying a runtime language switch.
 *
 * The override is not validated, unlike force_current_language(), which declines a language the site does not
 * offer, such as one excluded by the language list, and would leave the switched language active.
 *
 * @param string $forcelang The previous $SESSION->forcelang value, an empty string for none.
 * @return void
 */
function mod_customcert_restore_runtime_language(string $forcelang): void {
    global $SESSION;

    $SESSION->forcelang = $forcelang;
    moodle_setlocale();
}
