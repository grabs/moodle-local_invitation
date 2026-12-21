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

namespace local_invitation\form;

use local_invitation\helper\date_time as datetime;
use local_invitation\helper\util;

/**
 * The update form.
 *
 * @package    local_invitation
 * @author     Andreas Grabs <info@grabs-edv.de>
 * @copyright  2020 Andreas Grabs EDV-Beratung
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class edit extends base {
    /** @var \stdClass */
    private $myconfig;

    /**
     * Form definition.
     *
     * @return void
     */
    public function definition() {
        global $CFG;

        $this->myconfig = get_config('local_invitation');

        $mform = $this->_form;

        $customdata = (object) $this->_customdata;
        if (empty($customdata->courseid)) {
            throw new \moodle_exception('Missing courseid in customdata');
        }

        $mform->addElement('hidden', 'id');
        $mform->setType('id', PARAM_INT);
        $mform->setConstant('id', $customdata->id ?? 0);

        $mform->addElement('hidden', 'courseid');
        $mform->setType('courseid', PARAM_INT);
        $mform->setConstant('courseid', $customdata->courseid);

        $roptions = util::get_invitation_role_choices();
        $mform->addElement('select', 'userrole', get_string('role_for_invited_users', 'local_invitation'), $roptions);
        if (!empty($customdata->userrole)) {
            $mform->setDefault('userrole', $customdata->userrole);
        } else {
            $mform->setDefault('userrole', $this->myconfig->userrole);
        }

        $soptions = util::get_invitation_systemrole_choices();
        $mform->addElement('select', 'systemrole', get_string('role_for_invited_users_system', 'local_invitation'), $soptions);
        if (isset($customdata->systemrole)) {
            $mform->setDefault('systemrole', $customdata->systemrole);
        } else {
            $mform->setDefault('systemrole', $this->myconfig->systemrole);
        }

        $langoptions = util::get_invitation_preferredlang_choices();
        $mform->addElement('select', 'preferredlang', get_string('preferredlang', 'local_invitation'), $langoptions);
        $mform->addHelpButton('preferredlang', 'preferredlang', 'local_invitation');
        if (isset($customdata->preferredlang)) {
            $mform->setDefault('preferredlang', $customdata->preferredlang);
        } else {
            $mform->setDefault('preferredlang', $this->myconfig->preferredlang);
        }

        $mform->addElement('text', 'title', get_string('title', 'local_invitation'));
        $mform->addRule('title', null, 'required', null, 'client');
        $mform->setType('title', PARAM_TEXT);

        $options = self::get_maxusers_options($this->myconfig->maxusers);
        $mform->addElement('select', 'maxusers', get_string('max_users', 'local_invitation'), $options);

        $timestart   = datetime::floor_to_day(time());
        $timeend     = $timestart + datetime::DAY - datetime::MINUTE; // This means 23:59.
        $timeoptions = ['startyear' => datetime::get_year(time()), 'stopyear' => datetime::get_year(time()) + 1];
        $mform->addElement(
            'date_time_selector',
            'timestart',
            get_string('available_from', 'local_invitation'),
            $timeoptions,
            ['id' => uniqid('timestart_')]
        );
        $mform->setDefault('timestart', $timestart);
        $mform->addElement(
            'date_time_selector',
            'timeend',
            get_string('available_to', 'local_invitation'),
            $timeoptions,
            ['id' => uniqid('timeend_')]
        );
        $mform->setDefault('timeend', $timeend);

        $this->add_usegroup_element($mform, $customdata->courseid);

        $this->add_action_buttons();
    }

    /**
     * The mform validation method.
     *
     * @param  \stdClass $data
     * @param  array     $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);

        $data = (object) $data;

        $today = datetime::floor_to_day(time());

        if ($data->timeend < $data->timestart) {
            $errors['timestart'] = get_string('error_timeend_can_not_be_before_timestart', 'local_invitation');
            $errors['timeend']   = get_string('error_timeend_can_not_be_before_timestart', 'local_invitation');
        }

        if ($data->timeend < $today) {
            $errors['timeend'] = get_string('error_timeend_can_not_be_in_past', 'local_invitation');
        }

        // Check the usegroup option.
        $errors = $this->validate_usegroup($data, $errors);

        // Reject a preferredlang that is not actually installed on this site.
        // The select element itself does not enforce this against a tampered POST request.
        if (!empty($data->preferredlang)) {
            $installedlangs = util::get_invitation_preferredlang_choices();
            if (!isset($installedlangs[$data->preferredlang])) {
                $errors['preferredlang'] = get_string('error_invalid_preferredlang', 'local_invitation');
            }
        }

        return $errors;
    }

    /**
     * Load in existing data as form defaults.
     *
     * @param \stdClass|array $defaultvalues
     */
    public function set_data($defaultvalues) {
        if (!empty($defaultvalues->groupid)) {
            if ($group = groups_get_group($defaultvalues->groupid)) {
                $defaultvalues->groupid = $group->name;
                $defaultvalues->usegroup = true;
            } else {
                $defaultvalues->groupid = null;
            }
        } else {
            $defaultvalues->groupid = null;
        }
        parent::set_data($defaultvalues);
    }

    /**
     * Return submitted data if properly submitted or returns NULL if validation fails or
     * if there is no submitted data.
     *
     * @return \stdClass|null
     */
    public function get_data() {
        if ($data = parent::get_data()) {
            $data = $this->prepare_usegroup_data($data);
        }

        return $data;
    }
}
