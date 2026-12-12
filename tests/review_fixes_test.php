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

namespace local_aiquizremedial;

#[\PHPUnit\Framework\Attributes\CoversClass(helper::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(external\get_summary::class)]
/**
 * Tests for the Marketplace review fixes in 1.7.0: group access, the status web service and
 * course backup / restore.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \local_aiquizremedial\helper
 * @covers     \local_aiquizremedial\external\get_summary
 * @covers     \backup_local_aiquizremedial_plugin
 * @covers     \restore_local_aiquizremedial_plugin
 */
final class review_fixes_test extends \advanced_testcase {
    /**
     * A course with a quiz, a one-question attempt by a learner and a ready revision module.
     *
     * @param int $groupmode course group mode
     * @return array
     */
    protected function make_fixture(int $groupmode = NOGROUPS): array {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $gen = $this->getDataGenerator();
        $course = $gen->create_course(['groupmode' => $groupmode, 'groupmodeforce' => 0]);
        $learner = $gen->create_and_enrol($course, 'student');
        $quiz = $gen->create_module('quiz', ['course' => $course->id, 'questionsperpage' => 0, 'grade' => 10, 'sumgrades' => 1]);
        $qgen = $gen->get_plugin_generator('core_question');
        if (\core_component::get_component_directory('mod_qbank')) {
            // Moodle 5.0+: question banks are activities.
            $qbank = $gen->create_module('qbank', ['course' => $course->id]);
            $cat = $qgen->create_question_category(['contextid' => \context_module::instance($qbank->cmid)->id]);
        } else {
            $cat = $qgen->create_question_category(['contextid' => \context_course::instance($course->id)->id]);
        }
        $question = $qgen->create_question('truefalse', null, ['category' => $cat->id]);
        quiz_add_quiz_question($question->id, $quiz);

        $quizobj = \mod_quiz\quiz_settings::create($quiz->id, $learner->id);
        $quba = \question_engine::make_questions_usage_by_activity('mod_quiz', $quizobj->get_context());
        $quba->set_preferred_behaviour($quizobj->get_quiz()->preferredbehaviour);
        $timenow = time();
        $attempt = quiz_create_attempt($quizobj, 1, false, $timenow, false, $learner->id);
        quiz_start_new_attempt($quizobj, $quba, $attempt, 1, $timenow);
        quiz_attempt_save_started($quizobj, $quba, $attempt);
        $attemptobj = \mod_quiz\quiz_attempt::create($attempt->id);
        $attemptobj->process_submitted_actions($timenow, false, [1 => ['answer' => 0]]);
        if (method_exists($attemptobj, 'process_submit')) {
            // Moodle 5.0+.
            $attemptobj->process_submit($timenow, false);
            $attemptobj->process_grade_submission($timenow);
        } else {
            $attemptobj->process_finish($timenow, false);
        }

        $jobid = $DB->insert_record('local_aiquizremedial_job', (object) [
            'userid' => $learner->id, 'courseid' => $course->id, 'quizid' => $quiz->id, 'attemptid' => $attempt->id,
            'questionid' => $question->id, 'sourcetype' => 'quiz', 'status' => 'ready', 'retries' => 0,
            'timecreated' => $timenow, 'timemodified' => $timenow,
        ]);
        $moduleid = $DB->insert_record('local_aiquizremedial_module', (object) [
            'jobid' => $jobid, 'explain_text' => 'Isolate first.', 'check_question_json' => json_encode([
                'prompt' => 'What comes first?', 'options' => ['Isolate', 'Stop'], 'correct_index' => 0,
            ]), 'feedback_json' => json_encode([['explain' => "That's correct."], ['explain' => 'Not quite.']]),
            'credits_used' => 2, 'timecreated' => $timenow, 'timemodified' => $timenow,
        ]);
        $DB->insert_record('local_aiquizremedial_compl', (object) [
            'moduleid' => $moduleid, 'userid' => $learner->id, 'state' => 'inprogress', 'attempts_count' => 1,
            'timecreated' => $timenow, 'timemodified' => $timenow,
        ]);
        return [$course, $learner, $quiz, $attempt, $question, $DB->get_record('local_aiquizremedial_job', ['id' => $jobid])];
    }

    /**
     * Separate groups: a non-editing teacher only sees learners in their own groups.
     */
    public function test_can_view_job_separate_groups(): void {
        $this->resetAfterTest();
        [$course, $learner, , , , $job] = $this->make_fixture(SEPARATEGROUPS);
        $gen = $this->getDataGenerator();
        $teacher = $gen->create_and_enrol($course, 'teacher');
        $other = $gen->create_and_enrol($course, 'student');
        $editor = $gen->create_and_enrol($course, 'editingteacher');
        $ga = $gen->create_group(['courseid' => $course->id]);
        $gb = $gen->create_group(['courseid' => $course->id]);
        $gen->create_group_member(['groupid' => $ga->id, 'userid' => $learner->id]);
        $gen->create_group_member(['groupid' => $gb->id, 'userid' => $teacher->id]);

        $this->assertTrue(helper::can_view_job($job, (int) $learner->id));
        $this->assertFalse(helper::can_view_job($job, (int) $other->id));
        $this->assertFalse(helper::can_view_job($job, (int) $teacher->id));
        $this->assertTrue(helper::can_view_job($job, (int) $editor->id));

        $gen->create_group_member(['groupid' => $ga->id, 'userid' => $teacher->id]);
        $this->assertTrue(helper::can_view_job($job, (int) $teacher->id));

        // Without separate groups the teacher sees everyone.
        $DB = $GLOBALS['DB'];
        $DB->set_field('course', 'groupmode', NOGROUPS, ['id' => $course->id]);
        $DB->set_field('course_modules', 'groupmode', NOGROUPS, ['course' => $course->id]);
        rebuild_course_cache($course->id, true);
        groups_remove_member($ga->id, $teacher->id);
        $this->assertTrue(helper::can_view_job($job, (int) $teacher->id));
    }

    /**
     * The status web service returns the caller's own counts.
     */
    public function test_get_summary(): void {
        $this->resetAfterTest();
        [$course, $learner] = $this->make_fixture();
        $this->setUser($learner);
        $result = external\get_summary::execute((int) $course->id);
        $result = \core_external\external_api::clean_returnvalue(external\get_summary::execute_returns(), $result);
        $this->assertSame(1, $result['ready']);
        $this->assertSame(1, $result['outstanding']);
        $this->assertSame(0, $result['generating']);

        $stranger = $this->getDataGenerator()->create_user();
        $this->setUser($stranger);
        $this->expectException(\require_login_exception::class);
        external\get_summary::execute((int) $course->id);
    }

    /**
     * Course backup with users and restore into a new course keeps modules and progress,
     * linked to the restored quiz, attempt and question.
     */
    public function test_backup_restore(): void {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        [$course, $learner, $quiz, $attempt] = $this->make_fixture();
        $CFG->backup_file_logger_level = \backup::LOG_NONE;

        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_value(true);
        $bc->execute_plan();
        $file = $bc->get_results()['backup_destination'];
        $bc->destroy();
        $backupid = 'aiqr_' . random_string(8);
        $file->extract_to_pathname(
            get_file_packer('application/vnd.moodle.backup'),
            make_backup_temp_directory($backupid)
        );

        $newcourseid = \restore_dbops::create_new_course('Restored', 'R1', $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $USER->id,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(true);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $jobs = $DB->get_records('local_aiquizremedial_job', ['courseid' => $newcourseid]);
        $this->assertCount(1, $jobs);
        $job = reset($jobs);
        $newquiz = $DB->get_record('quiz', ['course' => $newcourseid], '*', MUST_EXIST);
        $this->assertEquals($newquiz->id, $job->quizid);
        $this->assertNotEquals($quiz->id, $job->quizid);
        $newattempt = $DB->get_record('quiz_attempts', ['quiz' => $newquiz->id], '*', MUST_EXIST);
        $this->assertEquals($newattempt->id, $job->attemptid);
        $this->assertNotEquals($attempt->id, $job->attemptid);
        $this->assertEquals($learner->id, $job->userid);
        $this->assertSame('ready', $job->status);

        $module = $DB->get_record('local_aiquizremedial_module', ['jobid' => $job->id], '*', MUST_EXIST);
        $this->assertSame('Isolate first.', $module->explain_text);
        $compl = $DB->get_record('local_aiquizremedial_compl', ['moduleid' => $module->id], '*', MUST_EXIST);
        $this->assertSame('inprogress', $compl->state);
        $this->assertEquals($learner->id, $compl->userid);

        // The original course is untouched and Insights is rebuilt for the new course.
        $this->assertEquals(1, $DB->count_records('local_aiquizremedial_job', ['courseid' => $course->id]));
        $tasks = \core\task\manager::get_adhoc_tasks(task\recalc_course::class);
        $this->assertNotEmpty($tasks);
        $data = reset($tasks)->get_custom_data();
        $this->assertEquals($newcourseid, $data->courseid);
        $this->assertTrue($data->full);
    }
}
