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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace availability_ajsession;

use core_availability\info_module;
use core_availability\info_section;
use mod_attendancejourneys\local\session_access;

#[\PHPUnit\Framework\Attributes\CoversClass(condition::class)]
/**
 * Tests attendance restrictions as evaluated by Moodle.
 *
 * @package    availability_ajsession
 * @category   test
 * @copyright  2026 Michel Cardinal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \availability_ajsession\condition
 */
final class condition_test extends \advanced_testcase {
    public function test_official_presence_controls_access_before_closure(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $source = $generator->create_module('attendancejourneys', ['course' => $course->id]);
        $alternate = $generator->create_module('attendancejourneys', ['course' => $course->id]);
        $journeyid = $DB->insert_record('attendancejourneys_journeys', (object) [
            'attendancejourneysid' => $source->id, 'name' => 'Five-day journey', 'active' => 1, 'audiencemode' => 2,
        ]);
        $DB->insert_record('attendancejourneys_members', (object) [
            'attendancejourneysid' => $source->id, 'journeyid' => $journeyid, 'userid' => $student->id, 'active' => 1,
        ]);
        $sessionid = $DB->insert_record('attendancejourneys_sessions', (object) [
            'attendancejourneysid' => $source->id, 'journeyid' => $journeyid,
            'name' => 'Day 1', 'location' => '', 'duration' => 60, 'sessiondate' => time() - HOURSECS,
        ]);
        $this->setUser($teacher);
        $sourcecm = get_fast_modinfo($course, $teacher->id)->get_cm($source->cmid);
        $choices = session_access::get_selectable_sessions($sourcecm);
        $this->assertSame($sessionid, $choices[0]['session']);
        $this->assertStringStartsWith('Day 1 · ', $choices[0]['label']);
        $this->assertStringContainsString(' · Five-day journey · ', $choices[0]['label']);
        $this->setUser($student);
        $this->assertSame([], session_access::get_selectable_sessions($sourcecm));

        $rule = (object) ['type' => 'ajsession', 'cm' => (int) $source->cmid, 'session' => $sessionid];
        $target = $generator->create_module('page', ['course' => $course->id, 'availability' => json_encode((object) [
            'op' => '&', 'c' => [$rule], 'showc' => [true],
        ])]);
        $info = new info_module(get_fast_modinfo($course, $student->id)->get_cm($target->cmid));
        $description = '';
        $this->assertFalse($info->is_available($description, false, $student->id));
        $recordid = $DB->insert_record('attendancejourneys_records', (object) [
            'sessionid' => $sessionid, 'userid' => $student->id, 'status' => 'present', 'takenby' => $student->id,
        ]);
        $this->assertFalse($info->is_available($description, false, $student->id));
        $DB->set_field('attendancejourneys_records', 'takenby', $teacher->id, ['id' => $recordid]);
        $this->assertTrue($info->is_available($description, false, $student->id));
        $this->assertFalse($DB->record_exists('attendancejourneys_closures', ['userid' => $student->id]));

        $mismatchedtarget = $generator->create_module('page', ['course' => $course->id, 'availability' => json_encode((object) [
            'op' => '!&',
            'c' => [(object) ['type' => 'ajsession', 'cm' => (int) $alternate->cmid, 'session' => $sessionid]],
            'show' => true,
        ])]);
        $mismatchedinfo = new info_module(get_fast_modinfo($course, $student->id)->get_cm($mismatchedtarget->cmid));
        $this->assertFalse($mismatchedinfo->is_available($description, false, $student->id));

        $DB->set_field('attendancejourneys_records', 'status', 'absent', ['id' => $recordid]);
        $this->assertFalse($info->is_available($description, false, $student->id));
        $DB->set_field('attendancejourneys_records', 'status', 'present', ['id' => $recordid]);
        $DB->set_field('attendancejourneys_sessions', 'cancelled', 1, ['id' => $sessionid]);
        $this->assertFalse($info->is_available($description, false, $student->id));

        $DB->set_field('attendancejourneys_sessions', 'cancelled', 0, ['id' => $sessionid]);
        $this->setUser($teacher);
        $closure = attendancejourneys_close_user_journey($source, $student->id, $teacher->id, $journeyid);
        $this->assertNotEmpty($closure->id);
        $this->assertTrue($info->is_available($description, false, $student->id));
    }

    public function test_attendance_combines_with_core_group_restrictions(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $group = $generator->create_group(['courseid' => $course->id]);
        $source = $generator->create_module('attendancejourneys', ['course' => $course->id]);
        $sessionid = $DB->insert_record('attendancejourneys_sessions', (object) [
            'attendancejourneysid' => $source->id, 'name' => 'Day 1', 'location' => '',
        ]);
        $conditions = [
            (object) ['type' => 'ajsession', 'cm' => (int) $source->cmid, 'session' => $sessionid],
            (object) ['type' => 'group', 'id' => (int) $group->id],
        ];
        $targets = [];
        foreach (['&' => ['showc' => [true, true]], '|' => ['show' => true]] as $operator => $display) {
            $targets[$operator] = $generator->create_module('page', [
                'course' => $course->id,
                'availability' => json_encode(['op' => $operator, 'c' => $conditions] + $display),
            ]);
        }

        $infos = [];
        foreach ($targets as $operator => $target) {
            $infos[$operator] = new info_module(get_fast_modinfo($course, $student->id)->get_cm($target->cmid));
        }
        $description = '';
        $this->assertFalse($infos['&']->is_available($description, false, $student->id));
        $this->assertFalse($infos['|']->is_available($description, false, $student->id));

        $DB->insert_record('attendancejourneys_records', (object) [
            'sessionid' => $sessionid, 'userid' => $student->id, 'status' => 'present', 'takenby' => $teacher->id,
        ]);
        $this->assertFalse($infos['&']->is_available($description, false, $student->id));
        $this->assertTrue($infos['|']->is_available($description, false, $student->id));

        $groupstudent = $generator->create_and_enrol($course, 'student');
        groups_add_member($group, $groupstudent);
        $this->assertFalse($infos['&']->is_available($description, false, $groupstudent->id));
        $this->assertTrue($infos['|']->is_available($description, false, $groupstudent->id));
        $DB->insert_record('attendancejourneys_records', (object) [
            'sessionid' => $sessionid, 'userid' => $groupstudent->id, 'status' => 'present', 'takenby' => $teacher->id,
        ]);
        $this->assertTrue($infos['&']->is_available($description, false, $groupstudent->id));
    }

    public function test_section_combines_multiple_sessions_with_a_core_date_restriction(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['numsections' => 1]);
        $student = $generator->create_and_enrol($course, 'student');
        $teacher = $generator->create_and_enrol($course, 'editingteacher');
        $source = $generator->create_module('attendancejourneys', ['course' => $course->id]);
        $sessions = [];
        $rules = [];
        foreach ([1, 2, 3] as $day) {
            $sessions[$day] = $DB->insert_record('attendancejourneys_sessions', (object) [
                'attendancejourneysid' => $source->id, 'name' => "Day $day", 'location' => '',
            ]);
            $rules[$day] = (object) ['type' => 'ajsession', 'cm' => (int) $source->cmid, 'session' => $sessions[$day]];
        }
        $coursemodinfo = get_fast_modinfo($course, $student->id);
        $section = $coursemodinfo->get_section_info(1, MUST_EXIST);
        $date = (object) ['type' => 'date', 'd' => '>=', 't' => time() - DAYSECS];
        $availability = ['op' => '&', 'showc' => [true, true, true], 'c' => [
            $rules[1], ['op' => '|', 'c' => [$rules[2], $rules[3]]], $date,
        ]];
        $DB->set_field('course_sections', 'availability', json_encode($availability), ['id' => $section->id]);
        rebuild_course_cache($course->id, true);
        $info = new info_section(get_fast_modinfo($course, $student->id)->get_section_info(1, MUST_EXIST));

        $description = '';
        $records = [];
        foreach ($sessions as $day => $sessionid) {
            $records[$day] = $DB->insert_record('attendancejourneys_records', (object) [
                'sessionid' => $sessionid, 'userid' => $student->id, 'status' => 'absent', 'takenby' => $teacher->id,
            ]);
        }
        $this->assertFalse($info->is_available($description, false, $student->id));
        $sequence = [
            [1, 'present', false],
            [2, 'present', true],
            [2, 'absent', false],
            [3, 'present', true],
            [1, 'absent', false],
            [1, 'present', true],
        ];
        foreach ($sequence as [$day, $status, $expected]) {
            $DB->set_field('attendancejourneys_records', 'status', $status, ['id' => $records[$day]]);
            $this->assertSame($expected, $info->is_available($description, false, $student->id));
        }

        $date->t = time() + DAYSECS;
        $DB->set_field('course_sections', 'availability', json_encode($availability), ['id' => $section->id]);
        rebuild_course_cache($course->id, true);
        $info = new info_section(get_fast_modinfo($course, $student->id)->get_section_info(1, MUST_EXIST));
        $this->assertFalse($info->is_available($description, false, $student->id));
    }

    public function test_approval_status_and_session_audience_govern_access(): void {
        global $DB;

        $this->resetAfterTest();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $student = $generator->create_and_enrol($course, 'student');
        $group = $generator->create_group(['courseid' => $course->id]);
        $source = $generator->create_module('attendancejourneys', ['course' => $course->id]);
        $sessionid = $DB->insert_record('attendancejourneys_sessions', (object) [
            'attendancejourneysid' => $source->id, 'name' => 'Day 1', 'location' => '', 'groupid' => $group->id,
        ]);
        $target = $generator->create_module('page', ['course' => $course->id, 'availability' => json_encode([
            'op' => '&', 'showc' => [true], 'c' => [
                ['type' => 'ajsession', 'cm' => (int) $source->cmid, 'session' => $sessionid],
            ],
        ])]);
        $info = new info_module(get_fast_modinfo($course, $student->id)->get_cm($target->cmid));
        $recordid = $DB->insert_record('attendancejourneys_records', (object) [
            'sessionid' => $sessionid, 'userid' => $student->id, 'status' => 'present', 'takenby' => $student->id,
        ]);
        $description = '';
        $DB->set_field('attendancejourneys_records', 'approved', 1, ['id' => $recordid]);
        $this->assertFalse($info->is_available($description, false, $student->id));

        groups_add_member($group, $student);
        $DB->set_field('attendancejourneys_records', 'approved', 0, ['id' => $recordid]);
        $this->assertFalse($info->is_available($description, false, $student->id));
        $DB->set_field('attendancejourneys_records', 'approved', 1, ['id' => $recordid]);
        foreach (['partial', 'excused', 'exempt', 'absent', 'present'] as $status) {
            $DB->set_field('attendancejourneys_records', 'status', $status, ['id' => $recordid]);
            $this->assertSame($status === 'present', $info->is_available($description, false, $student->id), $status);
        }

        $manual = $DB->get_record('enrol', ['courseid' => $course->id, 'enrol' => 'manual'], '*', MUST_EXIST);
        enrol_get_plugin('manual')->update_user_enrol($manual, $student->id, ENROL_USER_SUSPENDED);
        $this->assertFalse($info->is_available($description, false, $student->id));
    }

    public function test_restore_remaps_the_source_activity_and_session(): void {
        $this->verify_restored_condition(true);
    }

    public function test_restore_without_the_source_leaves_the_condition_unavailable(): void {
        $this->verify_restored_condition(false);
    }

    public function test_restore_does_not_reuse_foreign_source_ids(): void {
        $this->verify_restored_condition(false, true);
    }

    /**
     * Restores the condition with its source activity or without it.
     *
     * @param bool $includesource Whether to include the source of the restriction in the backup.
     * @param bool $foreignsite Whether to simulate restoring from another site with colliding IDs.
     */
    private function verify_restored_condition(bool $includesource, bool $foreignsite = false): void {
        global $CFG, $DB, $USER;

        require_once($CFG->dirroot . '/course/lib.php');
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $source = $generator->create_module('attendancejourneys', ['course' => $course->id]);
        $sessionid = $DB->insert_record('attendancejourneys_sessions', (object) [
            'attendancejourneysid' => $source->id, 'name' => 'Day 1', 'location' => '', 'schedulepending' => 1,
        ]);
        $page = $generator->create_module('page', ['course' => $course->id, 'availability' => json_encode((object) [
            'op' => '&',
            'c' => [(object) ['type' => 'ajsession', 'cm' => (int) $source->cmid, 'session' => $sessionid]],
            'showc' => [true],
        ])]);

        if ($includesource) {
            if (method_exists(\core_courseformat\local\cmactions::class, 'duplicate')) {
                $duplicatedpage = \core_courseformat\formatactions::cm($course->id)->duplicate(cmid: $page->cmid);
            } else {
                $duplicatedpage = duplicate_module($course, get_fast_modinfo($course)->get_cm($page->cmid));
            }
            $duplicatedrule = json_decode($duplicatedpage->availability)->c[0];
            $this->assertEquals($source->cmid, $duplicatedrule->cm);
            $this->assertEquals($sessionid, $duplicatedrule->session);
        }

        $backup = new \backup_controller(
            $includesource ? \backup::TYPE_1COURSE : \backup::TYPE_1ACTIVITY,
            $includesource ? $course->id : $page->cmid,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_IMPORT,
            $USER->id
        );
        $backupid = $backup->get_backupid();
        $basepath = $backup->get_plan()->get_basepath();
        $backup->execute_plan();
        $backup->destroy();

        if ($foreignsite) {
            $manifest = $basepath . '/moodle_backup.xml';
            $xml = file_get_contents($manifest);
            $xml = str_replace(md5(get_site_identifier()), md5('fictional external Moodle'), $xml, $count);
            $this->assertGreaterThan(0, $count);
            file_put_contents($manifest, $xml);
        }

        $restoredcourse = $foreignsite ? $course : $generator->create_course();
        $restore = new \restore_controller(
            $backupid,
            $restoredcourse->id,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            $foreignsite ? \backup::TARGET_CURRENT_ADDING : \backup::TARGET_NEW_COURSE
        );
        if ($includesource) {
            $restore->get_plan()->get_setting('course_startdate')->set_value($course->startdate + 7 * DAYSECS);
        }
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();

        $modinfo = get_fast_modinfo($restoredcourse);
        $targets = $modinfo->get_instances_of('page');
        $restoredtarget = $foreignsite ? end($targets) : reset($targets);
        $condition = json_decode($restoredtarget->availability)->c[0];
        $sources = $modinfo->get_instances_of('attendancejourneys');
        if (!$includesource) {
            if ($foreignsite) {
                $this->assertCount(1, $sources);
                $this->assertNotEquals($page->cmid, $restoredtarget->id);
            } else {
                $this->assertEmpty($sources);
            }
            $this->assertEquals(0, $condition->cm);
            $this->assertEquals(0, $condition->session);
            $info = new info_module($restoredtarget);
            $description = '';
            $this->assertFalse($info->is_available($description));
            return;
        }
        $restoredsource = reset($sources);
        $restoredsessionid = $DB->get_field('attendancejourneys_sessions', 'id', [
            'attendancejourneysid' => $restoredsource->instance, 'name' => 'Day 1',
        ], MUST_EXIST);
        $this->assertNotEquals($source->cmid, $condition->cm);
        $this->assertNotEquals($sessionid, $condition->session);
        $this->assertEquals($restoredsource->id, $condition->cm);
        $this->assertEquals($restoredsessionid, $condition->session);

        $restoredsession = $DB->get_record('attendancejourneys_sessions', ['id' => $restoredsessionid], '*', MUST_EXIST);
        $this->assertEquals(1, $restoredsession->schedulepending);
        $this->assertEquals(0, $restoredsession->sessiondate);
        $choices = session_access::get_selectable_sessions($restoredsource);
        $this->assertStringContainsString(get_string('sessiondatepending', 'attendancejourneys'), $choices[0]['label']);
        $student = $generator->create_and_enrol($restoredcourse, 'student');
        $info = new info_module(get_fast_modinfo($restoredcourse, $student->id)->get_cm($restoredtarget->id));
        $description = '';
        $this->assertFalse($info->is_available($description, false, $student->id));
        $negatedtarget = $generator->create_module('page', ['course' => $restoredcourse->id, 'availability' => json_encode([
            'op' => '!&', 'c' => [$condition], 'show' => true,
        ])]);
        $negatedinfo = new info_module(get_fast_modinfo($restoredcourse, $student->id)->get_cm($negatedtarget->cmid));
        $this->assertFalse($negatedinfo->is_available($description, false, $student->id));

        $DB->update_record('attendancejourneys_sessions', (object) [
            'id' => $restoredsessionid, 'sessiondate' => time() - DAYSECS, 'duration' => 60, 'schedulepending' => 0,
        ]);
        $this->assertFalse($info->is_available($description, false, $student->id));
        $DB->insert_record('attendancejourneys_records', [
            'sessionid' => $restoredsessionid, 'userid' => $student->id, 'status' => 'present', 'takenby' => $USER->id,
        ]);
        $this->assertTrue($info->is_available($description, false, $student->id));
    }
}
