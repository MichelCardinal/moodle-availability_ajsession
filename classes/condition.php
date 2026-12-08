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

declare(strict_types=1);

namespace availability_ajsession;

use core_availability\info;
use mod_attendancejourneys\local\session_access;

/**
 * Restricts access to users with official presence at a specific session.
 *
 * @package    availability_ajsession
 * @copyright  2026 Michel Cardinal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class condition extends \core_availability\condition {
    /** @var int Source course module ID. */
    private int $cmid;

    /** @var int Source attendance session ID. */
    private int $sessionid;

    /**
     * Loads the stored condition.
     *
     * @param \stdClass $structure Decoded condition.
     */
    public function __construct($structure) {
        $this->cmid = is_int($structure->cm ?? null) ? max(0, $structure->cm) : 0;
        $this->sessionid = is_int($structure->session ?? null) ? max(0, $structure->session) : 0;
    }

    /**
     * Serialises the condition.
     *
     * @return \stdClass
     */
    public function save(): \stdClass {
        return (object) ['type' => 'ajsession', 'cm' => $this->cmid, 'session' => $this->sessionid];
    }

    /**
     * Evaluates the restriction for the given user.
     *
     * @param bool $not Whether core Moodle is negating the condition.
     * @param info $info Target activity or section.
     * @param bool $grabthelot Whether this is a bulk evaluation.
     * @param int $userid User being evaluated.
     * @return bool
     */
    public function is_available($not, info $info, $grabthelot, $userid): bool {
        $cm = $info->get_modinfo()->get_cms()[$this->cmid] ?? null;
        $session = $cm ? session_access::get_session($cm, $this->sessionid) : false;
        if (!$session || $session->cancelled || !empty($session->schedulepending)) {
            return false;
        }
        return session_access::has_full_presence($cm, $session, (int) $userid) !== (bool) $not;
    }

    /**
     * Describes the condition without revealing attendance records.
     *
     * @param bool $full Whether this is the full teacher-facing description.
     * @param bool $not Whether the condition is negated.
     * @param info $info Target activity or section.
     * @return string
     */
    public function get_description($full, $not, info $info): string {
        $cm = $info->get_modinfo()->get_cms()[$this->cmid] ?? null;
        $session = $cm ? session_access::get_session($cm, $this->sessionid) : false;
        if (!$session || $session->cancelled || !empty($session->schedulepending)) {
            return get_string('sessionunavailable', 'availability_ajsession');
        }
        return get_string($not ? 'requiresnotpresent' : 'requirespresent', 'availability_ajsession');
    }

    /**
     * Identifies the configured dependency in debug output.
     *
     * @return string
     */
    protected function get_debug_string(): string {
        return "cm{$this->cmid}:session{$this->sessionid}";
    }

    /**
     * Maps the referenced activity and its session after a restore.
     *
     * @param string $restoreid Restore identifier.
     * @param int $courseid Destination course ID.
     * @param \base_logger $logger Restore logger.
     * @param string $name Restored item name.
     * @return bool Whether the condition changed.
     */
    public function update_after_restore($restoreid, $courseid, \base_logger $logger, $name): bool {
        global $DB;

        $cm = \restore_dbops::get_backup_ids_record($restoreid, 'course_module', $this->cmid);
        if (!empty($cm->newitemid)) {
            $session = \restore_dbops::get_backup_ids_record($restoreid, 'attendancejourneys_session', $this->sessionid);
            $this->cmid = (int) $cm->newitemid;
            $this->sessionid = (int) ($session->newitemid ?? 0);
            if ($this->sessionid) {
                return true;
            }
        } else {
            $task = info::get_restore_task($restoreid);
            // Retain the reference only for a copy in the original course on the original site.
            if (
                $task->is_samesite() && (int) $task->get_old_courseid() === (int) $courseid &&
                $DB->record_exists('course_modules', ['id' => $this->cmid, 'course' => $courseid])
            ) {
                return false;
            }
        }

        $this->cmid = 0;
        $this->sessionid = 0;
        $logger->process(
            get_string('restoremappingsmissing', 'availability_ajsession', $name),
            \backup::LOG_WARNING
        );
        return true;
    }
}
