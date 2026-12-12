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

namespace local_aiquizremedial\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Web service: the signed-in learner's revision module counts (used by the "being prepared" banner).
 *
 * Replaces the old ajax.php "summary" action (v1.7.0). Moodle checks the session key and the
 * login for every AJAX web service call; the context is validated here.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_summary extends external_api {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id, 0 for all courses', VALUE_DEFAULT, 0),
            'quizid' => new external_value(PARAM_INT, 'Quiz id, 0 for any', VALUE_DEFAULT, 0),
            'attemptid' => new external_value(PARAM_INT, 'Attempt id, 0 for any', VALUE_DEFAULT, 0),
            'kcid' => new external_value(PARAM_INT, 'AI Knowledge Check id, 0 for any', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Count the current user's own revision modules.
     *
     * @param int $courseid
     * @param int $quizid
     * @param int $attemptid
     * @param int $kcid
     * @return array
     */
    public static function execute(int $courseid = 0, int $quizid = 0, int $attemptid = 0, int $kcid = 0): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid, 'quizid' => $quizid, 'attemptid' => $attemptid, 'kcid' => $kcid,
        ]);
        if ($params['courseid'] > 0) {
            $context = \context_course::instance($params['courseid']);
            self::validate_context($context);
            require_capability('local/aiquizremedial:viewown', $context);
        } else {
            self::validate_context(\context_system::instance());
        }
        $summary = \local_aiquizremedial\helper::learner_summary(
            (int) $USER->id,
            $params['courseid'],
            $params['quizid'],
            $params['attemptid'],
            $params['kcid']
        );
        return [
            'ready' => $summary->ready,
            'outstanding' => $summary->outstanding,
            'complete' => $summary->complete,
            'generating' => $summary->generating,
            'failed' => $summary->failed,
            'pendingumbrellas' => $summary->pendingumbrellas,
        ];
    }

    /**
     * Return structure.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ready' => new external_value(PARAM_INT, 'Modules ready to open'),
            'outstanding' => new external_value(PARAM_INT, 'Ready modules not yet complete'),
            'complete' => new external_value(PARAM_INT, 'Completed modules'),
            'generating' => new external_value(PARAM_INT, 'Modules still being made'),
            'failed' => new external_value(PARAM_INT, 'Modules that could not be made'),
            'pendingumbrellas' => new external_value(PARAM_INT, 'Attempts not yet checked for wrong answers'),
        ]);
    }
}
