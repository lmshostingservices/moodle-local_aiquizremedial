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
 * Course backup of AI Quiz Remedial Learning data.
 *
 * Revision modules belong to learners, so they are only included when user data is backed up.
 * Only finished (ready) modules are included: queued work is never copied, so a restored course
 * never spends credits again. Quiz Insights statistics and suggested actions are not copied:
 * the restore queues a recalculation that rebuilds them from the restored quiz attempts.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_local_aiquizremedial_plugin extends backup_local_plugin {
    /**
     * Course-level structure.
     *
     * @return backup_plugin_element
     */
    protected function define_course_plugin_structure() {
        $plugin = $this->get_plugin_element();
        $wrapper = new backup_nested_element($this->get_recommended_name());
        $plugin->add_child($wrapper);

        if (!$this->get_setting_value('users')) {
            return $plugin;
        }

        $jobs = new backup_nested_element('jobs');
        $job = new backup_nested_element('job', ['id'], [
            'userid', 'quizid', 'attemptid', 'questionid', 'sourcetype', 'kcid', 'status',
            'retries', 'timecreated', 'timemodified',
        ]);
        $modules = new backup_nested_element('modules');
        $module = new backup_nested_element('module', ['id'], [
            'explain_text', 'explain_audio_url', 'explain_image_url', 'check_question_json', 'feedback_json',
            'translations_json', 'lesson_json', 'question_json', 'image_status', 'image_error', 'image_attempts',
            'image_nextattempt', 'image_meta', 'credits_used', 'timecreated', 'timemodified',
        ]);
        $completions = new backup_nested_element('completions');
        $completion = new backup_nested_element('completion', ['id'], [
            'userid', 'state', 'attempts_count', 'completed_at', 'firstviewed', 'timecreated', 'timemodified',
        ]);

        $wrapper->add_child($jobs);
        $jobs->add_child($job);
        $job->add_child($modules);
        $modules->add_child($module);
        $module->add_child($completions);
        $completions->add_child($completion);

        $job->set_source_sql(
            "SELECT *
               FROM {local_aiquizremedial_job}
              WHERE courseid = ? AND status = 'ready' AND questionid IS NOT NULL
           ORDER BY id",
            [backup::VAR_COURSEID]
        );
        $module->set_source_table('local_aiquizremedial_module', ['jobid' => backup::VAR_PARENTID], 'id ASC');
        $completion->set_source_table('local_aiquizremedial_compl', ['moduleid' => backup::VAR_PARENTID], 'id ASC');

        $job->annotate_ids('user', 'userid');
        $completion->annotate_ids('user', 'userid');

        return $plugin;
    }
}
