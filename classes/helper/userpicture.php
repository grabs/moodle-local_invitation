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

/**
 * Class to handle userpicture of the guest user.
 *
 * @package    local_invitation
 * @author     Andreas Grabs <info@grabs-edv.de>
 * @copyright  2020 Andreas Grabs EDV-Beratung
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class userpicture {
    /**
     * Filearea for the custom userpicture
     * @var string
     */
    public const FILEAREA = 'userpicture';

    /**
     * Default filename for the custom userpicture
     * @var string
     */
    public const DEFAULT_FILENAME = 'default_userpicture.png';

    /** @var \stdClass $config The plugin settings object. */
    protected $config = null;

    /** @var \stdClass $user The user object. */
    protected $user = null;

    /** @var \context $context The user context. */
    protected $context = null;

    /**
     * Returns the file manager options for user picture uploads.
     *
     * @return array Configuration options for the file manager
     */
    public static function filemanager_options() {
        global $CFG;
        return [
            'maxbytes' => $CFG->maxbytes,
            'subdirs'        => 0,
            'maxfiles'       => 1,
            'accepted_types' => 'optimised_image',
        ];
    }

    /**
     * Constructor for the userpicture helper class.
     *
     * Initializes the user picture helper with the given user object,
     * loads the invitation configuration, and sets up the user context.
     *
     * @param \stdClass $user The user object containing user data
     */
    public function __construct(\stdClass $user) {
        $this->config = get_config('local_invitation');
        $this->user = $user;
        $this->context = \context_user::instance($this->user->id);
    }

    /**
     * Stores the user picture if user pictures are enabled in configuration.
     *
     * Retrieves the user picture file (default picture or custom picture) and updates the user's profile picture
     * if the useuserpicture configuration is enabled.
     *
     * @return void
     */
    public function store_picture() {
        global $CFG;

        if (empty($this->config->useuserpicture)) {
            return;
        }

        if (!$picturefile = $this->get_userpicture()) {
            set_config('useuserpicture', false, 'local_invitation');
            return;
        }
        $this->update_userpicture($picturefile);
    }

    /**
     * Updates the user's profile picture with the provided file.
     *
     * Processes an uploaded image file, converts it to the appropriate format/size,
     * and updates the user's picture field in the database. Handles temporary file
     * cleanup and ensures Gravatar is overridden by uploaded images.
     *
     * @param \stored_file $file The file object containing the new profile picture
     * @return void
     * @throws \moodle_exception If file processing fails
     */
    protected function update_userpicture(\stored_file $file) {
        global $DB, $CFG;

        require_once($CFG->libdir . '/gdlib.php');

        $fs = get_file_storage();

        // Copy file to temporary location and the send it for processing icon.
        if ($iconfile = $file->copy_content_to_temp()) {
            // There is a new image that has been uploaded.
            // Process the new image and set the user to make use of it.
            // NOTE: Uploaded images always take over Gravatar.
            $newpicture = (int)process_new_icon($this->context, 'user', 'icon', 0, $iconfile);
            // Delete temporary file.
            @unlink($iconfile);
            // Remove uploaded file.
            $fs->delete_area_files($this->context->id, 'user', 'newicon');
        } else {
            // Something went wrong while creating temp file.
            // Remove uploaded file.
            $fs->delete_area_files($this->context->id, 'user', 'newicon');
            return;
        }

        $DB->set_field('user', 'picture', $newpicture, ['id' => $this->user->id]);
    }

    /**
     * Retrieves the user picture file from either a custom invitation picture or the default user picture.
     *
     * This method checks for a custom picture in the local_invitation file area first.
     * If no custom picture exists, it falls back to the default user picture provided by the plugin.
     *
     * @return \stored_file|null The user picture file or null if creation fails.
     */
    protected function get_userpicture() {
        global $CFG;

        $fs = get_file_storage();

        // Define the file record structure for the user picture.
        $filerecord = [
            'component' => 'user',
            'contextid' => $this->context->id,
            'userid' => $this->user->id,
            'filearea' => 'newicon',
            'itemid' => 0,
            'filepath' => '/',
        ];

        // Check for a custom userpicture defined in the system configuration.
        $syscontext = \context_system::instance();
        $custompicture = $fs->get_area_files(
            contextid: $syscontext->id,
            component: 'local_invitation',
            filearea: static::FILEAREA,
            itemid: 0,
            includedirs: false
        );

        if ($custompicture) {
            // Use the custom picture if available.
            $custompicture = array_pop($custompicture);
            $picturefile = $fs->create_file_from_storedfile($filerecord, $custompicture);
        } else {
            // Fall back to the default user picture.
            $filerecord['filename'] = static::DEFAULT_FILENAME;
            if (!$content = static::get_default_picture_content()) {
                return null;
            }
            $picturefile = $fs->create_file_from_string($filerecord, $content);
        }

        return $picturefile;
    }

    /**
     * Retrieves the content of the default user picture.
     *
     * Attempts to read the default user picture file from the plugin's pix directory.
     * If the file cannot be loaded, an empty string is returned.
     *
     * @return string The binary content of the default user picture, or an empty string if loading fails
     */
    protected static function get_default_picture_content() {
        global $CFG;

        $filepath = $CFG->dirroot . '/local/invitation/pix/' . static::DEFAULT_FILENAME;
        try {
            $content = file_get_contents($filepath);
        } catch (\Exception $e) {
            $content = '';
        }
        return $content;
    }

    /**
     * Sets the default user picture for the invitation plugin.
     *
     * Checks if a custom picture is already configured. If not, creates a default
     * picture file in the system context and updates the configuration.
     * Disables picture usage if the default picture cannot be created.
     *
     * @return void
     */
    public static function set_default_picture() {
        // Get the invitation plugin configuration.
        $config = get_config('local_invitation');

        // Skip if a custom user picture is already configured.
        if (!empty($config->customuserpicture)) {
            return;
        }

        $siteadmin = get_admin();

        $syscontext = \context_system::instance();
        $fs = get_file_storage();

        $filerecord = [
            'component' => 'local_invitation',
            'contextid' => $syscontext->id,
            'userid' => $siteadmin->id,
            'filearea' => static::FILEAREA,
            'itemid' => 0,
            'filepath' => '/',
            'filename' => static::DEFAULT_FILENAME,
        ];

        if (!$content = static::get_default_picture_content()) {
            // Disable picture usage if no default content is available.
            set_config('useuserpicture', false, 'local_invitation');
            return;
        }

        try {
            $picturefile = $fs->create_file_from_string($filerecord, $content);
        } catch (\moodle_exception $e) {
            // Disable picture usage if file creation fails.
            set_config('useuserpicture', false, 'local_invitation');
        }
    }
}
