<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();

/** Add attribution without rewriting completion dates or historical assignments. */
function xmldb_local_annualtraining_upgrade($oldversion): bool {
    global $DB;
    if ($oldversion < 2026092201) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_annualtraining_record');
        $fields = [
            new xmldb_field('completionsource', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, null, 'completiontime'),
            new xmldb_field('completedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'completionsource'),
        ];
        foreach ($fields as $field) {
            if (!$manager->field_exists($table, $field)) {
                $manager->add_field($table, $field);
            }
        }
        $DB->set_field_select('local_annualtraining_record', 'completionsource', 'h5p',
            'completiontime > 0 AND completionsource = ?', ['']);
        upgrade_plugin_savepoint(true, 2026092201, 'local', 'annualtraining');
    }
    return true;
}
