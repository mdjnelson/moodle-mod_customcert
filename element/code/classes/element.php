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
 * This file contains the customcert element code's core interaction API.
 *
 * @package    customcertelement_code
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

namespace customcertelement_code;

use mod_customcert\element as base_element;
use mod_customcert\element\persistable_element_interface;
use mod_customcert\element\renderable_element_interface;
use mod_customcert\service\certificate_issue_service;
use mod_customcert\service\certificate_repository;
use dml_missing_record_exception;
use MoodleQuickForm;
use mod_customcert\element\stylable_payload;
use mod_customcert\element_helper;
use pdf;
use stdClass;

/**
 * The customcert element code's core interaction API.
 *
 * @package    customcertelement_code
 * @copyright  2013 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class element extends base_element implements
    persistable_element_interface,
    renderable_element_interface
{
    #[\Override]
    public function build_form(MoodleQuickForm $mform): void {
        element_helper::render_common_form_elements($mform, $this->showposxy);
    }
    #[\Override]
    public function render(pdf $pdf, bool $preview, stdClass $user): void {
        if ($preview) {
            $code = $this->generate_preview_code($user);
        } else {
            $customcert = (new certificate_repository())->get_by_page_id_or_fail($this->get_pageid());
            $issue = element_helper::get_issue_for_rendering((int)$customcert->id, (int)$user->id);
            $code = $issue->code;
        }

        element_helper::render_content($pdf, $this, $code);
    }

    #[\Override]
    public function render_html(): string {
        $code = $this->generate_preview_code();

        return element_helper::render_html_content($this, $code);
    }

    /**
     * Generates a sample code using the generator of the activity this element belongs to, or the site default when
     * the template has no activity. Nothing is persisted, and the generator is told it is a preview.
     *
     * @param stdClass|null $user The user being previewed, if any.
     * @return string
     */
    private function generate_preview_code(?stdClass $user = null): string {
        try {
            $certificateid = (int)(new certificate_repository())->get_by_page_id_or_fail($this->get_pageid())->id;
        } catch (dml_missing_record_exception) {
            $certificateid = null;
        }

        return (certificate_issue_service::create())->generate_preview_code($certificateid, $user);
    }

    /**
     * Persists only the common style fields; this element has no custom payload.
     *
     * @param stdClass $formdata
     * @return array
     */
    #[\Override]
    public function normalise_data(stdClass $formdata): array {
        return stylable_payload::from_form($formdata)->to_array();
    }
}
