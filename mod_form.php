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
 * This file contains the instance add/edit form.
 *
 * @package    mod_customcert
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\email_customisation;
use mod_customcert\service\form_service;
use mod_customcert\service\pdf_generation_service;

defined('MOODLE_INTERNAL') || die('Direct access to this script is forbidden.');

require_once($CFG->dirroot . '/course/moodleform_mod.php');

/**
 * Instance add/edit form.
 *
 * @package    mod_customcert
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_customcert_mod_form extends moodleform_mod {
    #[\Override]
    public function definition() {
        global $CFG;

        $mform =& $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));

        $mform->addElement('text', 'name', get_string('name', 'customcert'), ['size' => '64']);
        if (!empty($CFG->formatstringstriptags)) {
            $mform->setType('name', PARAM_TEXT);
        } else {
            $mform->setType('name', PARAM_CLEANHTML);
        }
        $mform->addRule('name', null, 'required', null, 'client');

        $this->standard_intro_elements(get_string('description', 'customcert'));

        $mform->addElement('header', 'options', get_string('options', 'customcert'));

        $deliveryoptions = [
            pdf_generation_service::DELIVERY_OPTION_INLINE => get_string('deliveryoptioninline', 'customcert'),
            pdf_generation_service::DELIVERY_OPTION_DOWNLOAD => get_string('deliveryoptiondownload', 'customcert'),
        ];
        $mform->addElement('select', 'deliveryoption', get_string('deliveryoptions', 'customcert'), $deliveryoptions);
        $mform->setDefault('deliveryoption', pdf_generation_service::DELIVERY_OPTION_INLINE);

        $mform->addElement('advcheckbox', 'usecustomfilename', get_string('usecustomfilename', 'customcert'));
        $mform->addHelpButton('usecustomfilename', 'usecustomfilename', 'customcert');
        $mform->setDefault('usecustomfilename', 0);

        $mform->addElement('text', 'customfilenamepattern', get_string('customfilenamepattern', 'customcert'), ['size' => '50']);
        $mform->setType('customfilenamepattern', PARAM_TEXT);
        $mform->addHelpButton('customfilenamepattern', 'customfilenamepattern', 'customcert');
        $mform->disabledIf('customfilenamepattern', 'usecustomfilename', 'notchecked');

        $codegenerationmethods = [
            certificate_issue_service::CODE_METHOD_UPPER_LOWER_DIGITS =>
                get_string('codegenerationmethod_upperlowerdigits', 'customcert'),
            certificate_issue_service::CODE_METHOD_DIGITS_WITH_HYPHENS =>
                get_string('codegenerationmethod_digitshyphens', 'customcert'),
        ];
        $mform->addElement(
            'select',
            'codegenerationmethod',
            get_string('codegenerationmethod', 'customcert'),
            $codegenerationmethods
        );
        $mform->setDefault('codegenerationmethod', certificate_issue_service::get_default_code_generation_method());
        $mform->addHelpButton('codegenerationmethod', 'codegenerationmethod', 'customcert');
        $mform->setType('codegenerationmethod', PARAM_INT);

        $maxlength = certificate_issue_service::CODE_AFFIX_MAX_LENGTH;
        $codeaffixdefaults = [
            'codeprefix' => certificate_issue_service::get_default_code_prefix(),
            'codesuffix' => certificate_issue_service::get_default_code_suffix(),
        ];
        foreach ($codeaffixdefaults as $name => $default) {
            $mform->addElement('text', $name, get_string($name, 'customcert'), ['size' => $maxlength, 'maxlength' => $maxlength]);
            $mform->setType($name, PARAM_ALPHANUMEXT);
            $mform->setDefault($name, $default);
            $mform->addRule($name, get_string('maximumchars', '', $maxlength), 'maxlength', $maxlength, 'client');
            $mform->addHelpButton($name, $name, 'customcert');
        }

        $mform->addElement('selectyesno', 'keeplocalcopy', get_string('keeplocalcopy', 'customcert'));
        $mform->setDefault('keeplocalcopy', get_config('customcert', 'keeplocalcopy'));
        $mform->addHelpButton('keeplocalcopy', 'keeplocalcopy', 'customcert');
        $mform->setType('keeplocalcopy', PARAM_INT);

        if (has_capability('mod/customcert:manageemailstudents', $this->get_context())) {
            $mform->addElement('selectyesno', 'emailstudents', get_string('emailstudents', 'customcert'));
            $mform->setDefault('emailstudents', get_config('customcert', 'emailstudents'));
            $mform->addHelpButton('emailstudents', 'emailstudents', 'customcert');
            $mform->setType('emailstudents', PARAM_INT);
        }

        if (has_capability('mod/customcert:managenotifystudents', $this->get_context())) {
            $mform->addElement('selectyesno', 'notifystudents', get_string('notifystudents', 'customcert'));
            $mform->setDefault('notifystudents', get_config('customcert', 'notifystudents'));
            $mform->addHelpButton('notifystudents', 'notifystudents', 'customcert');
            $mform->setType('notifystudents', PARAM_INT);
        }

        if (has_capability('mod/customcert:manageemailteachers', $this->get_context())) {
            $mform->addElement('selectyesno', 'emailteachers', get_string('emailteachers', 'customcert'));
            $mform->setDefault('emailteachers', get_config('customcert', 'emailteachers'));
            $mform->addHelpButton('emailteachers', 'emailteachers', 'customcert');
            $mform->setType('emailteachers', PARAM_INT);
        }

        if (has_capability('mod/customcert:manageemailothers', $this->get_context())) {
            $mform->addElement('text', 'emailothers', get_string('emailothers', 'customcert'), ['size' => '40']);
            $mform->addHelpButton('emailothers', 'emailothers', 'customcert');
            $mform->setDefault('emailothers', get_config('customcert', 'emailothers'));
            $mform->setType('emailothers', PARAM_TEXT);
        }

        if (has_capability('mod/customcert:manageautomaticissuance', $this->get_context())) {
            $mform->addElement('advcheckbox', 'issueautomatically', get_string('issueautomatically', 'customcert'));
            $mform->addHelpButton('issueautomatically', 'issueautomatically', 'customcert');
            $mform->setDefault('issueautomatically', 0);
            $mform->setType('issueautomatically', PARAM_INT);
        }

        if (has_capability('mod/customcert:manageverifyany', $this->get_context())) {
            $mform->addElement('selectyesno', 'verifyany', get_string('verifycertificateanyone', 'customcert'));
            $mform->addHelpButton('verifyany', 'verifycertificateanyone', 'customcert');
            $mform->setDefault('verifyany', get_config('customcert', 'verifyany'));
            $mform->setType('verifyany', PARAM_INT);
        }

        if (has_capability('mod/customcert:managerequiredtime', $this->get_context())) {
            $mform->addElement('text', 'requiredtime', get_string('coursetimereq', 'customcert'), ['size' => '3']);
            $mform->addHelpButton('requiredtime', 'coursetimereq', 'customcert');
            $mform->setDefault('requiredtime', get_config('customcert', 'requiredtime'));
            $mform->setType('requiredtime', PARAM_INT);
        }

        if (has_capability('mod/customcert:manageprotection', $this->get_context())) {
            $mform->addElement(
                'checkbox',
                'protection_print',
                get_string('setprotection', 'customcert'),
                get_string('print', 'customcert')
            );
            $mform->addElement('checkbox', 'protection_modify', '', get_string('modify', 'customcert'));
            $mform->addElement('checkbox', 'protection_copy', '', get_string('copy', 'customcert'));
            $mform->addHelpButton('protection_print', 'setprotection', 'customcert');
            $mform->setType('protection_print', PARAM_BOOL);
            $mform->setType('protection_modify', PARAM_BOOL);
            $mform->setType('protection_copy', PARAM_BOOL);
        }

        if (has_capability('mod/customcert:managelanguages', $this->get_context())) {
            $languages = get_string_manager()->get_list_of_translations();
            $languages = ['' => get_string('forceno')] + $languages;
            $mform->addElement('select', 'language', get_string('forcelanguage'), $languages);
        }

        if (has_capability('mod/customcert:manageemailmessages', $this->get_context())) {
            $mform->addElement('header', 'emailmessages', get_string('emailmessages', 'customcert'));
            $mform->setExpanded('emailmessages', false);
            $mform->addElement('static', 'emailmessagesinfo', '', get_string('emailmessagesinfo', 'customcert'));

            foreach (email_customisation::FIELDS as $name) {
                $type = str_ends_with($name, 'subject') ? 'text' : 'textarea';
                $attributes = $type === 'text' ? ['size' => '64'] : ['rows' => 6, 'cols' => 64];
                $mform->addElement($type, $name, get_string($name . 'custom', 'customcert'), $attributes);
                $mform->addHelpButton($name, $name . 'custom', 'customcert');
                // Kept as entered, as it is escaped when an email is built.
                $mform->setType($name, PARAM_RAW);
            }
        }

        $this->standard_coursemodule_elements();

        $this->add_action_buttons();
    }

    #[\Override]
    public function add_completion_rules() {
        $mform =& $this->_form;
        $suffix = $this->get_suffix();
        $completionemailedel = 'completionemailed' . $suffix;

        $mform->addElement('checkbox', $completionemailedel, '', get_string('completionemailed', 'customcert'));
        $mform->setType($completionemailedel, PARAM_BOOL);
        $mform->addHelpButton($completionemailedel, 'completionemailed', 'customcert');

        // The emailstudents field itself is not part of the completion section, so it is never
        // suffixed. Moodle's Default activity completion form does not include normal module
        // fields such as emailstudents, so this dependency is instance-form only (see
        // tests/mod_form_completion_test.php).
        if (has_capability('mod/customcert:manageemailstudents', $this->get_context())) {
            // If user can manage email students, disable completion when emailstudents is not checked.
            $mform->disabledIf($completionemailedel, 'emailstudents', 'eq', 0);
        } else {
            // If the user can't manage email students, they have no way to guarantee emailstudents
            // is (or will remain) enabled for this instance, so fall back to its effective value.
            if (!$this->get_effective_emailstudents()) {
                // If emailstudents isn't enabled for this instance, disable the checkbox entirely.
                $mform->addElement(
                    'static',
                    'completionemailed_disabled_note' . $suffix,
                    '',
                    get_string('completionemailedemailerror', 'customcert')
                );
                $mform->setConstant($completionemailedel, 0);
            }
        }

        return [$completionemailedel];
    }

    #[\Override]
    public function completion_rule_enabled($data) {
        return !empty($data['completionemailed' . $this->get_suffix()]);
    }

    #[\Override]
    public function data_preprocessing(&$defaultvalues) {
        // Set the values in the form to what has been set in database if updating
        // or set default configured values if creating.
        if (!empty($defaultvalues['update'])) {
            if (!empty($defaultvalues['protection'])) {
                $protection = $this->build_protection_data($defaultvalues['protection']);

                $defaultvalues['protection_print'] = $protection->protection_print;
                $defaultvalues['protection_modify'] = $protection->protection_modify;
                $defaultvalues['protection_copy'] = $protection->protection_copy;
            }
        } else {
            $defaultvalues['protection_print'] = get_config('customcert', 'protection_print');
            $defaultvalues['protection_modify'] = get_config('customcert', 'protection_modify');
            $defaultvalues['protection_copy'] = get_config('customcert', 'protection_copy');
        }
    }

    /**
     * Post process form data.
     *
     * @param stdClass $data
     *
     * @throws dml_exception
     */
    #[\Override]
    public function data_postprocessing($data) {
        global $DB;

        parent::data_postprocessing($data);

        // Clear the rule whenever automatic completion isn't active, so a submitted
        // completion = NONE/MANUAL doesn't leave a stale completionemailed = 1 in place.
        if (!empty($data->completionunlocked)) {
            $suffix = $this->get_suffix();
            $completionel = 'completion' . $suffix;
            $completionemailedel = 'completionemailed' . $suffix;
            $autocompletion = !empty($data->{$completionel}) && $data->{$completionel} == COMPLETION_TRACKING_AUTOMATIC;
            if (empty($data->{$completionemailedel}) || !$autocompletion) {
                $data->{$completionemailedel} = 0;
            }
        }

        // If creating a new activity.
        if (!empty($data->add)) {
            foreach ($this->get_options_elements_with_required_caps() as $name => $capability) {
                if (!isset($data->$name) && !has_capability($capability, $this->get_context())) {
                    $data->$name = get_config('customcert', $name);
                }
            }
        } else {
            // If updating, but a user can't manage protection, then get data from database.
            if (!has_capability('mod/customcert:manageprotection', $this->get_context())) {
                $customcert = $DB->get_record('customcert', ['id' => $data->instance]);

                $protection = $this->build_protection_data($customcert->protection);
                $data->protection_print = $protection->protection_print;
                $data->protection_modify = $protection->protection_modify;
                $data->protection_copy = $protection->protection_copy;
            }
        }
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        if (!empty($data['requiredtime'])) {
            if ((!is_number($data['requiredtime']) || $data['requiredtime'] < 0)) {
                $errors['requiredtime'] = get_string('requiredtimenotvalid', 'customcert');
            }
        }

        // Server-side guard against a crafted POST bypassing the JS-side disabledIf(). The
        // emailstudents field is absent from $data without manageemailstudents.
        $completionemailedel = 'completionemailed' . $this->get_suffix();
        if (!empty($data[$completionemailedel])) {
            $emailstudents = array_key_exists('emailstudents', $data)
                ? !empty($data['emailstudents'])
                : $this->get_effective_emailstudents();
            if (!$emailstudents) {
                $errors[$completionemailedel] = get_string('completionemailedemailerror', 'customcert');
            }
        }

        return $errors;
    }

    /**
     * The effective emailstudents value when the field isn't present in the submitted/current
     * data (i.e. the user lacks mod/customcert:manageemailstudents): the stored value for an
     * existing instance, or the site default for a new one.
     *
     * @return bool
     */
    private function get_effective_emailstudents(): bool {
        if (!empty($this->current->add)) {
            return (bool)get_config('customcert', 'emailstudents');
        }

        return !empty($this->current->emailstudents);
    }

    /**
     * Get a list of all options form elements with required capabilities for managing each element.
     *
     * @return array
     */
    protected function get_options_elements_with_required_caps() {
        return [
            'emailstudents' => 'mod/customcert:manageemailstudents',
            'notifystudents' => 'mod/customcert:managenotifystudents',
            'emailteachers' => 'mod/customcert:manageemailteachers',
            'emailothers' => 'mod/customcert:manageemailothers',
            'issueautomatically' => 'mod/customcert:manageautomaticissuance',
            'verifyany' => 'mod/customcert:manageverifyany',
            'requiredtime' => 'mod/customcert:managerequiredtime',
            'protection_print' => 'mod/customcert:manageprotection',
            'protection_modify' => 'mod/customcert:manageprotection',
            'protection_copy' => 'mod/customcert:manageprotection',
        ];
    }

    /**
     * Build a protection data to be able to set to the form.
     *
     * @param string $protection Protection sting from database.
     *
     * @return stdClass
     */
    protected function build_protection_data($protection) {
        $data = new stdClass();

        $data->protection_print = 0;
        $data->protection_modify = 0;
        $data->protection_copy = 0;

        $protection = explode(', ', $protection);

        if (in_array(form_service::PROTECTION_PRINT, $protection)) {
            $data->protection_print = 1;
        }
        if (in_array(form_service::PROTECTION_MODIFY, $protection)) {
            $data->protection_modify = 1;
        }
        if (in_array(form_service::PROTECTION_COPY, $protection)) {
            $data->protection_copy = 1;
        }

        return $data;
    }
}
