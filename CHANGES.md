moodle-local_invitation
====================

Changes
-------

### v5.3.1
* Allow invitations to set a preferred account language.

### v5.3.0
* Adjust code for 5.3
* Create userpicture for guest user
* Remove all jquery calls
* Select a system role per invitation in addition to the course role.

### v5.1.2
* Remove old info string.
* Fix collapsed qr-code (#5)

### v5.1.1
* Students could see invitation link.
* Fix error in delete on logout feature.

### v5.1
* New feature to create multiple invitations per course.

### v5.0
* adjust code for Moodle 5.0 using Bootstrap 5.3

### v4.5.1
* 2024-12-17 - Optimize error output.

### v4.5
* 2024-10-26 - Add new feature: use groups for invitation.

### v4.4
* 2024-05-08 - Set coursecontact to "null" before enrol to prevent error messages in debugging mode.

### v4.3
* 2023-10-14 - Add icon for quick access to the usermenu on top of the page.
* 2023-10-14 - Apply new coding style rules for arrays.

### v4.2
* 2023-04-27 - modify github actions

### v4.1.1
* 2022-12-04 - fix lang string typos

### v4.1
* 2022-11-30 - compatibility check for Moodle 4.0 and 4.1
* 2022-11-30 - put js into amd modules
* 2022-11-30 - remove styles.css, because the calendar element works fine without it now.
* 2022-11-30 - optimize coding style and github actions

### v4.0
* 2022-04-29 - compatibility to Moodle 4.0

### v3.9.5
* 2022-02-18 - show invitation link also in the course admin navigation for better usability in classic based themes

### v3.9.4
* 2022-02-11 - fix issue #1 (https://github.com/grabs/moodle-local_invitation/issues/1)
* 2022-02-11 - add automated testing (unit test and behat)
* 2022-02-11 - add github actions

### v3.9.3
* 2021-11-24 - fix url in qr-code

### v3.9.2
* 2021-11-23 - add qr-code to info page
* 2021-11-23 - remove unused lang strings

### v3.9.1
* 2021-10-28 - add some documentation for coding
* 2021-10-28 - fix double name bug if "singlenamefield" is not active

### v3.9
* 2021-10-19 - generalize code to publish this plugin
