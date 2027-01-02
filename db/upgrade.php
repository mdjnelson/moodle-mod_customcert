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
 * Customcert module upgrade code.
 *
 * @package    mod_customcert
 * @copyright  2016 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_customcert\local\upgrade\row_migrator;

/**
 * Customcert module upgrade code.
 *
 * @param int $oldversion the version we are upgrading from
 * @return bool always true
 */
function xmldb_customcert_upgrade($oldversion) {
    global $CFG, $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2016120503) {
        $table = new xmldb_table('customcert_templates');
        $field = new xmldb_field('name', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'id');
        $dbman->change_field_precision($table, $field);

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2016120503, 'customcert');
    }

    if ($oldversion < 2016120505) {
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('emailstudents', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'requiredtime');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('emailteachers', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'emailstudents');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('emailothers', XMLDB_TYPE_TEXT, null, null, null, null, null, 'emailteachers');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $table = new xmldb_table('customcert_issues');
        $field = new xmldb_field('emailed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'code');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2016120505, 'customcert');
    }

    if ($oldversion < 2017050501) {
        // Remove any duplicate rows from customcert issue table.
        // This SQL fetches the id of those records which have duplicate customcert issues.
        // This doesn't return the first issue.
        $fromclause = "FROM (
                             SELECT min(id) AS minid, userid, customcertid
                               FROM {customcert_issues}
                           GROUP BY userid, customcertid
                            ) minid
                       JOIN {customcert_issues} ci
                         ON ci.userid = minid.userid
                        AND ci.customcertid = minid.customcertid
                        AND ci.id > minid.minid";

        $getduplicatessql = "SELECT ci.id $fromclause ORDER BY minid";
        if ($records = $DB->get_records_sql($getduplicatessql)) {
            $ids = implode(',', array_keys($records));
            $DB->delete_records_select('customcert_issues', "id IN ($ids)");
        }

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2017050501, 'customcert');
    }

    if ($oldversion < 2017050502) {
        // Add column for new 'verifycertificateanyone' setting.
        $table = new xmldb_table('customcert');
        $field = new xmldb_field(
            'verifyany',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'requiredtime'
        );

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2017050502, 'customcert');
    }

    if ($oldversion < 2017050506) {
        $table = new xmldb_table('customcert_elements');
        $field = new xmldb_field('size');

        // Rename column as it is a reserved word in Oracle.
        if ($dbman->field_exists($table, $field)) {
            $field->set_attributes(XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'font');
            $dbman->rename_field($table, $field, 'fontsize');
        }

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2017050506, 'customcert');
    }

    if ($oldversion < 2018051705) {
        $table = new xmldb_table('customcert_elements');
        $field = new xmldb_field('element', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, null, 'name');

        // Alter the 'element' column to be characters, rather than text.
        $dbman->change_field_type($table, $field);

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2018051705, 'customcert');
    }

    if ($oldversion < 2019111803) {
        $table = new xmldb_table('customcert');
        $index = new xmldb_index('templateid', XMLDB_INDEX_UNIQUE, ['templateid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $key = new xmldb_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'customcert_templates', ['id']);
        $dbman->add_key($table, $key);

        $table = new xmldb_table('customcert_pages');
        $index = new xmldb_index('templateid', XMLDB_INDEX_UNIQUE, ['templateid']);
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }
        $key = new xmldb_key('templateid', XMLDB_KEY_FOREIGN, ['templateid'], 'customcert_templates', ['id']);
        $dbman->add_key($table, $key);

        upgrade_mod_savepoint(true, 2019111803, 'customcert');
    }

    if ($oldversion < 2020110901) {
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('deliveryoption', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'verifyany');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2020110901, 'customcert');
    }

    if ($oldversion < 2021051702) {
        $table = new xmldb_table('customcert_elements');
        $field = new xmldb_field('alignment', XMLDB_TYPE_CHAR, '1', null, XMLDB_NOTNULL, null, 'L', 'refpoint');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2021051702, 'customcert'); // Replace with the actual version number.
    }

    if ($oldversion < 2022041903) {
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('language', XMLDB_TYPE_CHAR, '20', null, null, null, null, 'protection');

        // Conditionally launch add field.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2022041903, 'customcert'); // Replace with the actual version number.
    }

    if ($oldversion < 2023042403) {
        // Define index to be added to customcert_issues.
        $table = new xmldb_table('customcert_issues');
        $index = new xmldb_index('userid-customcertid', XMLDB_INDEX_NOTUNIQUE, ['userid', 'customcertid']);

        // Conditionally launch add index.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_mod_savepoint(true, 2023042403, 'customcert'); // Replace with the actual version number.
    }

    if ($oldversion < 2023042404) {
        $table = new xmldb_table('customcert_issues');
        $key = new xmldb_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);

        $dbman->add_key($table, $key);

        upgrade_mod_savepoint(true, 2023042404, 'customcert');
    }

    if ($oldversion < 2023042405) {
        // Changing precision of field verifyany on table customcert to (1).
        $table = new xmldb_table('customcert');
        $field = new xmldb_field(
            'verifyany',
            XMLDB_TYPE_INTEGER,
            '1',
            null,
            XMLDB_NOTNULL,
            null,
            '0',
            'requiredtime'
        );

        // Launch change of precision for field verifyany.
        $dbman->change_field_precision($table, $field);

        // Customcert savepoint reached.
        upgrade_mod_savepoint(true, 2023042405, 'customcert');
    }

    if ($oldversion < 2024042202) {
        // Define table customcert_email_task_prgrs to be created.
        $table = new xmldb_table('customcert_email_task_prgrs');

        // Adding fields to table customcert_email_task_prgrs.
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
        $table->add_field('taskname', XMLDB_TYPE_CHAR, '255', null, XMLDB_NOTNULL, null, 'email_certificate_task');
        $table->add_field('last_processed', XMLDB_TYPE_INTEGER, '20', null, XMLDB_NOTNULL, null, '0');
        $table->add_field('total_certificate_to_process', XMLDB_TYPE_INTEGER, '20', null, XMLDB_NOTNULL, null, '0');

        // Adding keys to table customcert_email_task_prgrs.
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);

        // Conditionally launch create table for customcert_email_task_prgrs.
        if (!$dbman->table_exists($table)) {
            $dbman->create_table($table);

            // Add a default row to the customcert_email_task_prgrs table.
            $defaultdata = new stdClass();
            $defaultdata->taskname = 'email_certificate_task';
            $defaultdata->last_processed = 0;
            $defaultdata->total_certificate_to_process = 0;

            $DB->insert_record('customcert_email_task_prgrs', $defaultdata);
        }

        // Customcert savepoint reached.
        upgrade_mod_savepoint(true, 2024042202, 'customcert');
    }

    if ($oldversion < 2024042203) {
        $elements = $DB->get_records('customcert_elements', ['element' => 'date']);

        foreach ($elements as $element) {
            $data = json_decode($element->data);

            // If dateitem is between CUSTOMCERT_DATE_EXPIRY_ONE and CUSTOMCERT_DATE_EXPIRY_FIVE.
            if ((intval($data->dateitem) <= -8) && (intval($data->dateitem) >= -12)) {
                $data->startfrom = 'award';
                $element->data = json_encode($data);
                $element->element = 'expiry';
                $DB->update_record('customcert_elements', $element);
            }
        }

        // Customcert savepoint reached.
        upgrade_mod_savepoint(true, 2024042203, 'customcert');
    }

    if ($oldversion < 2024042205) {
        // Drop unused table customcert_email_task_prgrs.
        $table = new xmldb_table('customcert_email_task_prgrs');

        if ($dbman->table_exists($table)) {
            $dbman->drop_table($table);
        }

        // Customcert savepoint reached.
        upgrade_mod_savepoint(true, 2024042205, 'customcert');
    }

    if ($oldversion < 2024042210) {
        $table = new xmldb_table('customcert_issues');
        $index = new xmldb_index('code', XMLDB_INDEX_UNIQUE, ['code']);

        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        $index = new xmldb_index('code', XMLDB_INDEX_NOTUNIQUE, ['code']);

        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2024042210, 'mod', 'customcert');
    }

    if ($oldversion < 2025041401) {
        $table = new xmldb_table('customcert');

        // Add 'usecustomfilename' field.
        $field = new xmldb_field('usecustomfilename', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'deliveryoption');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Add 'customfilenamepattern' field.
        $field = new xmldb_field('customfilenamepattern', XMLDB_TYPE_TEXT, null, null, null, null, null, 'usecustomfilename');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2025041401, 'customcert');
    }

    if ($oldversion < 2025122600) {
        // If date range is no longer present, then delete it.
        if (!file_exists($CFG->dirroot . '/mod/customcert/element/daterange/version.php')) {
            uninstall_plugin('customcertelement', 'daterange');
        }

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2025122600, 'customcert');
    }

    // Migrate width, font, fontsize, and colour into data JSON and drop those columns from customcert_elements.
    if ($oldversion < 2025122800) {
        // Stream rows in bounded batches to avoid loading the entire table into memory.
        // Each batch is committed independently so a partial failure can be retried safely.
        // Only rows whose serialised data actually changes are written back.
        $batchsize = 1000;
        $checkpoint = 'visualmigrationlastid';
        $lastid = (int)get_config('mod_customcert', $checkpoint);
        $table = new xmldb_table('customcert_elements');
        // Dropping width starts only after all legacy rows have been migrated.
        $haslegacywidth = $dbman->field_exists($table, new xmldb_field('width'));
        do {
            $rowsread = 0;
            $batch = [];
            $rs = $DB->get_recordset_select(
                'customcert_elements',
                'id > :lastid',
                ['lastid' => $lastid],
                'id',
                '*',
                0,
                $batchsize
            );
            foreach ($rs as $rec) {
                $rowsread++;
                $lastid = (int)$rec->id;
                // Guard against a partially-failed upgrade where columns may already be gone.
                $recwidth  = isset($rec->width) ? ($rec->width === null ? null : (int)$rec->width) : null;
                $recfont   = isset($rec->font) ? ($rec->font === null ? null : (string)$rec->font) : null;
                $recfsize  = isset($rec->fontsize) ? ($rec->fontsize === null ? null : (int)$rec->fontsize) : null;
                $reccolour = isset($rec->colour) ? ($rec->colour === null ? null : (string)$rec->colour) : null;

                $migrated = match (true) {
                    $rec->element === 'border' => row_migrator::migrate_border_row(
                        $rec->data,
                        $recwidth,
                        $recfont,
                        $recfsize,
                        $reccolour
                    ),
                    $rec->element === 'text' && $haslegacywidth => row_migrator::migrate_text_row(
                        $rec->data,
                        $recwidth,
                        $recfont,
                        $recfsize,
                        $reccolour
                    ),
                    default => row_migrator::migrate_row(
                        $rec->data,
                        $recwidth,
                        $recfont,
                        $recfsize,
                        $reccolour,
                        $rec->element
                    ),
                };

                if ($migrated !== $rec->data) {
                    $batch[] = (object) ['id' => $rec->id, 'data' => $migrated];
                }
            }
            $rs->close();

            if ($rowsread) {
                $transaction = $DB->start_delegated_transaction();
                foreach ($batch as $row) {
                    $DB->update_record('customcert_elements', $row);
                }
                // Commit progress with the rows so a retry never wraps migrated text again.
                set_config($checkpoint, $lastid, 'mod_customcert');
                $transaction->allow_commit();
            }
        } while ($rowsread === $batchsize);

        // Drop the migrated columns from customcert_elements.
        // Wrapped in field_exists() guards so a retry after partial failure is safe.
        foreach (['width', 'font', 'fontsize', 'colour'] as $mfield) {
            $field = new xmldb_field($mfield);
            if ($dbman->field_exists($table, $field)) {
                $dbman->drop_field($table, $field);
            }
        }

        // Savepoint reached.
        upgrade_mod_savepoint(true, 2025122800, 'customcert');
        unset_config($checkpoint, 'mod_customcert');
    }

    if ($oldversion < 2026060501) {
        // Add 'completionemailed' field to enable per-instance completion when a certificate is emailed.
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('completionemailed', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'emailothers');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026060501, 'customcert');
    }

    if ($oldversion < 2026060502) {
        // Records whether email_to_user() succeeded for this student specifically, unlike
        // 'emailed' which is also set for teachers/others. Nullable with no default: existing
        // issues predate this field and stay NULL (unknown/legacy), never inferred from
        // 'emailed'. New issues initialise explicitly to 0 (retryable), never NULL.
        $table = new xmldb_table('customcert_issues');
        $field = new xmldb_field('studentemailed', XMLDB_TYPE_INTEGER, '1', null, null, null, null, 'emailed');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026060502, 'customcert');
    }

    if ($oldversion < 2026060504) {
        // Per-certificate opt-in for automatic issuance independent of 'emailstudents' (#672, #904).
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('issueautomatically', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'emailothers');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026060504, 'customcert');
    }

    if ($oldversion < 2026102101) {
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('notifystudents', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'emailstudents');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026102101, 'customcert');
    }

    if ($oldversion < 2026102102) {
        // Keep a stored copy of each generated certificate (#38).
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('keeplocalcopy', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'language');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        upgrade_mod_savepoint(true, 2026102102, 'customcert');
    }

    if ($oldversion < 2026102103) {
        // The certificate execution period setting has been removed (#1231).
        unset_config('certificateexecutionperiod', 'customcert');

        upgrade_mod_savepoint(true, 2026102103, 'customcert');
    }

    if ($oldversion < 2026122600) {
        // Optional per-activity email subject and message overrides (#1303).
        $table = new xmldb_table('customcert');
        $previous = 'emailothers';
        foreach (['emailstudentsubject', 'emailstudentmessage', 'emailnonstudentsubject', 'emailnonstudentmessage'] as $name) {
            $field = new xmldb_field($name, XMLDB_TYPE_TEXT, null, null, null, null, null, $previous);
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
            $previous = $name;
        }

        upgrade_mod_savepoint(true, 2026122600, 'customcert');
    }

    if ($oldversion < 2026122601) {
        // Code generation method is now chosen per activity (#1293). Existing activities keep the method they
        // have been using, which is the current site setting. The checkpoint is set before the field is added and
        // cleared once the activities are initialised, so an interrupted run is completed on retry, while a
        // repeated run that finds no checkpoint cannot overwrite a method chosen since.
        $checkpoint = 'codegenerationmethodpending';
        $table = new xmldb_table('customcert');
        $field = new xmldb_field('codegenerationmethod', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'keeplocalcopy');
        if (!$dbman->field_exists($table, $field)) {
            set_config($checkpoint, 1, 'mod_customcert');
            $dbman->add_field($table, $field);
        }

        if (get_config('mod_customcert', $checkpoint)) {
            // Only exactly the hyphens method selects it, anything else was issued as alphanumeric.
            $method = get_config('customcert', 'codegenerationmethod') === '1' ? 1 : 0;
            $DB->set_field('customcert', 'codegenerationmethod', $method);
            unset_config($checkpoint, 'mod_customcert');
        }

        upgrade_mod_savepoint(true, 2026122601, 'customcert');
    }

    if ($oldversion < 2026122602) {
        // Code generators are now subplugins (#682). Activities and the site setting keep the generator that their
        // code generation method selected, and the method is then removed. Each step can be repeated after an
        // interruption: the method is only read while its field exists, and the setting while it is set.
        $table = new xmldb_table('customcert');
        $field = new xmldb_field(
            'codegenerator',
            XMLDB_TYPE_CHAR,
            '100',
            null,
            XMLDB_NOTNULL,
            null,
            'alphanumeric',
            'keeplocalcopy'
        );
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $field = new xmldb_field('codegeneratorconfig', XMLDB_TYPE_TEXT, null, null, null, null, null, 'codegenerator');
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        $oldfield = new xmldb_field('codegenerationmethod');
        if ($dbman->field_exists($table, $oldfield)) {
            $DB->set_field('customcert', 'codegenerator', 'digitshyphens', ['codegenerationmethod' => 1]);
            $dbman->drop_field($table, $oldfield);
        }

        $method = get_config('customcert', 'codegenerationmethod');
        if ($method !== false) {
            // Only exactly the hyphens method selects it, anything else was issued as alphanumeric.
            set_config('codegenerator', $method === '1' ? 'digitshyphens' : 'alphanumeric', 'customcert');
            unset_config('codegenerationmethod', 'customcert');
        }

        upgrade_mod_savepoint(true, 2026122602, 'customcert');
    }

    return true;
}
