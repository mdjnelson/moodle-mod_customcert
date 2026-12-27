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
 * Feature, language, cron, and miscellaneous callback implementations.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert\callback;

/**
 * Handles feature support, language resolution, cron, and miscellaneous callbacks for customcert.
 *
 * @package    mod_customcert
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class feature_callbacks {
    /**
     * The features this activity supports.
     *
     * @uses FEATURE_GROUPS
     * @uses FEATURE_GROUPINGS
     * @uses FEATURE_GROUPMEMBERSONLY
     * @uses FEATURE_MOD_INTRO
     * @uses FEATURE_COMPLETION_TRACKS_VIEWS
     * @uses FEATURE_GRADE_HAS_GRADE
     * @uses FEATURE_GRADE_OUTCOMES
     * @param string $feature FEATURE_xx constant for requested feature
     * @return mixed True if module supports feature, null if doesn't know
     */
    public static function supports(string $feature) {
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
     * mod_customcert\completion\custom_completion for this instance, and the
     * description shown on the course page when enabled.
     *
     * Without this, cm_info::get_custom_data() never contains 'completionemailed', and core
     * completion silently skips the rule instead of evaluating it.
     *
     * @param \stdClass $coursemodule The coursemodule object (record).
     * @return \cached_cm_info|false
     */
    public static function get_coursemodule_info(\stdClass $coursemodule) {
        global $DB;

        $customcert = $DB->get_record(
            'customcert',
            ['id' => $coursemodule->instance],
            'id, name, intro, introformat, completionemailed'
        );
        if (!$customcert) {
            return false;
        }

        $info = new \cached_cm_info();
        $info->name = $customcert->name;

        if (!empty($coursemodule->showdescription)) {
            // Convert intro to html. Do not filter cached version, filters run at display time.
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
    public static function get_view_actions(): array {
        return ['view', 'view all', 'view report'];
    }

    /**
     * Used for course participation report (in case customcert is added).
     *
     * @return array
     */
    public static function get_post_actions(): array {
        return ['received'];
    }

    /**
     * Function to be run periodically according to the moodle cron.
     *
     * @return bool
     */
    public static function cron(): bool {
        return true;
    }

    /**
     * Get icon mapping for font-awesome.
     *
     * @return array
     */
    public static function get_fontawesome_icon_map(): array {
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
     * @param \stdClass $customcert Certificate record.
     * @param \stdClass|null $user Target user - falls back to global $USER if not specified.
     * @param string|null $courselang Course language, if available.
     * @param bool $usesessionlang Honour the session language. Ignored unless $user is the current user.
     * @return string Language code to use.
     */
    public static function get_language_to_use(
        \stdClass $customcert,
        ?\stdClass $user = null,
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
    public static function apply_runtime_language(string $language): bool {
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
    public static function restore_runtime_language(string $forcelang): void {
        global $SESSION;

        $SESSION->forcelang = $forcelang;
        moodle_setlocale();
    }
}
