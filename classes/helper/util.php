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

namespace local_invitation\helper;

use local_invitation\helper\date_time as datetime;

/**
 * Utility class.
 *
 * @package    local_invitation
 * @author     Andreas Grabs <info@grabs-edv.de>
 * @copyright  2020 Andreas Grabs EDV-Beratung
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class util {
    /** Default patterns for prevent actions. */
    public const PREVENTPATTERNS = [
        'enrolment'         => '#enrol/index.php#',
        'courselist'        => '#course(/index.php.*|/)$#',
        'calendar'          => '#calendar/#',
        'gradebook'         => '#grade/#',
        'coursesearch'      => '#course/search.php#',
        'coursejump'        => '#blocks/course_jump#',
        'profile'           => '#user/profile.php#',
        'managetoken'       => '#user/managetoken.php#',
        'userpreferences'   => '#user/preferences.php#',
        'badges'            => '#badges/.*#',
        'messages'          => '#message/index.php#',
    ];

    /** Default value for maximum number of invitations allowed. */
    public const DEFAULT_MAX_INVITATIONS = 5;

    /**
     * Get all roles as choice parameters.
     * Because we need them more than once so we define it here.
     *
     * @param  int   $contextlevel the contextlevel the roles have to be assignable
     * @return array
     */
    public static function get_role_choices($contextlevel) {
        $roles                 = self::get_roles_for_contextlevel($contextlevel);
        $guestrole             = get_guest_role();
        $roles[$guestrole->id] = $guestrole; // Add guest role to the list.

        $choices = role_fix_names($roles, null, ROLENAME_ORIGINAL, true);
        $choices = [0 => get_string('choose')] + $choices;

        return $choices;
    }

    /**
     * Get all roles.
     * Because we need them more than once so we define it here.
     *
     * @param  int   $contextlevel the contextlevel the roles have to be assignable
     * @return array the array with role records
     */
    public static function get_roles_for_contextlevel($contextlevel) {
        global $DB;

        $sql = 'SELECT r.*
                FROM {role} r
                    JOIN {role_context_levels} rcl
                        ON r.id = rcl.roleid
                WHERE rcl.contextlevel = :contextlevel
        ';
        $params = ['contextlevel' => $contextlevel];

        return $DB->get_records_sql($sql, $params);
    }

    /**
     * Get all course roles for invitation form.
     * Returns all roles that can be assigned in a course context.
     *
     * @return array Array of role choices with roleid => rolename
     */
    public static function get_invitation_role_choices() {
        $roles = self::get_roles_for_contextlevel(CONTEXT_COURSE);
        $guestrole = get_guest_role();
        $roles[$guestrole->id] = $guestrole; // Add guest role to the list.

        $choices = role_fix_names($roles, null, ROLENAME_ORIGINAL, true);

        return $choices;
    }

    /**
     * Get all system roles for the invitation form.
     * Returns all roles that can be assigned in a system context, plus a "none" option.
     *
     * @return array Array of role choices with roleid => rolename, prepended by 0 => choose
     */
    public static function get_invitation_systemrole_choices() {
        $roles = self::get_roles_for_contextlevel(CONTEXT_SYSTEM);

        $choices = role_fix_names($roles, null, ROLENAME_ORIGINAL, true);
        $choices = [0 => get_string('choose')] + $choices;

        return $choices;
    }

    /**
     * Get the installed language packs for the invitation form.
     * Returns every installed language, prepended by an option meaning "use the site default".
     *
     * @return array Array of language choices with langcode => langname, prepended by '' => default
     */
    public static function get_invitation_preferredlang_choices() {
        $choices = get_string_manager()->get_list_of_translations();
        $choices = ['' => get_string('preferredlang_sitedefault', 'local_invitation')] + $choices;

        return $choices;
    }

    /**
     * Generate a secret used by an invitation.
     *
     * @return string
     */
    public static function generate_secret_for_inventation() {
        global $DB;

        $secret = \core\uuid::generate();
        while ($DB->count_records('local_invitation', ['secret' => $secret]) > 0) {
            $secret = \core\uuid::generate();
        }

        return $secret;
    }

    /**
     * Create an invitation in the database.
     *
     * @param  \stdClass $invitedata
     * @return bool|int
     */
    public static function create_invitation($invitedata) {
        global $DB;

        // We start a transaction because there is some stuff we need to do that might fail.
        $transaction = $DB->start_delegated_transaction();

        // Do we use a group in our new invitation?
        $invitedata->groupid = static::get_groupid_from_formdata($invitedata);

        $invitedata->timemodified = time();
        $invitedata->secret       = self::generate_secret_for_inventation();

        $return = $DB->insert_record('local_invitation', $invitedata);
        $transaction->allow_commit();
        return $return;
    }

    /**
     * Update an invitation.
     *
     * @param  \stdClass $invitation
     * @param  \stdClass $invitedata
     * @return bool
     */
    public static function update_invitation($invitation, $invitedata) {
        global $DB;

        // Do we use a group in our new invitation?
        $invitation->groupid = static::get_groupid_from_formdata($invitedata);

        $invitation->title     = $invitedata->title;
        $invitation->timestart = $invitedata->timestart;
        $invitation->timeend   = $invitedata->timeend;
        $invitation->maxusers   = $invitedata->maxusers;
        $invitation->userrole   = $invitedata->userrole;
        $invitation->systemrole = $invitedata->systemrole;
        $invitation->preferredlang = $invitedata->preferredlang;

        return $DB->update_record('local_invitation', $invitation);
    }

    /**
     * Get groupid from formdata.
     * If the group must be created it will be created.
     *
     * @param  \stdClass $invitedata
     * @return int
     */
    public static function get_groupid_from_formdata($invitedata) {
        global $CFG;

        require_once($CFG->dirroot . '/group/lib.php');

        // Do we use a group in our invitation?
        if (!empty($invitedata->usegroup)) {
            // The groupid must not be empty. It must be -1 or a valid groupid.
            if (empty($invitedata->groupid)) {
                throw new \moodle_exception('error_invitation_usegroup_no_group', 'local_invitation');
            }
            if ($invitedata->groupid == -1) {
                if (empty($invitedata->groupname)) {
                    throw new \moodle_exception('error_invitation_usegroup_no_groupname', 'local_invitation');
                }
                // Check whether the new groupname already exists.
                if ($groupid = groups_get_group_by_name($invitedata->courseid, $invitedata->groupname)) {
                    $invitedata->groupid = $groupid;
                } else {
                    $groupdata = new \stdClass();
                    $groupdata->courseid = $invitedata->courseid;
                    $groupdata->name = $invitedata->groupname;
                    $groupdata->description = get_string('group_created_by_invitation', 'local_invitation');
                    $groupdata->descriptionformat = FORMAT_HTML;
                    $groupdata->enrolmentkey = '';
                    $invitedata->groupid = groups_create_group($groupdata);
                }
            }
        } else {
            $invitedata->groupid = 0;
        }
        return $invitedata->groupid;
    }

    /**
     * Delete an invitation.
     *
     * @param  int  $invitationid
     * @return bool
     */
    public static function delete_invitation($invitationid) {
        global $DB;

        return $DB->delete_records('local_invitation', ['id' => $invitationid]);
    }

    /**
     * Get an invitation using its secret.
     *
     * @param  string    $secret
     * @param  int       $courseid
     * @return \stdClass
     */
    public static function get_invitation_from_secret($secret, $courseid) {
        global $DB;

        $params              = [];
        $params['courseid']  = $courseid;
        $params['secret']    = $secret;
        $params['now1']      = time();
        $params['now2']      = $params['now1'];
        $params['unlimited'] = 0;

        $sql = 'SELECT i.*
                FROM {local_invitation} i
                    JOIN {course} c ON c.id = i.courseid
                    WHERE i.secret = :secret AND ((
                        i.timestart <= :now1 AND
                        i.timeend > :now2 AND (
                                SELECT COUNT(*)
                                FROM {local_invitation_users} iu
                                WHERE iu.invitationid = i.id
                            ) < i.maxusers
                        ) OR
                        i.maxusers = :unlimited
                    )
        ';
        $invitation = $DB->get_record_sql($sql, $params);

        return $invitation;
    }

    /**
     * Create a new temporary user, log in and enrol him.
     *
     * @param  \stdClass      $invitation
     * @param  \stdClass      $confirmdata
     * @return \stdClass|bool The new user record or false
     */
    public static function create_login_and_enrol($invitation, $confirmdata) {
        global $DB, $CFG;

        // We don't want to send a welcome message to the dummy user.
        // The only way, I found, to prevent this message, is to remove the coursecontact from the $CFG variable.
        $CFG->coursecontact = null;

        // Wrap the SQL queries in a transaction.
        $transaction = $DB->start_delegated_transaction();

        try {
            $newuser = self::create_login($confirmdata->firstname, $confirmdata->lastname, $invitation->preferredlang ?? '');
            self::enrol_user($invitation, $newuser);
        } catch (\moodle_exception $e) {
            return false;
        }

        // We should be good to go now.
        $transaction->allow_commit();

        $userpicture = new userpicture($newuser);
        $userpicture->store_picture();

        // The user exists and we can now login him.
        $user = authenticate_user_login($newuser->username, $newuser->password_raw);

        if (PHPUNIT_TEST) {
            // Hide session header errors in unit test.
            @complete_user_login($user);
        } else {
            complete_user_login($user);
        }

        // If there is an acceptance button in the login form we do the consent riht here.
        if (!empty($confirmdata->consent)) {
            // Get all policies with acceptance.
            if ($policies = \tool_policy\api::get_policies_with_acceptances($newuser->id)) {
                foreach ($policies as $policy) {
                    foreach ($policy->versions as $version) {
                        \tool_policy\api::accept_policies($version->id, $newuser->id);
                    }
                }
            }
        }

        if (!empty($invitation->systemrole)) {
            role_assign($invitation->systemrole, $user->id, \context_system::instance());
        }

        // Log this user in our table.
        $newuserrecord               = new \stdClass();
        $newuserrecord->invitationid = $invitation->id;
        $newuserrecord->userid       = $user->id;
        $newuserrecord->timecreated  = time();
        $DB->insert_record('local_invitation_users', $newuserrecord);

        return $user;
    }

    /**
     * Create a new user to login into the democourse.
     *
     * @param  string    $firstname
     * @param  string    $lastname
     * @param  string    $preferredlang Invitation's preferred language, empty for the site default.
     * @return \stdClass the new created user
     */
    private static function create_login($firstname, $lastname, $preferredlang = '') {
        global $CFG;

        require_once($CFG->dirroot . '/user/lib.php');

        $user               = new \stdClass();
        $user->username     = self::get_free_username('invited_');
        $user->firstname    = $firstname;
        $user->lastname     = $lastname;
        $user->mnethostid   = $CFG->mnet_localhost_id;
        $user->password_raw = generate_password();
        $user->password     = hash_internal_user_password($user->password_raw, true);
        $user->deleted      = 0;
        $user->confirmed    = 1;
        $user->timemodified = time();
        $user->timecreated  = time();
        $user->suspended    = 0;
        $user->auth         = 'manual';
        $user->email        = $user->username . '@' . self::get_email_domain();
        // Use the invitation's preferred language if one was set and it is actually installed,
        // otherwise fall back to the system default. Courses can have there own lang setting.
        $installedlangs = get_string_manager()->get_list_of_translations();
        if (!empty($preferredlang) && isset($installedlangs[$preferredlang])) {
            $user->lang = $preferredlang;
        } else {
            $user->lang = $CFG->lang;
        }

        if (method_exists('\\core\\user', 'create_user')) {
            $user->id           = \core\user::create_user($user, false);
        } else if (function_exists('user_create_user')) {
            $user->id           = user_create_user($user, false);
        } else {
            throw new \moodle_exception('Could not create new user');
        }

        if (empty($user->id)) {
            throw new \moodle_exception('Could not create new user');
        }

        // Make sure user context exists.
        \context_user::instance($user->id);

        return $user;
    }

    /**
     * This enrols the given user into the course of $this->demologin->democourseid.
     * @param  \stdClass $invitation
     * @param  \stdClass $user
     * @return void
     */
    private static function enrol_user($invitation, $user) {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/group/lib.php');

        $manual = enrol_get_plugin('manual');

        $coursecontext = \context_course::instance($invitation->courseid);
        if ($instances = enrol_get_instances($invitation->courseid, false)) {
            foreach ($instances as $instance) {
                if ($instance->enrol === 'manual') {
                    break;
                }
            }
        }

        $transaction = $DB->start_delegated_transaction();
        $enroleendtime = time() + datetime::DAY;
        $manual->enrol_user($instance, $user->id, $invitation->userrole, 0, $enroleendtime);

        // Add user to group.
        if (!empty($invitation->groupid)) {
            if (static::group_exists_in_course($invitation->groupid, $invitation->courseid)) {
                groups_add_member($invitation->groupid, $user->id);
            }
        }
        $transaction->allow_commit();
    }

    /**
     * Get a not used username.
     *
     * @param  string $prefix
     * @return string the new username
     */
    private static function get_free_username($prefix) {
        global $DB;

        $username = $prefix . random_string();
        $username = clean_param($username, PARAM_USERNAME);
        while ($DB->record_exists('user', ['username' => $username])) {
            $username = $prefix . random_string();
            $username = clean_param($username, PARAM_USERNAME);
        }

        return $username;
    }

    /**
     * Get a temporary email domain.
     * @return string the email domain
     */
    private static function get_email_domain() {
        global $DB;

        $domain = random_string();
        $domain .= '.invalid'; // Use "invalid" as top level domain to prevent sending emails.

        return $domain;
    }

    /**
     * Is the plugin activated?
     *
     * @return bool
     */
    public static function is_active() {
        $mycfg = get_config('local_invitation');

        return (bool) $mycfg->active;
    }

    /**
     * Checks if a user is invited based on their user ID.
     *
     * This function verifies if a user is invited by checking the 'local_invitation_users' table
     * for a record matching the given user ID. If found, it returns the user's record from the 'user' table.
     *
     * @param int $userid The ID of the user to check for invitation status.
     *
     * @return \stdClass|false Returns the user record as an object if the user is invited,
     *                         or false if the user is not invited or doesn't exist.
     */
    public static function is_user_invited($userid) {
        global $DB;

        if ($DB->record_exists('local_invitation_users', ['userid' => $userid])) {
            return $DB->get_record('user', ['id' => $userid]);
        }
        return false;
    }

    /**
     * Get the consent string from settings.
     *
     * @return string
     */
    public static function get_consent() {
        $mycfg = get_config('local_invitation');
        $consent = $mycfg->consent;

        return $consent;
    }

    /**
     * If not activated an error is thrown.
     *
     * @return void
     */
    public static function require_active() {
        if (!self::is_active()) {
            throw new \moodle_exception('error_invitation_not_active', 'local_invitation');
        }
    }

    /**
     * Set all users as expired.
     *
     * @return void
     */
    public static function set_all_users_expired() {
        global $DB;

        $sql = 'UPDATE {local_invitation_users} SET timecreated = 0';
        $DB->execute($sql);
    }

    /**
     * Delete expired users and anonymize them before deleting.
     *
     * @param  bool $tracing
     * @return void
     */
    public static function anonymize_and_delete_expired_users($tracing = false) {
        global $DB;
        $mycfg = get_config('local_invitation');

        // First clean old records of already deleted users.
        self::remove_deleted_users();

        $expiration = empty($mycfg->expiration) ? 1 : $mycfg->expiration;
        $expiration *= datetime::DAY;

        // We want to remove all users after x days defined in settings. No user should be longer on this system.
        $timeend           = time() - $expiration;
        $params            = [];
        $params['timeend'] = $timeend;

        $sql = 'SELECT u.*
                FROM {local_invitation_users} iu
                    JOIN {user} u ON u.id = iu.userid
                WHERE iu.timecreated < :timeend AND u.deleted = 0
        ';
        if ($tracing) {
            mtrace('Remove expired users ...');
        }
        if (!$users = $DB->get_records_sql($sql, $params)) {
            if ($tracing) {
                mtrace('... nothing to do.');
            }
        } else {
            foreach ($users as $user) {
                if ($tracing) {
                    mtrace('... delete user with id "' . $user->id . '" ...', '');
                }
                self::anonymize_and_delete_user($user);
                if ($tracing) {
                    mtrace('done');
                }
            }
        }
        if ($tracing) {
            mtrace('done');
        }
    }

    /**
     * Remove deleted users from our table. Just to clean up things.
     *
     * @return void
     */
    public static function remove_deleted_users() {
        global $DB;

        $sql = 'SELECT u.*
                FROM {local_invitation_users} iu
                    JOIN {user} u ON u.id = iu.userid AND u.deleted = 1
        ';

        if (!$users = $DB->get_records_sql($sql, null)) {
            return;
        }

        foreach ($users as $user) {
            $DB->delete_records('local_invitation_users', ['id' => $user->id]);
        }
    }

    /**
     * Anonymize and delete the given user.
     *
     * @param  \stdClass $user
     * @return void
     */
    public static function anonymize_and_delete_user($user) {
        global $DB;

        $user->firstname = '-';
        $user->lastname  = '-';
        $DB->update_record('user', $user);
        delete_user($user);

        $DB->set_field('local_invitation_users', 'deleted', 1, ['userid' => $user->id]);
    }

    /**
     * Remove expired invitations and those which has an invalid course id.
     *
     * @param  bool $tracing
     * @return void
     */
    public static function remove_old_invitations($tracing = false) {
        global $DB;
        $mycfg = get_config('local_invitation');

        if ($tracing) {
            mtrace('Remove old invitations ... ');
        }

        // Delete old invitation users.
        $expiration = empty($mycfg->expiration) ? 1 : $mycfg->expiration;
        $expiration *= datetime::DAY;
        $timeend = datetime::floor_to_day(time()) - $expiration;
        // Get all invitation users who are deleted not having an invitation anymore and delete them.
        $sql = 'SELECT ui.id, ui.timecreated
                FROM {local_invitation_users} ui
                    LEFT JOIN {local_invitation} i ON i.id = ui.invitationid
                WHERE i.id IS NULL AND
                    ui.timecreated < :timeend AND
                    ui.deleted = 1
        ';
        $params = ['timeend' => $timeend];
        $iusers = $DB->get_recordset_sql($sql, $params);
        foreach ($iusers as $iu) {
            $DB->delete_records('local_invitation_users', ['id' => $iu->id]);
        }

        // Get all old or invalid invitations and delete them.
        $params = ['now' => time()];
        $sql    = 'SELECT i.*
                FROM {local_invitation} i
                    LEFT JOIN {course} c ON c.id = i.courseid
                WHERE c.id IS NULL OR i.timeend < :now
        ';

        if (!$invitations = $DB->get_records_sql($sql, $params)) {
            if ($tracing) {
                mtrace('... nothing to do.');
                mtrace('done');
            }

            return;
        }

        $count = count($invitations);
        if ($tracing) {
            mtrace('... found ' . $count . ' expired invitations');
        }

        foreach ($invitations as $invitation) {
            $DB->delete_records('local_invitation', ['id' => $invitation->id]);
        }
        if ($tracing) {
            mtrace('done');
        }
    }

    /**
     * Check if the current url is some of the prevent actions. If so we redirect the user to the default homepage.
     *
     * @param  \stdClass $user
     * @return void
     */
    public static function prevent_actions($user) {
        global $FULLME, $COURSE;
        $mycfg = get_config('local_invitation');

        if (empty($mycfg->preventactions)) {
            return;
        }

        if (!self::is_user_invited($user->id)) {
            return;
        }

        $preventactions = str_replace("\r", "\n", $mycfg->preventactions);
        $preventactions = str_replace("\n\n", "\n", $preventactions);
        $preventactions = explode("\n", $preventactions);

        foreach ($preventactions as $action) {
            $action = trim($action);
            if (empty($action)) {
                continue;
            }
            $pattern = '~' . $action . '~';
            if (preg_match($pattern, $FULLME)) {
                $context = \context_course::instance($COURSE->id);
                if (is_enrolled($context, $user)) {
                    $url = new \moodle_url('/course/view.php', ['id' => $COURSE->id]);
                } else {
                    $url = new \moodle_url('/');
                }
                redirect($url);
            }
        }
    }

    /**
     * Get the default prevent actions using in settings.
     *
     * @return string
     */
    public static function get_default_prevent_actions() {
        $preventactions = [
            'enrol/index.php',
            'course(/index.php.*|/)$',
            'calendar/',
            'grade/',
            'course/search.php',
            'user/files.php',
            'user/profile.php',
            'user/managetoken.php',
            'user/preferences.php',
            'badges/.*',
            'message/index.php',
        ];

        return implode("\n", $preventactions);
    }

    /**
     * Get a notification text combined from two strings.
     *
     * @return string
     */
    public static function get_invitation_note() {
        $mycfg = get_config('local_invitation');

        $invitationnote1 = get_string('invitation_note', 'local_invitation');

        $expiration = empty($mycfg->expiration) ? 1 : $mycfg->expiration;
        // This means exactly one day!
        if ($expiration == 1) {
            $expirationnote = '24 ' . get_string('hours');
        } else {
            $expirationnote = $expiration . ' ' . get_string('days');
        }

        if (!empty($mycfg->deleteafterlogout)) {
            $invitationnote2 = get_string(
                'invitation_delete_note_timeandlogout',
                'local_invitation',
                $expirationnote
            );
        } else {
            $invitationnote2 = get_string(
                'invitation_delete_note_timeonly',
                'local_invitation',
                $expirationnote
            );
        }

        return $invitationnote1 . ' ' . $invitationnote2;
    }

    /**
     * Checks if the maximum number of invitations has been reached for a given course.
     *
     * This function counts the number of invitations for the specified course and
     * compares it with the maximum allowed invitations.
     *
     * @param int $courseid The ID of the course to check invitations for.
     *
     * @return bool Returns true if the maximum number of invitations has been reached,
     *              false otherwise.
     */
    public static function has_max_invitations_reached(int $courseid) {
        global $DB;

        $count = $DB->count_records('local_invitation', ['courseid' => $courseid]);
        return $count >= static::get_max_invitations();
    }

    /**
     * Retrieves the maximum number of invitations allowed.
     *
     * This function fetches the 'maxinvitations' configuration value from the 'local_invitation' plugin.
     * If the configuration value is not set, it falls back to the default value defined by DEFAULT_MAX_INVITATIONS.
     *
     * @return int The maximum number of invitations allowed. Returns the configured value or the default if not set.
     */
    public static function get_max_invitations() {
        $mycfg = get_config('local_invitation');
        return (int) $mycfg->maxinvitations ?? static::DEFAULT_MAX_INVITATIONS;
    }

    /**
     * Determines if a group with a given groupid exists in the given course.
     *
     * @param int $groupid The groupid to check for
     * @param int $courseid The courseid to check for
     * @return bool True if the group exists, false otherwise or if an error
     * occurred.
     */
    public static function group_exists_in_course($groupid, $courseid) {
        global $DB;
        return $DB->record_exists('groups', ['id' => $groupid, 'courseid' => $courseid]);
    }

    /**
     * Checks if the current user can use the invitation plugin in the given context.
     *
     * @param \context $context The context to check.
     * @return bool True if the user can use the invitation plugin, false otherwise.
     *
     * @throws \moodle_exception If the user cannot use the invitation plugin.
     */
    public static function can_use_invitation(\context $context): bool {
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return false;
        }
        $courseid = $context->instanceid; // The instance id is the course id.

        // Don't use the invitation on the frontpage.
        if ($courseid == SITEID) {
            return false;
        }

        // Is the invitation plugin active?
        if (!static::is_active()) {
            return false;
        }

        // Check the capability.
        if (!has_capability('local/invitation:manage', $context)) {
            return false;
        }

        if (is_enrolled($context, null, '', true)) {
            return true;
        }

        if (is_viewing($context)) {
            return true;
        }

        if (is_siteadmin()) {
            return true;
        }

        return false;
    }

    /**
     * Checks if the current user can use the invitation plugin in the given context.
     *
     * @param \context $context The context to check.
     * @return bool True if the user can use the invitation plugin, false otherwise.
     *
     * @throws \moodle_exception If the user cannot use the invitation plugin.
     */
    public static function require_can_use_invitation(\context $context): void {
        if (!static::can_use_invitation($context)) {
            throw new \moodle_exception('invitation_is_not_allowed', 'local_invitation');
        }
    }

    /**
     * Checks whether or not the current site is running a test (behat or unit test).
     *
     * @return bool
     */
    public static function is_testing() {
        if (defined('BEHAT_SITE_RUNNING')) {
            return true;
        }
        if (defined('PHPUNIT_TEST') && PHPUNIT_TEST) {
            return true;
        }

        return false;
    }
}
