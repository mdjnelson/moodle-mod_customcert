<?php
// This file is part of Moodle - http://moodle.org/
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
 * Class represents a customcert template.
 *
 * @package    mod_customcert
 * @copyright  2016 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_customcert;

/**
 * Class represents a customcert template.
 *
 * @package    mod_customcert
 * @copyright  2016 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class template {
    /**
     * @var int $id The id of the template.
     */
    protected $id;

    /**
     * @var string $name The name of this template
     */
    protected $name;

    /**
     * @var int $contextid The context id of this template
     */
    protected $contextid;

    /**
     * The constructor.
     *
     * @param \stdClass $template
     */
    public function __construct($template) {
        $this->id = $template->id;
        $this->name = $template->name;
        $this->contextid = $template->contextid;
    }

    /**
     * Handles saving data.
     *
     * @param \stdClass $data the template data
     */
    public function save($data) {
        global $DB;

        $savedata = new \stdClass();
        $savedata->id = $this->id;
        $savedata->name = $data->name;
        $savedata->timemodified = time();

        $DB->update_record('customcert_templates', $savedata);

        // Only trigger event if the name has changed.
        if ($this->get_name() != $data->name) {
            \mod_customcert\event\template_updated::create_from_template($this)->trigger();
        }
    }

    /**
     * Handles adding another page to the template.
     *
     * @param bool $triggertemplateupdatedevent
     * @return int the id of the page
     */
    public function add_page(bool $triggertemplateupdatedevent = true) {
        global $DB;

        // Set the page number to 1 to begin with.
        $sequence = 1;
        // Get the max page number.
        $sql = "SELECT MAX(sequence) as maxpage
                  FROM {customcert_pages} cp
                 WHERE cp.templateid = :templateid";
        if ($maxpage = $DB->get_record_sql($sql, ['templateid' => $this->id])) {
            $sequence = $maxpage->maxpage + 1;
        }

        // New page creation.
        $page = new \stdClass();
        $page->templateid = $this->id;
        $page->width = '210';
        $page->height = '297';
        $page->sequence = $sequence;
        $page->timecreated = time();
        $page->timemodified = $page->timecreated;

        // Insert the page.
        $pageid = $DB->insert_record('customcert_pages', $page);

        $page->id = $pageid;

        \mod_customcert\event\page_created::create_from_page($page, $this)->trigger();

        if ($triggertemplateupdatedevent) {
            \mod_customcert\event\template_updated::create_from_template($this)->trigger();
        }

        return $page->id;
    }

    /**
     * Handles saving page data.
     *
     * @param \stdClass $data the template data
     */
    public function save_page($data) {
        global $DB;

        // Set the time to a variable.
        $time = time();

        // Get the existing pages and save the page data.
        if ($pages = $DB->get_records('customcert_pages', ['templateid' => $data->tid])) {
            // Loop through existing pages.
            foreach ($pages as $page) {
                // Only update if there is a difference.
                if ($this->has_page_been_updated($page, $data)) {
                    $width = 'pagewidth_' . $page->id;
                    $height = 'pageheight_' . $page->id;
                    $leftmargin = 'pageleftmargin_' . $page->id;
                    $rightmargin = 'pagerightmargin_' . $page->id;

                    $p = new \stdClass();
                    $p->id = $page->id;
                    $p->width = $data->$width;
                    $p->height = $data->$height;
                    $p->leftmargin = $data->$leftmargin;
                    $p->rightmargin = $data->$rightmargin;
                    $p->timemodified = $time;

                    // Update the page.
                    $DB->update_record('customcert_pages', $p);

                    // Calling code is expected to trigger template_updated
                    // after this method.
                    \mod_customcert\event\page_updated::create_from_page($p, $this)->trigger();
                }
            }
        }
    }

    /**
     * Handles deleting the template.
     *
     * @return bool return true if the deletion was successful, false otherwise
     */
    public function delete() {
        global $DB;

        // Delete the pages.
        if ($pages = $DB->get_records('customcert_pages', ['templateid' => $this->id])) {
            foreach ($pages as $page) {
                $this->delete_page($page->id, false);
            }
        }

        // Now, finally delete the actual template.
        if (!$DB->delete_records('customcert_templates', ['id' => $this->id])) {
            return false;
        }

        \mod_customcert\event\template_deleted::create_from_template($this)->trigger();

        return true;
    }

    /**
     * Handles deleting a page from the template.
     *
     * @param int $pageid the template page
     * @param bool $triggertemplateupdatedevent False if page is being deleted
     * during deletion of template.
     */
    public function delete_page(int $pageid, bool $triggertemplateupdatedevent = true): void {
        global $DB;

        // Get the page.
        $page = $DB->get_record('customcert_pages', ['id' => $pageid], '*', MUST_EXIST);

        // Make sure the page belongs to this template.
        if ($page->templateid != $this->id) {
            throw new \moodle_exception('invalidrequest');
        }

        // The element may have some extra tasks it needs to complete to completely delete itself.
        if ($elements = $DB->get_records('customcert_elements', ['pageid' => $page->id])) {
            foreach ($elements as $element) {
                // Get an instance of the element class.
                if ($e = \mod_customcert\element_factory::get_element_instance($element)) {
                    $e->delete();
                } else {
                    // The plugin files are missing, so just remove the entry from the DB.
                    $DB->delete_records('customcert_elements', ['id' => $element->id]);
                }
            }
        }

        // Delete this page.
        $DB->delete_records('customcert_pages', ['id' => $page->id]);

        \mod_customcert\event\page_deleted::create_from_page($page, $this)->trigger();

        // Now we want to decrease the page number values of
        // the pages that are greater than the page we deleted.
        $sql = "UPDATE {customcert_pages}
                   SET sequence = sequence - 1
                 WHERE templateid = :templateid
                   AND sequence > :sequence";
        $DB->execute($sql, ['templateid' => $this->id, 'sequence' => $page->sequence]);

        if ($triggertemplateupdatedevent) {
            \mod_customcert\event\template_updated::create_from_template($this)->trigger();
        }
    }

    /**
     * Handles deleting an element from the template.
     *
     * @param int $elementid the template page
     */
    public function delete_element($elementid) {
        global $DB;

        // Ensure element exists and delete it.
        $element = $DB->get_record('customcert_elements', ['id' => $elementid], '*', MUST_EXIST);

        // Make sure the element belongs to a page in this template.
        $page = $DB->get_record('customcert_pages', ['id' => $element->pageid], '*', MUST_EXIST);
        if ($page->templateid != $this->id) {
            throw new \moodle_exception('invalidrequest');
        }

        // Get an instance of the element class.
        if ($e = \mod_customcert\element_factory::get_element_instance($element)) {
            $e->delete();
        } else {
            // The plugin files are missing, so just remove the entry from the DB.
            $DB->delete_records('customcert_elements', ['id' => $elementid]);
        }

        // Now we want to decrease the sequence numbers of the elements
        // that are greater than the element we deleted.
        $sql = "UPDATE {customcert_elements}
                   SET sequence = sequence - 1
                 WHERE pageid = :pageid
                   AND sequence > :sequence";
        $DB->execute($sql, ['pageid' => $element->pageid, 'sequence' => $element->sequence]);

        \mod_customcert\event\template_updated::create_from_template($this)->trigger();
    }

    /**
     * Generate the PDF for the template.
     *
     * @param bool $preview true if it is a preview, false otherwise
     * @param int|null $userid the id of the user whose certificate we want to view
     * @param bool $return Do we want to return the contents of the PDF?
     * @return string|void Can return the PDF in string format if specified.
     */
    public function generate_pdf(bool $preview = false, ?int $userid = null, bool $return = false) {
        global $CFG, $DB, $USER;

        if (empty($userid)) {
            $user = $USER;
        } else {
            $user = \core_user::get_user($userid);
        }

        require_once($CFG->libdir . '/pdflib.php');
        require_once($CFG->dirroot . '/mod/customcert/lib.php');

        // Get the pages for the template, there should always be at least one page for each template.
        if ($pages = $DB->get_records('customcert_pages', ['templateid' => $this->id], 'sequence ASC')) {
            // Create the pdf object.
            $pdf = new \pdf();

            $customcert = $DB->get_record('customcert', ['templateid' => $this->id]);

            // Snapshot the current runtime language to restore later.
            $originallang = current_language();

            $uselang = null;
            // If this template belongs to a certificate, pick language and apply it for this run.
            if ($customcert) {
                $uselang = mod_customcert_get_language_to_use($customcert, $user);
                $switched = mod_customcert_apply_runtime_language($uselang);
                if ($switched) {
                    // This is a failsafe -- if an exception triggers during the template rendering, this should still execute.
                    // Preventing a user from getting trapped with the wrong language.
                    \core_shutdown_manager::register_function('force_current_language', [$originallang]);
                }
            }

            try {
                // If the template belongs to a certificate then we need to check what permissions we set for it.
                if (!empty($customcert->protection)) {
                    $protection = explode(', ', $customcert->protection);
                    $pdf->SetProtection($protection);
                }

                if (empty($customcert->deliveryoption)) {
                    $deliveryoption = certificate::DELIVERY_OPTION_INLINE;
                } else {
                    $deliveryoption = $customcert->deliveryoption;
                }

                // Set up PDF document properties — no header/footer, auto page break.
                $pdf->setPrintHeader(false);
                $pdf->setPrintFooter(false);
                $pdf->SetAutoPageBreak(true, 0);

                // Get filename pattern from global settings.
                if (empty($customcert->usecustomfilename) || empty($customcert->customfilenamepattern)) {
                    // Use the custom cert name as the base filename (strip any trailing dot).
                    $filename = rtrim(format_string($this->name, true, ['context' => $this->get_context()]), '.');
                } else {
                    // Get issue record for date (if issued); fallback to current date if not found.
                    $issue = $DB->get_record('customcert_issues', [
                        'userid' => $user->id,
                        'customcertid' => $customcert->id,
                    ]);

                    if ($issue && !empty($issue->timecreated)) {
                        $issuedate = date('Y-m-d', $issue->timecreated);
                    } else {
                        $issuedate = date('Y-m-d');
                    }

                    $course = $DB->get_record('course', ['id' => $customcert->course]);

                    $values = [
                        '{FIRST_NAME}' => $user->firstname ?? '',
                        '{LAST_NAME}' => $user->lastname ?? '',
                        '{COURSE_SHORT_NAME}' => $course ? $course->shortname : '',
                        '{COURSE_FULL_NAME}' => $course ? $course->fullname : '',
                        '{ISSUE_DATE}' => $issuedate,
                    ];

                    // Handle group if needed.
                    $groups = groups_get_all_groups($course->id, $user->id);
                    if (!empty($groups)) {
                        $groupnames = array_map(function ($g) {
                            return $g->name;
                        }, $groups);
                        $values['{GROUP_NAME}'] = implode(', ', $groupnames);
                    } else {
                        $values['{GROUP_NAME}'] = '';
                    }

                    // Replace placeholders with actual values.
                    $filename = strtr($customcert->customfilenamepattern, $values);

                    // Remove trailing dot to avoid "..pdf" issues.
                    $filename = rtrim($filename, '.');
                }

                // This is the logic the TCPDF library uses when processing the name. This makes names
                // such as 'الشهادة' become empty, so set a default name in these cases.
                $filename = preg_replace('/[\s]+/', '_', $filename);
                $filename = preg_replace('/[^a-zA-Z0-9_\.-]/', '', $filename);

                // If filename ends up empty (e.g. after removing unsupported characters), use default string.
                if (empty($filename)) {
                    $filename = get_string('certificate', 'customcert');
                }

                // Remove existing ".pdf" extension if present to avoid duplication.
                $filename = preg_replace('/\.pdf$/i', '', $filename);

                // Clean the final filename and append ".pdf".
                $filename = clean_filename($filename . '.pdf');

                // Set the PDF document title (for metadata, not the filename itself).
                $pdf->SetTitle($filename);

                // Loop through the pages and display their content.
                foreach ($pages as $page) {
                    // Add the page to the PDF.
                    if ($page->width > $page->height) {
                        $orientation = 'L';
                    } else {
                        $orientation = 'P';
                    }
                    $pdf->AddPage($orientation, [$page->width, $page->height]);
                    $pdf->SetMargins($page->leftmargin, 0, $page->rightmargin);
                    // Get the elements for the page.
                    if ($elements = $DB->get_records('customcert_elements', ['pageid' => $page->id], 'sequence ASC')) {
                        // Loop through and display.
                        foreach ($elements as $element) {
                            // Get an instance of the element class.
                            if ($e = \mod_customcert\element_factory::get_element_instance($element)) {
                                $e->render($pdf, $preview, $user);
                            }
                        }
                    }
                }
            } finally {
                // Restore original language if we changed it.
                if ($customcert) {
                    if ($originallang !== $uselang) {
                        mod_customcert_apply_runtime_language($originallang);
                    }
                }
            }

            if ($return) {
                return $pdf->Output('', 'S');
            }

            $pdf->Output($filename, $deliveryoption);
        }
    }

    /**
     * Handles copying this template into another.
     *
     * @param object $copytotemplate The template instance to copy to
     */
    public function copy_to_template($copytotemplate) {
        global $DB;

        $copytotemplateid = $copytotemplate->get_id();

        // Get the pages for the template, there should always be at least one page for each template.
        if ($templatepages = $DB->get_records('customcert_pages', ['templateid' => $this->id])) {
            // Loop through the pages.
            foreach ($templatepages as $templatepage) {
                $page = clone($templatepage);
                $page->templateid = $copytotemplateid;
                $page->timecreated = time();
                $page->timemodified = $page->timecreated;
                // Insert into the database.
                $page->id = $DB->insert_record('customcert_pages', $page);
                \mod_customcert\event\page_created::create_from_page($page, $copytotemplate)->trigger();
                // Now go through the elements we want to load.
                if ($templateelements = $DB->get_records('customcert_elements', ['pageid' => $templatepage->id])) {
                    foreach ($templateelements as $templateelement) {
                        $element = clone($templateelement);
                        $element->pageid = $page->id;
                        $element->timecreated = time();
                        $element->timemodified = $element->timecreated;
                        // Ok, now we want to insert this into the database.
                        $element->id = $DB->insert_record('customcert_elements', $element);
                        // Load any other information the element may need to for the template.
                        if ($e = \mod_customcert\element_factory::get_element_instance($element)) {
                            if (!$e->copy_element($templateelement)) {
                                // Failed to copy - delete the element.
                                $e->delete();
                            } else {
                                \mod_customcert\event\element_created::create_from_element($e)->trigger();
                            }
                        }
                    }
                }
            }

            // Trigger event if loading a template in a course module instance.
            // (No event triggered if copying a system-wide template as
            // create() triggers this).
            if ($copytotemplate->get_context() != \context_system::instance()) {
                \mod_customcert\event\template_updated::create_from_template($copytotemplate)->trigger();
            }
        }
    }

    /**
     * Handles moving an item on a template.
     *
     * @param string $itemname the item we are moving
     * @param int $itemid the id of the item
     * @param string $direction the direction
     */
    public function move_item($itemname, $itemid, $direction) {
        global $DB;

        $table = 'customcert_';
        if ($itemname == 'page') {
            $table .= 'pages';
        } else {
            // Must be an element.
            $table .= 'elements';
        }

        if ($moveitem = $DB->get_record($table, ['id' => $itemid])) {
            // Make sure the item belongs to this template.
            if ($itemname == 'page') {
                $belongstotemplate = ($moveitem->templateid == $this->id);
            } else {
                // Must be an element.
                $movepage = $DB->get_record('customcert_pages', ['id' => $moveitem->pageid], '*', MUST_EXIST);
                $belongstotemplate = ($movepage->templateid == $this->id);
            }
            if (!$belongstotemplate) {
                throw new \moodle_exception('invalidrequest');
            }

            // Check which direction we are going.
            if ($direction == 'up') {
                $sequence = $moveitem->sequence - 1;
            } else {
                // Must be down.
                $sequence = $moveitem->sequence + 1;
            }

            // Get the item we will be swapping with. Make sure it is related to the same template (if it's
            // a page) or the same page (if it's an element).
            if ($itemname == 'page') {
                $params = ['templateid' => $moveitem->templateid];
            } else {
                // Must be an element.
                $params = ['pageid' => $moveitem->pageid];
            }
            $swapitem = $DB->get_record($table, $params + ['sequence' => $sequence]);
        }

        // Check that there is an item to move, and an item to swap it with.
        if ($moveitem && !empty($swapitem)) {
            $DB->set_field($table, 'sequence', $swapitem->sequence, ['id' => $moveitem->id]);
            $DB->set_field($table, 'sequence', $moveitem->sequence, ['id' => $swapitem->id]);

            \mod_customcert\event\template_updated::create_from_template($this)->trigger();
        }
    }

    /**
     * Returns the id of the template.
     *
     * @return int the id of the template
     */
    public function get_id() {
        return $this->id;
    }

    /**
     * Returns the name of the template.
     *
     * @return string the name of the template
     */
    public function get_name() {
        return $this->name;
    }

    /**
     * Returns the context id.
     *
     * @return int the context id
     */
    public function get_contextid() {
        return $this->contextid;
    }

    /**
     * Returns the context id.
     *
     * @return \context the context
     */
    public function get_context() {
        return \context::instance_by_id($this->contextid);
    }

    /**
     * Returns the context id.
     *
     * @return \context_module|null the context module, null if there is none
     */
    public function get_cm() {
        $context = $this->get_context();
        if ($context->contextlevel === CONTEXT_MODULE) {
            return get_coursemodule_from_id('customcert', $context->instanceid, 0, false, MUST_EXIST);
        }

        return null;
    }

    /**
     * Ensures the user has the proper capabilities to manage this template.
     *
     * @throws \required_capability_exception if the user does not have the necessary capabilities (ie. Fred)
     */
    public function require_manage() {
        require_capability('mod/customcert:manage', $this->get_context());
    }

    /**
     * Ensures the user is allowed to use this template as the source when copying its
     * content into another template (eg. via load_template.php).
     *
     * System context templates are shared, reusable presets that the load-template form
     * lists to any user regardless of their capabilities at the system context, so they can
     * be used as a source without holding mod/customcert:manage there. Templates in any other
     * context (course or activity) still require manage capability, otherwise a user could
     * copy the content of a private template belonging to a course they cannot access.
     *
     * @throws \required_capability_exception if the user does not have the necessary capabilities
     */
    public function require_use_as_source(): void {
        if ($this->get_context()->contextlevel !== CONTEXT_SYSTEM) {
            $this->require_manage();
        }
    }

    /**
     * Loads a page, ensuring it belongs to this template.
     *
     * Used to validate a caller-supplied page id against the template the caller is
     * authorised for, before it is used to add an element or otherwise mutate the page.
     *
     * @param int $pageid the id of the page
     * @return \stdClass the page record
     * @throws \moodle_exception if the page does not exist, or belongs to a different template
     */
    public function get_page_or_fail(int $pageid): \stdClass {
        global $DB;

        $page = $DB->get_record('customcert_pages', ['id' => $pageid], '*', MUST_EXIST);
        if ($page->templateid != $this->id) {
            throw new \moodle_exception('invalidrequest');
        }

        return $page;
    }

    /**
     * Loads an element, ensuring its page belongs to this template.
     *
     * Used to validate a caller-supplied element id against the template the caller is
     * authorised for, before it is edited or otherwise mutated.
     *
     * @param int $elementid the id of the element
     * @return \stdClass the element record
     * @throws \moodle_exception if the element does not exist, or its page belongs to a
     *         different template
     */
    public function get_element_or_fail(int $elementid): \stdClass {
        global $DB;

        $element = $DB->get_record('customcert_elements', ['id' => $elementid], '*', MUST_EXIST);
        $this->get_page_or_fail((int)$element->pageid);

        return $element;
    }

    /**
     * Creates a template.
     *
     * @param string $templatename the name of the template
     * @param int $contextid the context id
     * @return \mod_customcert\template the template object
     */
    public static function create($templatename, $contextid) {
        global $DB;

        $template = new \stdClass();
        $template->name = $templatename;
        $template->contextid = $contextid;
        $template->timecreated = time();
        $template->timemodified = $template->timecreated;
        $template->id = $DB->insert_record('customcert_templates', $template);

        $template = new \mod_customcert\template($template);

        \mod_customcert\event\template_created::create_from_template($template)->trigger();

        return $template;
    }

    /**
     * Checks if a page has been updated given form information
     *
     * @param \stdClass $page
     * @param \stdClass $formdata
     * @return bool
     */
    private function has_page_been_updated($page, $formdata): bool {
        $width = 'pagewidth_' . $page->id;
        $height = 'pageheight_' . $page->id;
        $leftmargin = 'pageleftmargin_' . $page->id;
        $rightmargin = 'pagerightmargin_' . $page->id;

        if ($page->width != $formdata->$width) {
            return true;
        }

        if ($page->height != $formdata->$height) {
            return true;
        }

        if ($page->leftmargin != $formdata->$leftmargin) {
            return true;
        }

        if ($page->rightmargin != $formdata->$rightmargin) {
            return true;
        }

        return false;
    }
}
