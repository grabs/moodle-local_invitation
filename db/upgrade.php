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
 * This file keeps track of upgrades to this plugin.
 *
 * @package    local_invitation
 * @author     Andreas Grabs <info@grabs-edv.de>
 * @copyright  2020 Andreas Grabs EDV-Beratung
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @param mixed $oldversion
 */

/**
 * Upgrade the plugin depending on the old and the new version.
 *
 * @param  int  $oldversion
 * @return bool
 */
function xmldb_local_invitation_upgrade($oldversion) {
    global $DB;

    $dbman = $DB->get_manager();

    if ($oldversion < 2021012000) {
        // Define index secret (not unique) to be added to local_invitation.
        $table = new xmldb_table('local_invitation');
        $index = new xmldb_index('secret', XMLDB_INDEX_NOTUNIQUE, ['secret']);

        // Conditionally launch add index secret.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        // Define index timecreated (not unique) to be added to local_invitation_users.
        $table = new xmldb_table('local_invitation_users');
        $index = new xmldb_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);

        // Conditionally launch add index timecreated.
        if (!$dbman->index_exists($table, $index)) {
            $dbman->add_index($table, $index);
        }

        upgrade_plugin_savepoint(true, 2021012000, 'local', 'invitation');
    }

    if ($oldversion < 2021012001) {
        // Define field deleted to be added to local_invitation_users.
        $table = new xmldb_table('local_invitation_users');
        $field = new xmldb_field('deleted', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'timecreated');

        // Conditionally launch add field deleted.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Invitation savepoint reached.
        upgrade_plugin_savepoint(true, 2021012001, 'local', 'invitation');
    }

    if ($oldversion < 2024082400) {
        // Define field groupid to be added to local_invitation.
        $table = new xmldb_table('local_invitation');
        $field = new xmldb_field('groupid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'courseid');

        // Conditionally launch add field groupid.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
        }

        // Invitation savepoint reached.
        upgrade_plugin_savepoint(true, 2024082400, 'local', 'invitation');
    }

    if ($oldversion < 2025042000) {
        // Define index courseid (unique) to be dropped form local_invitation.
        $table = new xmldb_table('local_invitation');
        $index = new xmldb_index('courseid', XMLDB_INDEX_UNIQUE, ['courseid']);

        // Conditionally launch drop index courseid.
        if ($dbman->index_exists($table, $index)) {
            $dbman->drop_index($table, $index);
        }

        // Define field name to be added to local_invitation.
        $table = new xmldb_table('local_invitation');
        $field = new xmldb_field('title', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'secret');

        // Conditionally launch add field name.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            // Because the field is new, we can add a default value for it.
            $DB->set_field('local_invitation', 'title', get_string('invitation', 'local_invitation'));
        }

        // Invitation savepoint reached.
        upgrade_plugin_savepoint(true, 2025042000, 'local', 'invitation');
    }

    if ($oldversion < 2025042002) {
        // Define field systemrole to be added to local_invitation.
        $table = new xmldb_table('local_invitation');
        $field = new xmldb_field('systemrole', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0', 'userrole');

        // Conditionally launch add field systemrole.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            // Backfill existing invitations with the current global systemrole so behaviour is unchanged.
            $mycfg = get_config('local_invitation');
            if (!empty($mycfg->systemrole)) {
                $DB->set_field('local_invitation', 'systemrole', $mycfg->systemrole);
            }
        }

        // Invitation savepoint reached.
        upgrade_plugin_savepoint(true, 2025042002, 'local', 'invitation');
    }

    if ($oldversion < 2025121800) {
        // Define field preferredlang to be added to local_invitation.
        $table = new xmldb_table('local_invitation');
        $field = new xmldb_field('preferredlang', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL, null, '', 'systemrole');

        // Conditionally launch add field preferredlang.
        if (!$dbman->field_exists($table, $field)) {
            $dbman->add_field($table, $field);
            // Empty value means "use the site default language", which matches current behaviour.
        }

        // Invitation savepoint reached.
        upgrade_plugin_savepoint(true, 2025121800, 'local', 'invitation');
    }

    return true;
}
