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
use core\clock;
use core\di;
use core_date;
use customcertelement_date\element as date_element;
use DateTimeImmutable;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\preparable_form_interface;
use mod_customcert\element\stylable_payload;
use mod_customcert\element\validatable_element_interface;
use mod_customcert\element_helper;
use mod_customcert\service\certificate_repository;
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

    /** @var string Start date that resolves to no date, used when a saved activity or grade item is gone. */
    private const string START_UNAVAILABLE = 'gradeitem:0';

    /** @var string Custom interval unit - days. */
    public const string UNIT_DAYS = 'days';

    /** @var string Custom interval unit - months. */
    public const string UNIT_MONTHS = 'months';

    /** @var string Custom interval unit - years. */
    public const string UNIT_YEARS = 'years';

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

        $startdates['award'] = get_string('awarddate', 'customcertelement_expiry');
        if ($CFG->enablecompletion && ($COURSE->id == SITEID || $COURSE->enablecompletion)) {
            $startdates['coursecomplete'] = get_string('completiondate', 'customcertelement_expiry');
        }
        $startdates[date_element::DATE_ENROLMENT_START] = get_string('enrolmentstartdate', 'customcertelement_expiry');
        $startdates[date_element::DATE_COURSE_START] = get_string('coursestartdate', 'customcertelement_expiry');
        $startdates[date_element::DATE_COURSE_GRADE] = get_string('coursegradedate', 'customcertelement_expiry');
        $startdates += element_helper::get_grade_items($COURSE, true);

        // Keep a saved start date that is no longer offered, such as a deleted activity, so saving does not
        // silently switch it to the award date.
        $saved = (string)($this->get_payload()['startfrom'] ?? '');
        if (($saved === 'coursecomplete' || self::is_date_source($saved)) && !isset($startdates[$saved])) {
            $startdates[$saved] = get_string('startfromunavailable', 'customcertelement_expiry');
        }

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
                $mform->getElement('startfrom')->setValue($payload['startfrom']);
            }
            if (isset($payload['intervalvalue'])) {
                $mform->getElement('intervalvalue')->setValue($payload['intervalvalue']);
            }
            if (isset($payload['intervalunit'])) {
                $mform->getElement('intervalunit')->setValue($payload['intervalunit']);
            }
        }
    }

    #[\Override]
    public function render(pdf $pdf, bool $preview, stdClass $user): void {
        if (empty($this->get_data())) {
            return;
        }

        $payload = $this->get_payload();
        $dateformat = $payload['dateformat'] ?? '';
        $dateitem = $payload['dateitem'] ?? '';
        $date = $this->expiry((int) $user->id, $preview, true);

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
     * Remaps a stored activity or 'gradeitem:<id>' start date, and a legacy 'gradeitem:<id>' date item, to the
     * restored course module or grade item.
     *
     * A start date with no restore mapping is kept when restoring into the same course on the same site, as the
     * activity or grade item is still there (for example when duplicating or restoring from the recycle bin). In any
     * other restore it is made unavailable, so no expiry date is shown until it is selected again. Other values, such
     * as the relative expiry constants, custom intervals and non-activity start dates, are not course-specific and
     * are left unchanged.
     *
     * @param restore_customcert_activity_task $restore
     */
    #[\Override]
    public function after_restore_from_backup(restore_customcert_activity_task $restore): void {
        global $DB;

        $data = $this->get_payload();
        $changed = false;

        // Expiry element typically uses relative constants; keep legacy mapping logic if present.
        $dateitem = (string)($data['dateitem'] ?? '');
        if (str_starts_with($dateitem, 'gradeitem:')) {
            $newid = $restore->get_mappingid('grade_item', (int)substr($dateitem, 10));
            if ($newid) {
                $data['dateitem'] = 'gradeitem:' . $newid;
                $changed = true;
            }
        }

        // A start date can be an activity (course module id) or a grade item. One that was not restored must not
        // keep pointing at a record of another site or course, so it becomes an unavailable grade item.
        $startfrom = (string)($data['startfrom'] ?? '');
        if (preg_match('/^(gradeitem:\d+|[1-9]\d*)$/', $startfrom)) {
            $isgradeitem = str_starts_with($startfrom, 'gradeitem:');
            $oldid = (int)($isgradeitem ? substr($startfrom, 10) : $startfrom);
            $newid = $restore->get_mappingid($isgradeitem ? 'grade_item' : 'course_module', $oldid);
            if ($newid) {
                $data['startfrom'] = ($isgradeitem ? 'gradeitem:' : '') . $newid;
            } else if (!$restore->is_samesite() || (int)$restore->get_old_courseid() !== (int)$restore->get_courseid()) {
                $data['startfrom'] = self::START_UNAVAILABLE;
            }
            $changed = $changed || $data['startfrom'] !== $startfrom;
        }

        if ($changed) {
            $DB->set_field('customcert_elements', 'data', json_encode($data), ['id' => $this->get_id()]);
        }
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
     * Get expiry date for user.
     *
     * @param int $userid User who has been awarded certificate.
     * @param bool $preview True if it is a preview in which case calculate
     * expiry date from now, false otherwise.
     * @param bool $pdf True when rendering the PDF, so an activity grade date is found as the Date element does,
     * letting a pending gradebook regrade run. Otherwise stored data is only read.
     * @return int Timestamp in Unix format (number of seconds since epoch).
     */
    private function expiry(int $userid, bool $preview = false, bool $pdf = false): int {
        $payload = $this->get_payload();
        $startfrom = $payload['startfrom'] ?? '';
        $starttime = null;

        if ($preview) {
            $starttime = time();
        } else if ($startfrom == 'coursecomplete' || self::is_date_source((string)$startfrom)) {
            $dateitem = $startfrom == 'coursecomplete' ? date_element::DATE_COMPLETION : (string)$startfrom;
            // Only an activity grade is regraded, as the Date element does, so both show the same date on the PDF.
            $readonly = !$pdf || !preg_match('/^[1-9]\d*$/', $dateitem);
            $date = date_element::get_date_for_item($dateitem, element_helper::get_courseid($this->id), $userid, 0, $readonly);
            $starttime = $date ?: null;
        } else {
            // Expiry date calculated from certificate award date.
            $customcert = (new certificate_repository())->get_by_page_id_or_fail($this->get_pageid());
            $issue = element_helper::get_issue_for_rendering((int)$customcert->id, (int)$userid);
            $starttime = $issue ? $issue->timecreated : null;
        }

        if (is_null($starttime)) {
            return 0;
        }

        return self::calculate_expiry_time((int) $starttime, $payload);
    }

    /**
     * Is the start date one of the Date element's sources, other than the award date?
     *
     * These are the course start, enrolment start, course grade and activity or grade item dates. Completion
     * and the award date have their own stored values, and anything else is the award date.
     *
     * @param string $startfrom The stored start date.
     * @return bool
     */
    private static function is_date_source(string $startfrom): bool {
        return (bool)preg_match('/^(0|-[36]|[1-9]\d*|gradeitem:\d+)$/', $startfrom);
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
     * @return string HTML fragment, for example, '<span
     * class="customcertelement-expiry ok">Monday, 6 July 2026, 2:40 PM</span>'
     */
    public static function get_expiry_html(int $customcertid, int $userid, ?int $issueid = null): string {
        return self::get_expiry_details($customcertid, $userid, $issueid)['html'] ?? '';
    }

    /**
     * Return the expiry date HTML and status of an issue, calculated once from the same date and time.
     *
     * @param int $customcertid The certificate.
     * @param int $userid The user who has been awarded this certificate.
     * @param int|null $issueid The user's issue to calculate the expiry of, or null for the preferred issue.
     * @return array|null Null if the certificate has no expiry element, otherwise the HTML fragment of
     * {@see self::get_expiry_html()} and the status of {@see self::get_expiry_status()}, or '' and 'unavailable' when
     * the expiry date is not available.
     */
    public static function get_expiry_details(int $customcertid, int $userid, ?int $issueid = null): ?array {
        global $OUTPUT;
        $element = self::find_reporting_element($customcertid);
        if (!$element) {
            return null;
        }
        $expiry = self::get_expiry_date_for_element($element, $customcertid, $userid, $issueid);

        // This can happen if the 'startfrom' date is course completion and the
        // student hasn't completed the course but has been awarded a
        // certificate.
        if (empty($expiry)) {
            return ['html' => '', 'status' => 'unavailable'];
        }

        $data = new stdClass();
        $data->date = self::format_reporting_date($expiry, (string)($element->get_payload()['dateformat'] ?? ''));
        $data->expiry = self::get_expiry_status($expiry);

        return [
            'html' => $OUTPUT->render_from_template('customcertelement_expiry/date', $data),
            'status' => $data->expiry,
        ];
    }

    /**
     * Return the status of an expiry date relative to the current time.
     *
     * @param int $expiry Expiry timestamp.
     * @return string One of 'expired', 'expire-soon' (expires within 14 days) or 'ok'.
     */
    public static function get_expiry_status(int $expiry): string {
        $expired = ($expiry - di::get(clock::class)->time()) / DAYSECS;

        if ($expired < 0) {
            return 'expired';
        }

        return $expired < 14 ? 'expire-soon' : 'ok';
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
     * @return int Timestamp in Unix format, or 0 if unavailable.
     */
    private static function get_expiry_date_for_element(self $element, int $customcertid, int $userid, ?int $issueid): int {
        if ($issueid === null) {
            return $element->expiry($userid);
        }

        $issue = (new issue_repository())->find_by_id_for_user_certificate($issueid, $customcertid, $userid);
        if (!$issue) {
            return 0;
        }

        return element_helper::with_rendering_issue($customcertid, $userid, $issue, fn(): int => $element->expiry($userid));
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
