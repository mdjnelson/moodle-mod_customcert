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
 * This file contains the customcert element expiry's core interaction API.
 *
 * @package    customcertelement_expiry
 * @copyright  2024 Leon Stringer <leon.stringer@ntlworld.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_expiry;

use mod_customcert\element as base_element;
use core_date;
use DateTimeImmutable;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\preparable_form_interface;
use mod_customcert\element\stylable_payload;
use mod_customcert\element\validatable_element_interface;
use mod_customcert\element_helper;
use mod_customcert\service\certificate_repository;
use mod_customcert\service\date_source_resolver;
use mod_customcert\service\element_factory;
use mod_customcert\service\element_repository;
use mod_customcert\service\issue_repository;
use MoodleQuickForm;
use pdf;
use restore_customcert_activity_task;
use stdClass;
use mod_customcert\element\restorable_element_interface;

/**
 * The customcert element expiry's core interaction API.
 *
 * @package    customcertelement_expiry
 * @copyright  2024 Leon Stringer <leon.stringer@ntlworld.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends base_element implements
    persistable_element_interface,
    preparable_form_interface,
    renderable_element_interface,
    restorable_element_interface,
    validatable_element_interface
{
    /**
     * Date - Relative expiry date of 1 year
     */
    private const string EXPIRY_ONE = '-8';

    /**
     * Date - Relative expiry date of 2 year
     */
    private const string EXPIRY_TWO = '-9';

    /**
     * Date - Relative expiry date of 3 year
     */
    private const string EXPIRY_THREE = '-10';

    /**
     * Date - Relative expiry date of 4 year
     */
    private const string EXPIRY_FOUR = '-11';

    /**
     * Date - Relative expiry date of 5 year
     */
    private const string EXPIRY_FIVE = '-12';

    /**
     * Date - Custom interval, configured using a value and a unit.
     */
    public const string EXPIRY_CUSTOM = '-13';

    /** @var string Custom interval unit - days. */
    public const string UNIT_DAYS = 'days';

    /** @var string Custom interval unit - months. */
    public const string UNIT_MONTHS = 'months';

    /** @var string Custom interval unit - years. */
    public const string UNIT_YEARS = 'years';

    /** @var string Start date - the date the certificate was awarded. The default. */
    public const string START_AWARD = 'award';

    /** @var string Start date - the course completion date. */
    public const string START_COURSE_COMPLETE = 'coursecomplete';

    /** @var string A start date that matches no activity or grade item, used where the one selected was not restored. */
    public const string START_UNAVAILABLE = 'gradeitem:0';

    /**
     * @var string[] The start dates that pages anyone can view may show an expiry from. Other dates, such as
     * grades and enrolments, may belong to the recipient and not be visible to the person viewing the page.
     */
    private const array PUBLIC_START_SOURCES = [
        date_source_resolver::ISSUE,
        date_source_resolver::COMPLETION,
        date_source_resolver::COURSE_START,
        date_source_resolver::COURSE_END,
    ];

    /** @var array Maximum custom interval value allowed for each unit. */
    private const array MAX_INTERVAL = [
        self::UNIT_DAYS => 36500,
        self::UNIT_MONTHS => 1200,
        self::UNIT_YEARS => 100,
    ];

    #[\Override]
    public function build_form(MoodleQuickForm $mform): void {
        global $CFG, $COURSE;

        $dateoptions[self::EXPIRY_ONE] = get_string('expirydateone', 'customcertelement_expiry');
        $dateoptions[self::EXPIRY_TWO] = get_string('expirydatetwo', 'customcertelement_expiry');
        $dateoptions[self::EXPIRY_THREE] = get_string('expirydatethree', 'customcertelement_expiry');
        $dateoptions[self::EXPIRY_FOUR] = get_string('expirydatefour', 'customcertelement_expiry');
        $dateoptions[self::EXPIRY_FIVE] = get_string('expirydatefive', 'customcertelement_expiry');
        $dateoptions[self::EXPIRY_CUSTOM] = get_string('expirydatecustom', 'customcertelement_expiry');

        $startdates = [self::START_AWARD => get_string('awarddate', 'customcertelement_expiry')];
        if ($CFG->enablecompletion && ($COURSE->id == SITEID || $COURSE->enablecompletion)) {
            $startdates[self::START_COURSE_COMPLETE] = get_string('completiondate', 'customcertelement_expiry');
        }
        $startdates[date_source_resolver::ENROLMENT_START] = get_string('enrolmentstartdate', 'customcertelement_expiry');
        $startdates[date_source_resolver::ENROLMENT_END] = get_string('enrolmentenddate', 'customcertelement_expiry');
        $startdates[date_source_resolver::COURSE_START] = get_string('coursestartdate', 'customcertelement_expiry');
        $startdates[date_source_resolver::COURSE_END] = get_string('courseenddate', 'customcertelement_expiry');
        $startdates[date_source_resolver::COURSE_GRADE] = get_string('coursegradedate', 'customcertelement_expiry');
        $startdates = $startdates + element_helper::get_grade_items($COURSE);

        $mform->addElement('select', 'dateitem', get_string('dateitem', 'customcertelement_expiry'), $dateoptions);
        $mform->addHelpButton('dateitem', 'dateitem', 'customcertelement_expiry');

        $mform->addElement('text', 'intervalvalue', get_string('intervalvalue', 'customcertelement_expiry'), ['size' => 5]);
        // PARAM_INT would truncate input such as "1.5" to 1 before validate() sees it.
        $mform->setType('intervalvalue', PARAM_RAW);
        $mform->setDefault('intervalvalue', 1);
        $mform->hideIf('intervalvalue', 'dateitem', 'neq', self::EXPIRY_CUSTOM);

        $unitoptions = [
            self::UNIT_DAYS => get_string('unitdays', 'customcertelement_expiry'),
            self::UNIT_MONTHS => get_string('unitmonths', 'customcertelement_expiry'),
            self::UNIT_YEARS => get_string('unityears', 'customcertelement_expiry'),
        ];
        $mform->addElement('select', 'intervalunit', get_string('intervalunit', 'customcertelement_expiry'), $unitoptions);
        $mform->setDefault('intervalunit', self::UNIT_MONTHS);
        $mform->hideIf('intervalunit', 'dateitem', 'neq', self::EXPIRY_CUSTOM);

        $mform->addElement(
            'select',
            'dateformat',
            get_string('dateformat', 'customcertelement_expiry'),
            self::get_date_formats()
        );
        $mform->addHelpButton('dateformat', 'dateformat', 'customcertelement_expiry');

        $mform->addElement('select', 'startfrom', get_string('startfrom', 'customcertelement_expiry'), $startdates);
        $mform->addHelpButton('startfrom', 'startfrom', 'customcertelement_expiry');

        element_helper::render_common_form_elements($mform, $this->showposxy);
    }

    #[\Override]
    public function normalise_data(stdClass $formdata): array {
        $data = [
            'dateitem' => (string)($formdata->dateitem ?? ''),
            'dateformat' => (string)($formdata->dateformat ?? ''),
            'startfrom' => (string)($formdata->startfrom ?? ''),
        ];

        // Only custom intervals store their configuration, so legacy payloads are unchanged.
        if ($data['dateitem'] === self::EXPIRY_CUSTOM) {
            $data['intervalvalue'] = (int)($formdata->intervalvalue ?? 0);
            $data['intervalunit'] = (string)($formdata->intervalunit ?? '');
        }

        return array_merge($data, stylable_payload::from_form($formdata)->to_array());
    }

    /**
     * Validates the custom interval settings; other expiry options need no validation.
     *
     * @param array $data Submitted form data
     * @return array<string,string> Errors keyed by form field name
     */
    #[\Override]
    public function validate(array $data): array {
        if (($data['dateitem'] ?? '') !== self::EXPIRY_CUSTOM) {
            return [];
        }

        return self::validate_interval($data['intervalvalue'] ?? null, $data['intervalunit'] ?? null);
    }

    /**
     * Validate a custom interval. This is the single source of the interval rules, used by the
     * form, template imports and expiry calculations.
     *
     * @param mixed $value The interval length, a whole number from 1 up to the maximum for the unit
     * @param mixed $unit One of the UNIT_* constants
     * @return array<string,string> Localised errors keyed by form field name, empty if valid
     */
    public static function validate_interval(mixed $value, mixed $unit): array {
        if (!is_string($unit) || !isset(self::MAX_INTERVAL[$unit])) {
            return ['intervalunit' => get_string('errorinvalidunit', 'customcertelement_expiry')];
        }

        $max = self::MAX_INTERVAL[$unit];
        // FILTER_VALIDATE_INT rejects fractions such as "1.5", unlike an (int) cast.
        $int = is_bool($value) ? false : filter_var($value, FILTER_VALIDATE_INT);
        if ($int === false || $int < 1 || $int > $max) {
            return ['intervalvalue' => get_string('errorinvalidinterval', 'customcertelement_expiry', $max)];
        }

        return [];
    }

    #[\Override]
    public function prepare_form(MoodleQuickForm $mform): void {
        if (!empty($this->get_data())) {
            $payload = $this->get_payload();
            if (isset($payload['dateitem'])) {
                $mform->getElement('dateitem')->setValue($payload['dateitem']);
            }
            if (isset($payload['dateformat'])) {
                $mform->getElement('dateformat')->setValue($payload['dateformat']);
            }
            if (isset($payload['startfrom'])) {
                $startfrom = $mform->getElement('startfrom');
                $saved = self::get_start_option($payload['startfrom']);
                // Keep a deleted activity or grade item selected, so saving does not change the start date to
                // the first option.
                if (date_source_resolver::is_course_specific($saved) && !$this->has_option($startfrom, $saved)) {
                    $startfrom->addOption(get_string('startfromunavailable', 'customcertelement_expiry'), $saved);
                }
                $startfrom->setValue($saved);
            }
            if (isset($payload['intervalvalue'])) {
                $mform->getElement('intervalvalue')->setValue($payload['intervalvalue']);
            }
            if (isset($payload['intervalunit'])) {
                $mform->getElement('intervalunit')->setValue($payload['intervalunit']);
            }
        }
    }

    /**
     * Whether a select element has an option.
     *
     * @param \HTML_QuickForm_select $select The select element.
     * @param string $value The option value.
     * @return bool
     */
    private function has_option(\HTML_QuickForm_select $select, string $value): bool {
        foreach ($select->_options as $option) {
            if ((string)$option['attr']['value'] === $value) {
                return true;
            }
        }

        return false;
    }

    #[\Override]
    public function render(pdf $pdf, bool $preview, stdClass $user): void {
        if (empty($this->get_data())) {
            return;
        }

        $payload = $this->get_payload();
        $dateformat = $payload['dateformat'] ?? '';
        $dateitem = $payload['dateitem'] ?? '';
        if (!$preview && ($source = self::get_start_source($payload)) !== null) {
            // As the Date element does, so that the two show the same date whichever is rendered first.
            date_source_resolver::refresh_grades($source, element_helper::get_courseid($this->id));
        }
        $date = $this->expiry((int) $user->id, $preview);

        if (!empty($date)) {
            $content = '';
            if ($dateformat == 'validfor') {
                if ($dateitem == self::EXPIRY_CUSTOM) {
                    $content = $this->get_validfor_string($payload);
                } else if ($dateitem == self::EXPIRY_ONE) {
                    $content = get_string('validfor1year', 'customcertelement_expiry');
                } else if ($dateitem == self::EXPIRY_TWO) {
                    $content = get_string('validfor2years', 'customcertelement_expiry');
                } else if ($dateitem == self::EXPIRY_THREE) {
                    $content = get_string('validfor3years', 'customcertelement_expiry');
                } else if ($dateitem == self::EXPIRY_FOUR) {
                    $content = get_string('validfor4years', 'customcertelement_expiry');
                } else if ($dateitem == self::EXPIRY_FIVE) {
                    $content = get_string('validfor5years', 'customcertelement_expiry');
                }
            } else {
                $content = element_helper::get_date_format_string($date, (string)$dateformat);
            }

            if (!empty($content)) {
                element_helper::render_content($pdf, $this, $content);
            }
        }
    }

    #[\Override]
    public function render_html(): string {
        if (empty($this->get_data())) {
            return '';
        }

        $payload = $this->get_payload();
        $dateformat = $payload['dateformat'] ?? '';
        $dateitem = $payload['dateitem'] ?? '';

        $content = '';
        if ($dateformat == 'validfor') {
            if ($dateitem == self::EXPIRY_CUSTOM) {
                $content = $this->get_validfor_string($payload);
            } else if ($dateitem == self::EXPIRY_ONE) {
                $content = get_string('validfor1year', 'customcertelement_expiry');
            } else if ($dateitem == self::EXPIRY_TWO) {
                $content = get_string('validfor2years', 'customcertelement_expiry');
            } else if ($dateitem == self::EXPIRY_THREE) {
                $content = get_string('validfor3years', 'customcertelement_expiry');
            } else if ($dateitem == self::EXPIRY_FOUR) {
                $content = get_string('validfor4years', 'customcertelement_expiry');
            } else if ($dateitem == self::EXPIRY_FIVE) {
                $content = get_string('validfor5years', 'customcertelement_expiry');
            }
        } else {
            $date = self::calculate_expiry_time(time(), $payload);
            $content = $date ? element_helper::get_date_format_string($date, (string)$dateformat) : '';
        }

        if (empty($content)) {
            return '';
        }

        return element_helper::render_html_content($this, $content);
    }

    /**
     * Remaps the stored start date, and any legacy 'gradeitem:<id>' date item, to the restored course module or grade item.
     *
     * A start date that is an activity or grade item that was not restored is kept only if the restore is into the
     * course it came from, as it then still refers to the original. Otherwise its id could match an unrelated
     * item, so the start date is made unavailable and the expiry is blank until a start date is selected.
     *
     * Other values, such as 'award', the relative expiry constants and custom intervals, are not
     * course-specific and are left unchanged.
     *
     * @param restore_customcert_activity_task $restore
     */
    #[\Override]
    public function after_restore_from_backup(restore_customcert_activity_task $restore): void {
        global $DB;

        $data = $this->get_payload();
        $changed = false;
        foreach (['startfrom', 'dateitem'] as $key) {
            $source = (string)($data[$key] ?? '');
            if ($source === '' || !date_source_resolver::is_course_specific($source)) {
                continue;
            }
            $newsource = date_source_resolver::map_restored_source($source, $restore);
            if ($newsource === null) {
                $newsource = ($key === 'startfrom' && !self::is_restore_into_original_course($restore))
                    ? self::START_UNAVAILABLE
                    : $source;
            }
            if ($newsource !== $source) {
                $data[$key] = $newsource;
                $changed = true;
            }
        }

        if ($changed) {
            $DB->set_field('customcert_elements', 'data', json_encode($data), ['id' => $this->get_id()]);
        }
    }

    /**
     * Whether a restore is into the course, on the site, that the backup was taken from.
     *
     * @param restore_customcert_activity_task $restore
     * @return bool
     */
    private static function is_restore_into_original_course(restore_customcert_activity_task $restore): bool {
        return \backup_general_helper::backup_is_samesite($restore->get_info())
            && (int)$restore->get_old_courseid() === (int)$restore->get_courseid();
    }

    /**
     * Returns the "Valid for ..." text for a custom interval.
     *
     * @param array $payload The element payload
     * @return string The text, or an empty string if the interval is invalid
     */
    private function get_validfor_string(array $payload): string {
        $interval = self::get_custom_interval($payload);
        if ($interval === null) {
            return '';
        }

        // Strings are 'validforcustomday', 'validforcustomdays', etc.
        $unit = $interval['value'] === 1 ? rtrim($interval['unit'], 's') : $interval['unit'];

        return get_string('validforcustom' . $unit, 'customcertelement_expiry', $interval['value']);
    }

    /**
     * Returns the validated custom interval from the payload.
     *
     * @param array $payload The element payload
     * @return array|null Array with 'value' (int) and 'unit' (string), or null if missing or invalid
     */
    private static function get_custom_interval(array $payload): ?array {
        $value = $payload['intervalvalue'] ?? null;
        $unit = $payload['intervalunit'] ?? null;
        if (self::validate_interval($value, $unit) !== []) {
            return null;
        }

        return ['value' => (int)$value, 'unit' => $unit];
    }

    /**
     * Calculate an expiry timestamp from a start time and an element payload.
     *
     * Used for PDF rendering, previews and reporting. Calculations use the site's server timezone,
     * as strtotime() does, so the result never depends on the user viewing the certificate.
     *
     * The 1-5 year options keep their historical strtotime() behaviour, so 29 February + 1 year is
     * 1 March. Custom month/year intervals are instead clamped to the last day of the target month
     * (for example, 31 January + 1 month = 28 or 29 February, 29 February + 1 year = 28 February).
     * Custom intervals keep the wall-clock time of day in the server timezone, with PHP's normalisation
     * where that time is not unique: a local time skipped by a spring clock change moves forward by the
     * length of the gap (01:30 becomes 02:30), and a local time repeated by an autumn clock change
     * resolves to one of the two occurrences, depending on the UTC offset of the start time. The result
     * is always the same for a given start timestamp and server timezone.
     *
     * The returned timestamp is deterministic, but the calendar date displayed for it is not: like the
     * other date elements, the PDF, verification page and reports format it with userdate(), so it
     * follows the timezone of the viewing user.
     *
     * @param int $starttime Unix timestamp to calculate from
     * @param array $payload The element payload
     * @return int Unix timestamp, or 0 if the configuration is missing or invalid
     */
    public static function calculate_expiry_time(int $starttime, array $payload): int {
        $dateitem = (string)($payload['dateitem'] ?? '');

        if ($dateitem !== self::EXPIRY_CUSTOM) {
            $relative = [
                self::EXPIRY_ONE => '+1 year',
                self::EXPIRY_TWO => '+2 years',
                self::EXPIRY_THREE => '+3 years',
                self::EXPIRY_FOUR => '+4 years',
                self::EXPIRY_FIVE => '+5 years',
            ];
            if (!isset($relative[$dateitem])) {
                return 0;
            }
            return (int)strtotime($relative[$dateitem], $starttime);
        }

        $interval = self::get_custom_interval($payload);
        if ($interval === null) {
            return 0;
        }

        $start = (new DateTimeImmutable('@' . $starttime))->setTimezone(core_date::get_server_timezone_object());

        if ($interval['unit'] === self::UNIT_DAYS) {
            return $start->modify('+' . $interval['value'] . ' days')->getTimestamp();
        }

        $months = $interval['unit'] === self::UNIT_YEARS ? $interval['value'] * 12 : $interval['value'];
        $total = ((int)$start->format('Y') * 12) + ((int)$start->format('n') - 1) + $months;
        $year = intdiv($total, 12);
        $month = ($total % 12) + 1;
        $lastday = (int)$start->setDate($year, $month, 1)->format('t');
        $day = min((int)$start->format('j'), $lastday);

        return $start->setDate($year, $month, $day)->getTimestamp();
    }

    /**
     * Helper function to return all the date formats.
     *
     * @return array the list of date formats
     */
    public static function get_date_formats(): array {
        $dateformats = element_helper::get_date_formats();
        $dateformats['validfor'] = get_string('validfor', 'customcertelement_expiry');

        return $dateformats;
    }

    /**
     * Get the start date option for a stored start date.
     *
     * The Date element identifiers for the award and completion dates are accepted as stored start dates, and are
     * the same sources as the 'award' and 'coursecomplete' options.
     *
     * @param mixed $startfrom The stored start date.
     * @return string The option value for the start date.
     */
    public static function get_start_option(mixed $startfrom): string {
        return match ((string)$startfrom) {
            date_source_resolver::ISSUE => self::START_AWARD,
            date_source_resolver::COMPLETION => self::START_COURSE_COMPLETE,
            default => (string)$startfrom,
        };
    }

    /**
     * Get the date source the expiry is calculated from.
     *
     * A missing start date is the award date, as for elements saved before the setting existed. The current
     * date is never a valid start, as the expiry would move every time it is viewed.
     *
     * @param array $payload The element payload
     * @return string|null A date_source_resolver source, or null if the start date is not supported.
     */
    private static function get_start_source(array $payload): ?string {
        $startfrom = (string)($payload['startfrom'] ?? '');

        return match ($startfrom) {
            '', self::START_AWARD => date_source_resolver::ISSUE,
            self::START_COURSE_COMPLETE => date_source_resolver::COMPLETION,
            date_source_resolver::CURRENT_DATE => null,
            default => $startfrom,
        };
    }

    /**
     * Get expiry date for user.
     *
     * The expiry is 0 if the start date is not available for the user, for example if the course is not completed
     * or the activity is not graded. It is never calculated from a different date.
     *
     * @param int $userid User who has been awarded certificate.
     * @param bool $preview True if it is a preview in which case calculate
     * expiry date from now, false otherwise.
     * @param bool $public True for pages anyone can view, which have no expiry if it starts from a date that is not
     * in PUBLIC_START_SOURCES.
     * @return int Timestamp in Unix format (number of seconds since epoch).
     */
    private function expiry(int $userid, bool $preview = false, bool $public = false): int {
        $payload = $this->get_payload();

        if ($preview) {
            return self::calculate_expiry_time(time(), $payload);
        }

        $source = self::get_start_source($payload);
        if ($source === null || ($public && !in_array($source, self::PUBLIC_START_SOURCES, true))) {
            return 0;
        }

        $issue = null;
        if ($source === date_source_resolver::ISSUE) {
            $customcert = (new certificate_repository())->get_by_page_id_or_fail($this->get_pageid());
            $issue = element_helper::get_issue_for_rendering((int)$customcert->id, $userid);
            $courseid = (int)$customcert->course;
        } else {
            $courseid = element_helper::get_courseid($this->id);
        }

        $starttime = date_source_resolver::resolve($source, $courseid, $userid, $issue);
        if ($starttime === null) {
            return 0;
        }

        return self::calculate_expiry_time($starttime, $payload);
    }

    /**
     * Does this certificate have one or more expiry elements?
     *
     * @param int $customcertid ID of the certificate.
     * @return bool True if this certificate has an expiry element (and thus
     * can show an expiry date for reports), false otherwise.
     */
    public static function has_expiry($customcertid): bool {
        $repository = new element_repository(element_factory::build_with_defaults());
        return $repository->exists_of_type_for_certificate((int)$customcertid, 'expiry');
    }

    /**
     * Return the expiry date for this certificate wrapped in a <span>, formatted using the date format of
     * the element used to calculate the expiry.
     *
     * @param int $customcertid The certificate.
     * @param int $userid The user who has been awarded this certificate.
     * @param int|null $issueid The user's issue to calculate the expiry of, or null for the preferred issue.
     * @param bool $public True for pages anyone can view. These show an expiry only if it starts from the award date,
     * course completion or the course dates, as other dates such as grades and enrolments may be private to the
     * recipient.
     * @return string HTML fragment, for example, '<span
     * class="customcertelement-expiry ok">Monday, 6 July 2026, 2:40 PM</span>'
     */
    public static function get_expiry_html(
        int $customcertid,
        int $userid,
        ?int $issueid = null,
        bool $public = false
    ): string {
        $element = self::find_reporting_element($customcertid);
        $expiry = $element
            ? self::get_expiry_date_for_element($element, $customcertid, $userid, $issueid, $public)
            : 0;

        // This can happen if the 'startfrom' date is not available, for example, course completion and the
        // student hasn't completed the course but has been awarded a
        // certificate.
        if (empty($expiry)) {
            return '';
        }

        return self::render_expiry_date($element, $expiry);
    }

    /**
     * Render an expiry date wrapped in a <span>, formatted using the date format of the element.
     *
     * @param self $element The reporting element.
     * @param int $expiry The expiry date as a Unix timestamp.
     * @return string HTML fragment.
     */
    private static function render_expiry_date(self $element, int $expiry): string {
        global $OUTPUT;

        $data = new stdClass();
        $data->date = self::format_reporting_date($expiry, (string)($element->get_payload()['dateformat'] ?? ''));
        $expired = ($expiry - time()) / DAYSECS;

        if ($expired < 0) {
            $data->expiry = "expired";
        } else if ($expired < 14) {
            $data->expiry = "expire-soon";
        } else {
            $data->expiry = "ok";
        }

        return $OUTPUT->render_from_template('customcertelement_expiry/date', $data);
    }

    /**
     * Render the status of a certificate's expiry, without its expiry date, wrapped in a <span>.
     *
     * For pages that must not show the date, as it would reveal when a private date such as a grade or enrolment
     * was. It is unavailable if there is no expiry date, which is not styled as valid or expired.
     *
     * @param int $expiry The expiry date as a Unix timestamp, or 0 if it is not available.
     * @return string HTML fragment, for example, '<span class="customcertelement-expiry ok">Valid</span>'
     */
    private static function render_expiry_status(int $expiry): string {
        global $OUTPUT;

        $data = new stdClass();
        if (empty($expiry)) {
            $data->date = get_string('expirystatusunavailable', 'customcertelement_expiry');
            $data->expiry = 'unavailable';
        } else {
            $expired = $expiry < time();
            $data->date = get_string($expired ? 'expirystatusexpired' : 'expirystatusvalid', 'customcertelement_expiry');
            $data->expiry = $expired ? 'expired' : 'ok';
        }

        return $OUTPUT->render_from_template('customcertelement_expiry/date', $data);
    }

    /**
     * Return what to show of an issue's expiry where anyone can verify a certificate.
     *
     * Nothing is shown if the certificate has no Expiry element. Otherwise viewers who may see the recipient's grades
     * and enrolments see the expiry date. Everyone else sees the date only if it starts from the award date, course
     * completion or a course date, and otherwise only whether the certificate has expired.
     *
     * The start date is read as it is now, as it is not stored when the certificate is issued, so it is no longer
     * available if, for example, the user has been unenrolled. The status is then unavailable, for every viewer
     * and start date, rather than blank, which would look as if the certificate never expires. It is never
     * calculated from the award date instead.
     *
     * @param int $customcertid The certificate.
     * @param int $userid The user who has been awarded this certificate.
     * @param int $issueid The user's issue.
     * @param bool $canviewprivate Whether the viewer may see an expiry date that starts from a private date.
     * @return string[] The 'expiry' date HTML and the 'expirystatus' HTML, either of which is empty if not shown.
     */
    public static function get_verification_expiry(
        int $customcertid,
        int $userid,
        int $issueid,
        bool $canviewprivate
    ): array {
        $element = self::find_reporting_element($customcertid);
        if (!$element) {
            return ['expiry' => '', 'expirystatus' => ''];
        }

        $expiry = self::get_expiry_date_for_element($element, $customcertid, $userid, $issueid, !$canviewprivate);
        if ($expiry) {
            return ['expiry' => self::render_expiry_date($element, $expiry), 'expirystatus' => ''];
        }

        // Either there is no date, or it is private to the recipient and only whether it has passed is shown.
        if (!$canviewprivate) {
            $expiry = self::get_expiry_date_for_element($element, $customcertid, $userid, $issueid);
        }

        return ['expiry' => '', 'expirystatus' => self::render_expiry_status($expiry)];
    }

    /**
     * Return the expiry date for this certificate.  If there are multiple
     * expiry elements for the given certificate then the date is calculated
     * using the settings for the first element by page sequence, element sequence and ID.
     * (Multiple elements are supported as date elements using dateitem = -8 to
     * -12 are migrated to this element with no restriction on the number of
     * elements).
     *
     * @param int $customcertid The certificate.
     * @param int $userid The user who has been awarded this certificate.
     * @param int|null $issueid The user's issue to calculate the expiry of, or null for the preferred issue.
     * @return int Timestamp in Unix format (number of seconds since epoch), or 0 if the certificate has no
     * expiry element or the issue is not the user's issue of this certificate.
     */
    public static function get_expiry_date(int $customcertid, int $userid, ?int $issueid = null): int {
        $element = self::find_reporting_element($customcertid);

        return $element ? self::get_expiry_date_for_element($element, $customcertid, $userid, $issueid) : 0;
    }

    /**
     * Find the expiry element used for reporting: the first by page and element sequence, then ID.
     *
     * @param int $customcertid The certificate.
     * @return self|null Null if the certificate has no expiry element.
     */
    private static function find_reporting_element(int $customcertid): ?self {
        $repository = new element_repository(element_factory::build_with_defaults());
        $record = $repository->find_first_of_type_for_certificate($customcertid, 'expiry');

        return $record ? new self($record) : null;
    }

    /**
     * Calculate the expiry date of an issue using the given element.
     *
     * @param self $element The reporting element.
     * @param int $customcertid The certificate.
     * @param int $userid The user who has been awarded this certificate.
     * @param int|null $issueid The user's issue, or null for the preferred issue.
     * @param bool $public True for pages anyone can view, see get_expiry_html().
     * @return int Timestamp in Unix format, or 0 if unavailable.
     */
    private static function get_expiry_date_for_element(
        self $element,
        int $customcertid,
        int $userid,
        ?int $issueid,
        bool $public = false
    ): int {
        if ($issueid === null) {
            return $element->expiry($userid, false, $public);
        }

        $issue = (new issue_repository())->find_by_id_for_user_certificate($issueid, $customcertid, $userid);
        if (!$issue) {
            return 0;
        }

        return element_helper::with_rendering_issue(
            $customcertid,
            $userid,
            $issue,
            fn(): int => $element->expiry($userid, false, $public)
        );
    }

    /**
     * Format an expiry date for reporting using the element's date format.
     *
     * Only the formats the element offers, and legacy numeric formats 1-5, are used. The 'validfor' format, and
     * missing or unsupported formats, use Moodle's default date format.
     *
     * @param int $expiry Expiry timestamp.
     * @param string $dateformat The element's stored date format.
     * @return string
     */
    private static function format_reporting_date(int $expiry, string $dateformat): string {
        // Numeric formats 1-5 are all handled by get_date_format_string(), but get_date_formats() omits 3 and 4.
        $supported = in_array($dateformat, ['1', '2', '3', '4', '5'], true)
            || in_array($dateformat, element_helper::STRING_DATE_FORMATS, true);

        return $supported ? element_helper::get_date_format_string($expiry, $dateformat) : userdate($expiry);
    }
}
