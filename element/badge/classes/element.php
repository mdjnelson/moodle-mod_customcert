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
 * This file contains the customcert element badge's core interaction API.
 *
 * @package    customcertelement_badge
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_badge;

use context_course;
use html_writer;
use mod_customcert\element as base_element;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\preparable_form_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\element\restorable_element_interface;
use mod_customcert\element_helper;
use MoodleQuickForm;
use moodle_url;
use pdf;
use restore_customcert_activity_task;
use stdClass;
use stored_file;

/**
 * The customcert element badge's core interaction API.
 *
 * Draws the image of a chosen course badge, but only for a recipient who has earned it.
 *
 * @package    customcertelement_badge
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends base_element implements
    persistable_element_interface,
    preparable_form_interface,
    renderable_element_interface,
    restorable_element_interface
{
    #[\Override]
    public static function can_add(): bool {
        return self::course_badges_enabled();
    }

    #[\Override]
    public function build_form(MoodleQuickForm $mform): void {
        global $COURSE;

        $options = [0 => get_string('choosebadge', 'customcertelement_badge')]
            + self::get_course_badge_names((int)$COURSE->id, $this->get_saved_badgeid());
        $mform->addElement('select', 'badgeid', get_string('badge', 'customcertelement_badge'), $options);
        $mform->setType('badgeid', PARAM_INT);
        $mform->addHelpButton('badgeid', 'badge', 'customcertelement_badge');

        element_helper::render_form_element_width($mform);
        element_helper::render_form_element_height($mform);
        if (get_config('customcert', 'showposxy')) {
            element_helper::render_form_element_position($mform);
        }
    }

    #[\Override]
    public function normalise_data(stdClass $formdata): array {
        global $COURSE;

        // Only a badge of the course being edited can be stored, whatever id was submitted. The badge
        // already saved stays valid, so editing the size of an element does not lose an archived badge
        // or one that is unavailable while badges are disabled.
        $badgeid = (int)($formdata->badgeid ?? 0);
        $names = self::get_course_badge_names((int)$COURSE->id, $this->get_saved_badgeid());
        if (!array_key_exists($badgeid, $names)) {
            $badgeid = 0;
        }

        return [
            'badgeid' => $badgeid,
            'width' => isset($formdata->width) ? (int)$formdata->width : 0,
            'height' => isset($formdata->height) ? (int)$formdata->height : 0,
        ];
    }

    #[\Override]
    public function prepare_form(MoodleQuickForm $mform): void {
        $payload = $this->get_payload();
        foreach (['badgeid', 'width', 'height'] as $field) {
            if (isset($payload[$field])) {
                // Use defaults so values persist through Moodle's set_data lifecycle.
                $mform->setDefault($field, (int)$payload[$field]);
            }
        }
    }

    /**
     * Draws the badge image, but only if the recipient has earned the badge.
     *
     * A preview draws the badge regardless, so that it can be positioned.
     *
     * @param pdf $pdf
     * @param bool $preview
     * @param stdClass $user The certificate recipient.
     */
    #[\Override]
    public function render(pdf $pdf, bool $preview, stdClass $user): void {
        $badge = $this->get_badge((int)$user->id);
        if ($badge === null || (!$preview && !self::has_earned($badge))) {
            return;
        }

        $file = self::get_image_file($badge);
        if (!$file) {
            return;
        }

        $payload = $this->get_payload();
        $location = make_request_directory() . '/target';
        $file->copy_content_to($location);
        $pdf->Image($location, $this->get_posx(), $this->get_posy(), (int)($payload['width'] ?? 0), (int)($payload['height'] ?? 0));
    }

    #[\Override]
    public function render_html(): string {
        $badge = $this->get_badge();
        if ($badge === null || !self::get_image_file($badge)) {
            return '';
        }

        $payload = $this->get_payload();
        $width = (int)($payload['width'] ?? 0);
        $height = (int)($payload['height'] ?? 0);
        // A badge is square, so one dimension is enough.
        $style = '';
        if ($width || $height) {
            $style = 'width: ' . ($width ?: $height) . 'mm; height: ' . ($height ?: $width) . 'mm';
        }

        $url = moodle_url::make_pluginfile_url(
            context_course::instance((int)$badge->courseid)->id,
            'badges',
            'badgeimage',
            (int)$badge->id,
            '/',
            'f3',
            false
        );
        $content = html_writer::tag('img', '', ['src' => $url->out(false), 'alt' => '', 'style' => $style]);

        return element_helper::render_html_content($this, $content);
    }

    /**
     * Remaps the stored badge to the restored course badge.
     *
     * A badge with no mapping is only kept when restoring into the course the backup was made from, on the
     * same site. Anywhere else its id could be a different badge, so the element is left with no badge.
     *
     * @param restore_customcert_activity_task $restore
     */
    #[\Override]
    public function after_restore_from_backup(restore_customcert_activity_task $restore): void {
        global $DB;

        $payload = $this->get_payload();
        if (empty($payload['badgeid'])) {
            return;
        }

        $newid = $restore->get_mappingid('badge', (int)$payload['badgeid']);
        if ($newid) {
            $payload['badgeid'] = (int)$newid;
        } else if (!$restore->is_samesite() || (int)$restore->get_old_courseid() !== (int)$restore->get_courseid()) {
            $payload['badgeid'] = 0;
        } else {
            return;
        }
        $DB->set_field('customcert_elements', 'data', json_encode($payload), ['id' => $this->get_id()]);
    }

    /**
     * Whether course badges can be used on this site.
     *
     * @return bool
     */
    protected static function course_badges_enabled(): bool {
        global $CFG;

        return !empty($CFG->enablebadges) && !empty($CFG->badges_allowcoursebadges);
    }

    /**
     * Returns the id of the badge saved with the element, or 0.
     *
     * @return int
     */
    protected function get_saved_badgeid(): int {
        return (int)($this->get_payload()['badgeid'] ?? 0);
    }

    /**
     * Returns the selected badge, if it is an available badge of the certificate's course.
     *
     * The badge, its course and the award to the user are found with one query. An archived badge is
     * included, as Moodle keeps the awards and image of an archived badge.
     *
     * @param int $userid The user whose award of the badge to include, or 0 for none.
     * @return stdClass|null The badge record with the award expiry and whether the user was issued it,
     *                       or null if none is selected or it cannot be used.
     */
    protected function get_badge(int $userid = 0): ?stdClass {
        global $CFG, $DB;

        $badgeid = (int)($this->get_payload()['badgeid'] ?? 0);
        if (!$badgeid || !self::course_badges_enabled()) {
            return null;
        }

        require_once($CFG->libdir . '/badgeslib.php');

        $sql = "SELECT b.id, b.courseid, bi.id AS issuedid, bi.dateexpire
                  FROM {customcert_elements} ce
                  JOIN {customcert_pages} cp ON cp.id = ce.pageid
                  JOIN {customcert} c ON c.templateid = cp.templateid
                  JOIN {badge} b ON b.courseid = c.course
             LEFT JOIN {badge_issued} bi ON bi.badgeid = b.id AND bi.userid = :userid
                 WHERE ce.id = :elementid AND b.id = :badgeid AND b.type = :type";
        $badge = $DB->get_record_sql($sql, [
            'userid' => $userid,
            'elementid' => $this->get_id(),
            'badgeid' => $badgeid,
            'type' => BADGE_TYPE_COURSE,
        ]);

        return $badge ?: null;
    }

    /**
     * Whether the badge, as returned by get_badge(), was issued to the user and has not expired.
     *
     * @param stdClass $badge
     * @return bool
     */
    protected static function has_earned(stdClass $badge): bool {
        return !empty($badge->issuedid) && (empty($badge->dateexpire) || (int)$badge->dateexpire > time());
    }

    /**
     * Returns the stored image of a badge.
     *
     * @param stdClass $badge
     * @return stored_file|false
     */
    protected static function get_image_file(stdClass $badge): stored_file|false {
        return get_file_storage()->get_file(
            context_course::instance((int)$badge->courseid)->id,
            'badges',
            'badgeimage',
            (int)$badge->id,
            '/',
            'f3.png'
        );
    }

    /**
     * Returns the names of the badges that can be selected in a course, indexed by badge id.
     *
     * Archived badges are not offered, and nothing is offered while course badges are disabled.
     *
     * @param int $courseid
     * @param int $keepid A badge of the course to include whatever its status, such as the one already saved.
     * @return string[]
     */
    protected static function get_course_badge_names(int $courseid, int $keepid = 0): array {
        global $CFG, $DB;

        require_once($CFG->libdir . '/badgeslib.php');

        $badges = [];
        if (self::course_badges_enabled()) {
            $badges = $DB->get_records_select(
                'badge',
                'type = :type AND courseid = :courseid AND status <> :archived',
                ['type' => BADGE_TYPE_COURSE, 'courseid' => $courseid, 'archived' => BADGE_STATUS_ARCHIVED],
                'name ASC, id ASC',
                'id, name'
            );
        }
        if ($keepid && !isset($badges[$keepid])) {
            $keep = $DB->get_record('badge', ['id' => $keepid, 'type' => BADGE_TYPE_COURSE, 'courseid' => $courseid], 'id, name');
            if ($keep) {
                $badges[$keep->id] = $keep;
            }
        }
        $context = context_course::instance($courseid);

        return array_map(fn($badge) => format_string($badge->name, true, ['context' => $context]), $badges);
    }
}
