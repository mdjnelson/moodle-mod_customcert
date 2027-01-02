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
 * Instance lifecycle callback implementations.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert\callback;

use mod_customcert\event\issue_deleted;
use mod_customcert\service\code_generator_registry;
use mod_customcert\service\email_customisation;
use mod_customcert\service\form_service;
use mod_customcert\service\issue_repository;
use mod_customcert\service\template_repository;
use mod_customcert\service\template_service;
use mod_customcert\template;

/**
 * Handles add/update/delete lifecycle callbacks for the customcert activity instance.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class instance_callbacks {
    /**
     * Add customcert instance.
     *
     * @param \stdClass $data
     * @param \mod_customcert_mod_form $mform
     * @return int new customcert instance id
     */
    public static function add_instance(\stdClass $data, $mform): int {
        global $DB;

        $context = \context_module::instance($data->coursemodule);
        self::remove_unauthorised_email_overrides($data, fn() => \context_course::instance($data->course));
        $template = template::create($data->name, $context->id);

        $data->templateid = $template->get_id();
        $data->protection = form_service::set_protection($data);
        self::prepare_code_generator($data, true);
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
     * @param \stdClass $data
     * @param \mod_customcert_mod_form $mform
     * @return bool true
     */
    public static function update_instance(\stdClass $data, $mform): bool {
        global $DB;

        self::remove_unauthorised_email_overrides($data, fn() => \context_module::instance($data->coursemodule));
        $data->protection = form_service::set_protection($data);
        self::prepare_code_generator($data, false);
        $data->timemodified = time();
        $data->id = $data->instance;

        return $DB->update_record('customcert', $data);
    }

    /**
     * Works out the code generator and settings to store from the submitted data.
     *
     * A new activity starts with the site default generator and its default settings. An existing one is changed only
     * when a generator is submitted, and keeps its stored selection and settings when that generator is not installed.
     *
     * @param \stdClass $data The submitted activity data, which is changed.
     * @param bool $isnew Whether the activity is being added.
     */
    private static function prepare_code_generator(\stdClass $data, bool $isnew): void {
        global $DB;

        $registry = code_generator_registry::create();
        $submitted = isset($data->codegenerator) && is_string($data->codegenerator) ? $data->codegenerator : null;

        if (!$isnew && $submitted === null) {
            unset($data->codegenerator, $data->codegeneratorconfig);
            return;
        }

        if ($submitted !== null && !$registry->has($submitted)) {
            if ($isnew) {
                $submitted = null;
            } else {
                // Keep what is stored, as the generator cannot be validated or configured.
                unset($data->codegenerator, $data->codegeneratorconfig);
                return;
            }
        }

        $stored = $isnew ? null : $DB->get_record('customcert', ['id' => $data->instance], 'codegenerator');
        $name = $submitted ?? $registry->get_default_name();
        $config = $registry->get_submitted_config($name, $data);
        if ($config === null && isset($data->codegeneratorconfig) && is_array($data->codegeneratorconfig)) {
            $config = $data->codegeneratorconfig;
        }

        if ($config === null && $stored && $stored->codegenerator === $name) {
            // Unchanged generator without submitted settings.
            unset($data->codegeneratorconfig);
        } else {
            try {
                $data->codegeneratorconfig = $registry->encode_config($name, $config);
            } catch (\Throwable $e) {
                debugging("Code generator '{$name}' configuration failed: " . $e->getMessage(), DEBUG_DEVELOPER);
                if (!$isnew) {
                    // Keep the stored selection and settings rather than replace them with the defaults.
                    unset($data->codegenerator, $data->codegeneratorconfig);
                    return;
                }
                $data->codegeneratorconfig = null;
            }
        }
        $data->codegenerator = $name;
    }

    /**
     * Remove the email subject and message overrides from the data when the current user may not manage them.
     *
     * A call with no user, such as from the command line or cron, is not restricted.
     *
     * @param \stdClass $data The submitted activity data.
     * @param callable $getcontext Returns the course context for a new activity, otherwise the activity context.
     */
    private static function remove_unauthorised_email_overrides(\stdClass $data, callable $getcontext): void {
        global $USER;

        $submitted = array_filter(email_customisation::FIELDS, fn($field) => property_exists($data, $field));
        if ($submitted && !empty($USER->id) && !has_capability('mod/customcert:manageemailmessages', $getcontext())) {
            foreach ($submitted as $field) {
                unset($data->{$field});
            }
        }
    }

    /**
     * Given an ID of an instance of this module,
     * this function will permanently delete the instance
     * and any data that depends on it.
     *
     * @param int $id
     * @return bool true if successful
     */
    public static function delete_instance(int $id): bool {
        global $DB;

        if (!$customcert = $DB->get_record('customcert', ['id' => $id])) {
            return false;
        }

        // Get the course module as it is used when deleting files.
        if (!$cm = get_coursemodule_from_instance('customcert', $id)) {
            return false;
        }

        $context = \context_module::instance($cm->id);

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
}
