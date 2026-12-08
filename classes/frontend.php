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

use mod_attendancejourneys\local\session_access;

/**
 * Adds an attendance session selector to the Moodle availability editor.
 *
 * @package    availability_ajsession
 * @copyright  2026 Michel Cardinal
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class frontend extends \core_availability\frontend {
    /** @var array|null Session choices cached for the current editor. */
    private ?array $choices = null;

    /**
     * Lists the strings used by the session selector.
     *
     * @return array
     */
    protected function get_javascript_strings() {
        return ['labelsession', 'errorselectsession', 'sessionunavailable'];
    }

    /**
     * Returns course sessions available to the editor.
     *
     * @param \stdClass $course Course being edited.
     * @param \cm_info|null $cm Target module.
     * @param \section_info|null $section Target section.
     * @return array
     */
    protected function get_javascript_init_params($course, ?\cm_info $cm = null, ?\section_info $section = null) {
        if ($this->choices === null) {
            $this->choices = [];
            foreach (get_fast_modinfo($course)->get_instances_of('attendancejourneys') as $source) {
                if ($source->id === $cm?->id || $source->deletioninprogress) {
                    continue;
                }
                array_push($this->choices, ...session_access::get_selectable_sessions($source));
            }
        }
        return [$this->choices];
    }

    /**
     * Whether the editor has a session to choose.
     *
     * @param \stdClass $course Course being edited.
     * @param \cm_info|null $cm Target module.
     * @param \section_info|null $section Target section.
     * @return bool
     */
    protected function allow_add($course, ?\cm_info $cm = null, ?\section_info $section = null) {
        return (bool) $this->get_javascript_init_params($course, $cm, $section)[0];
    }
}
