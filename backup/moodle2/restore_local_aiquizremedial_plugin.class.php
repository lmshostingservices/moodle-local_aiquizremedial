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
 * Course restore of AI Quiz Remedial Learning data.
 *
 * Jobs are inserted while the course is restored and linked to the restored quiz (or AI
 * Knowledge Check), attempt and question once every activity has been restored
 * (after_restore_course). Modules whose activity or attempt was not restored are removed.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_local_aiquizremedial_plugin extends restore_local_plugin {
    /**
     * Course-level paths.
     *
     * @return restore_path_element[]
     */
    protected function define_course_plugin_structure() {
        if (!$this->get_setting_value('users')) {
            return [];
        }
        return [
            new restore_path_element('local_aiquizremedial_job', $this->get_pathfor('/jobs/job')),
            new restore_path_element('local_aiquizremedial_module', $this->get_pathfor('/jobs/job/modules/module')),
            new restore_path_element(
                'local_aiquizremedial_compl',
                $this->get_pathfor('/jobs/job/modules/module/completions/completion')
            ),
        ];
    }

    /**
     * Restore a job. Activity, attempt and question ids are linked in after_restore_course().
     *
     * @param array|object $data
     */
    public function process_local_aiquizremedial_job($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$userid) {
            return;
        }
        $data->userid = $userid;
        $data->courseid = $this->get_task()->get_courseid();
        $data->status = 'ready';
        $data->errormsg = null;
        $newid = $DB->insert_record('local_aiquizremedial_job', $data);
        $this->set_mapping('local_aiquizremedial_job', $oldid, $newid);
    }

    /**
     * Restore a revision module.
     *
     * @param array|object $data
     */
    public function process_local_aiquizremedial_module($data) {
        global $DB;
        $data = (object) $data;
        $oldid = $data->id;
        $jobid = $this->get_new_parentid('local_aiquizremedial_job');
        if (!$jobid) {
            return;
        }
        $data->jobid = $jobid;
        $newid = $DB->insert_record('local_aiquizremedial_module', $data);
        $this->set_mapping('local_aiquizremedial_module', $oldid, $newid);
    }

    /**
     * Restore a learner's progress on a module.
     *
     * @param array|object $data
     */
    public function process_local_aiquizremedial_compl($data) {
        global $DB;
        $data = (object) $data;
        $moduleid = $this->get_new_parentid('local_aiquizremedial_module');
        $userid = $this->get_mappingid('user', $data->userid);
        if (!$moduleid || !$userid) {
            return;
        }
        $data->moduleid = $moduleid;
        $data->userid = $userid;
        $DB->insert_record('local_aiquizremedial_compl', $data);
    }

    /**
     * Link restored jobs to the restored activities, attempts and questions, then rebuild
     * Quiz Insights for the course.
     */
    public function after_restore_course() {
        global $DB;
        $samesite = $this->get_task()->is_samesite();
        $jobids = $DB->get_fieldset_select(
            'backup_ids_temp',
            'newitemid',
            'backupid = :backupid AND itemname = :itemname',
            ['backupid' => $this->get_restoreid(), 'itemname' => 'local_aiquizremedial_job']
        );
        foreach ($jobids as $jobid) {
            $job = $DB->get_record('local_aiquizremedial_job', ['id' => $jobid]);
            if (!$job) {
                continue;
            }
            if ($job->sourcetype === 'knowledgecheck') {
                $activity = $this->get_mappingid('aiknowledgecheck', $job->kcid);
                $attempt = $this->get_mappingid('aiknowledgecheck_attempt', $job->attemptid);
                $question = $this->get_mappingid('aiknowledgecheck_question', $job->questionid);
                $update = ['kcid' => $activity, 'attemptid' => $attempt, 'questionid' => $question];
            } else {
                $activity = $this->get_mappingid('quiz', $job->quizid);
                $attempt = $this->get_mappingid('quiz_attempt', $job->attemptid);
                // Questions are site-wide: on the same site an unmapped question is still the same question.
                $question = $this->get_mappingid('question', $job->questionid, $samesite ? $job->questionid : false);
                $update = ['quizid' => $activity, 'attemptid' => $attempt, 'questionid' => $question];
            }
            if (!$activity || !$attempt || !$question) {
                // The activity or the learner's attempt was not restored: the module has nothing to link to.
                $moduleids = $DB->get_fieldset_select('local_aiquizremedial_module', 'id', 'jobid = ?', [$jobid]);
                if ($moduleids) {
                    [$insql, $params] = $DB->get_in_or_equal($moduleids);
                    $DB->delete_records_select('local_aiquizremedial_compl', "moduleid $insql", $params);
                    $DB->delete_records_select('local_aiquizremedial_module', "id $insql", $params);
                }
                $DB->delete_records('local_aiquizremedial_job', ['id' => $jobid]);
                continue;
            }
            $DB->update_record('local_aiquizremedial_job', (object) (['id' => $jobid] + $update));
        }

        // Rebuild Quiz Insights (statistics and suggested actions) from the restored attempts.
        $task = new \local_aiquizremedial\task\recalc_course();
        $task->set_custom_data(['courseid' => (int) $this->get_task()->get_courseid(), 'full' => true]);
        $task->set_component('local_aiquizremedial');
        \core\task\manager::queue_adhoc_task($task, true);
    }
}
