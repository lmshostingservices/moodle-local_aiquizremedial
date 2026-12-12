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
 * Learner's own revision modules.
 *
 * v1.3.0: teachers are redirected to report.php (filterable report) with their old URL
 * parameters mapped across, so existing links and bookmarks keep working. The learner view
 * no longer joins the aiknowledgecheck tables unless that plugin is installed (the
 * unguarded join caused "Error reading from database" on sites without it), shows modules
 * that are still being prepared, and can be filtered by course, quiz and status.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');

use local_aiquizremedial\helper;

$courseid     = optional_param('courseid', 0, PARAM_INT);
$attemptid    = optional_param('attemptid', 0, PARAM_INT);
$userid       = optional_param('userid', 0, PARAM_INT);
$quizid       = optional_param('quizid', 0, PARAM_INT);
$kcid         = optional_param('kcid', 0, PARAM_INT);
$filteruserid = optional_param('filteruserid', 0, PARAM_INT);
$status       = optional_param('status', '', PARAM_ALPHA);
$mine         = optional_param('mine', 0, PARAM_BOOL);

require_login();

$context = $courseid > 0 ? context_course::instance($courseid) : context_system::instance();

// Teachers → report.php.
$isteacher = has_capability('local/aiquizremedial:viewall', $context);
if (!$isteacher && !$courseid && !$mine) {
    $isteacher = (bool) get_user_capability_course('local/aiquizremedial:viewall', $USER->id, true, '', '', 1);
}
if ($isteacher && !$mine && $userid !== (int) $USER->id) {
    $params = ['courseid' => $courseid ?: null, 'attemptid' => $attemptid ?: null];
    if ($quizid) {
        $params['activity[0]'] = 'quiz-' . $quizid;
    } else if ($kcid) {
        $params['activity[0]'] = 'kc-' . $kcid;
    }
    if ($userid || $filteruserid) {
        $params['student[0]'] = $userid ?: $filteruserid;
    }
    // Version 1.5.0: a plain course link lands on Insights; deep links (activity, attempt, learner) keep the list.
    $script = count(array_filter($params)) <= 1 ? '/local/aiquizremedial/insights.php' : '/local/aiquizremedial/report.php';
    redirect(new moodle_url($script, array_filter($params)));
}

// Learner view.
if ($courseid > 0) {
    $course = get_course($courseid);
    require_login($course);
    require_capability('local/aiquizremedial:viewown', $context);
} else {
    $PAGE->set_context($context);
}

$urlparams = array_filter(
    ['courseid' => $courseid, 'attemptid' => $attemptid, 'quizid' => $quizid, 'kcid' => $kcid,
    'status' => $status,
    'mine' => $mine ?: null]
);
$PAGE->set_url(new moodle_url('/local/aiquizremedial/index.php', $urlparams));
$pageheading = get_string('myremedialmodules', 'local_aiquizremedial');
$PAGE->set_title($pageheading);
$PAGE->set_heading($courseid ? format_string($course->fullname, true, ['context' => $context]) : $pageheading);
$PAGE->set_pagelayout($courseid ? 'incourse' : 'standard');

$kc = helper::kc_installed();
$statussql = helper::status_sql();
$where = ['j.userid = :userid', 'j.questionid IS NOT NULL'];
$params = ['userid' => $USER->id, 'userid2' => $USER->id];
if ($courseid) {
    $where[] = 'j.courseid = :courseid';
    $params['courseid'] = $courseid;
}
if ($attemptid) {
    $where[] = 'j.attemptid = :attemptid';
    $params['attemptid'] = $attemptid;
}
if ($quizid) {
    $where[] = "j.quizid = :quizid AND j.sourcetype = 'quiz'";
    $params['quizid'] = $quizid;
}
if ($kcid) {
    $where[] = "j.kcid = :kcid AND j.sourcetype = 'knowledgecheck'";
    $params['kcid'] = $kcid;
}
$basewhere = implode(' AND ', $where);
if (in_array($status, ['notstarted', 'inprogress', 'complete'])) {
    $where[] = "($statussql) = :status";
    $params['status'] = $status;
} else if ($status === 'outstanding') {
    $where[] = "($statussql) IN ('notstarted', 'inprogress')";
}

$sql = "SELECT m.id AS moduleid, m.credits_used, m.timecreated AS module_created,
               j.id AS jobid, j.quizid, j.kcid, j.questionid, j.attemptid, j.courseid, j.sourcetype, j.timecreated,
               c.state, c.attempts_count, c.completed_at,
               ($statussql) AS rstatus,
               q.name AS quizname, qq.name AS question_name, co.fullname AS coursename,
               " . ($kc ? 'kc.name AS kcname' : 'NULL AS kcname') . "
          FROM {local_aiquizremedial_job} j
          JOIN {local_aiquizremedial_module} m ON m.jobid = j.id
          JOIN {course} co ON co.id = j.courseid
     LEFT JOIN {local_aiquizremedial_compl} c ON c.moduleid = m.id AND c.userid = :userid2
     LEFT JOIN {quiz} q ON q.id = j.quizid AND j.sourcetype = 'quiz'
     LEFT JOIN {question} qq ON qq.id = j.questionid AND j.sourcetype = 'quiz'
     " . ($kc ? "LEFT JOIN {aiknowledgecheck} kc ON kc.id = j.kcid AND j.sourcetype = 'knowledgecheck'" : '') . "
         WHERE " . implode(' AND ', $where) . " AND j.status = 'ready'
      ORDER BY CASE WHEN c.state = 'complete' THEN 1 ELSE 0 END, m.timecreated DESC";
$modules = $DB->get_records_sql($sql, $params);

$summary = helper::learner_summary((int) $USER->id, $courseid, $quizid, $attemptid, $kcid);

// Simple learner filters.
$mycourses = $DB->get_records_sql_menu("SELECT DISTINCT co.id, co.fullname
                                          FROM {local_aiquizremedial_job} j
                                          JOIN {course} co ON co.id = j.courseid
                                         WHERE j.userid = :userid AND j.status = 'ready' AND j.questionid IS NOT NULL
                                      ORDER BY co.fullname", ['userid' => $USER->id]);
$data = [
    'heading' => $pageheading,
    'action' => (new moodle_url('/local/aiquizremedial/index.php'))->out(false),
    'mine' => (bool) $mine,
    'coursemenu' => count($mycourses) > 1 || !$courseid,
    'courseid' => $courseid,
    'courses' => [['value' => 0, 'name' => get_string('filter_anycourse', 'local_aiquizremedial'), 'selected' => !$courseid]],
    'statuses' => [],
    'showallurl' => ($attemptid || $quizid || $kcid || $status !== '')
        ? (new moodle_url('/local/aiquizremedial/index.php', array_filter(['courseid' => $courseid])))->out(false) : null,
];
foreach ($mycourses as $id => $name) {
    $data['courses'][] = ['value' => (int) $id, 'name' => format_string($name), 'selected' => (int) $id === $courseid];
}
$sopts = [
    '' => get_string('filter_anystatus', 'local_aiquizremedial'),
    'outstanding' => get_string('col_outstanding', 'local_aiquizremedial'),
    'notstarted' => get_string('state_notstarted', 'local_aiquizremedial'),
    'inprogress' => get_string('state_inprogress', 'local_aiquizremedial'),
    'complete' => get_string('state_complete', 'local_aiquizremedial'),
];
foreach ($sopts as $value => $name) {
    $data['statuses'][] = ['value' => $value, 'name' => $name, 'selected' => $value === $status];
}

// Progress summary + "being prepared" notice.
$data['progress'] = null;
if ($summary->ready > 0) {
    $data['progress'] = [
        'text' => get_string('learner_progress', 'local_aiquizremedial', $summary),
        'pct' => (int) round($summary->complete * 100 / $summary->ready),
    ];
}
$preparing = $summary->generating + $summary->pendingumbrellas;
$data['preparing'] = $preparing > 0 ? ($summary->generating > 0
    ? get_string('banner_preparing_message_n', 'local_aiquizremedial', $summary->generating)
    : get_string('banner_preparing_message', 'local_aiquizremedial')) : '';

// Module cards.
$data['modules'] = [];
foreach ($modules as $mod) {
    $state = $mod->rstatus;
    $activityname = $mod->sourcetype === 'knowledgecheck' ? (string) $mod->kcname : (string) $mod->quizname;
    $data['modules'][] = [
        'state' => $state,
        'statename' => get_string('state_' . $state, 'local_aiquizremedial'),
        'from' => $activityname !== '' ? get_string(
            $mod->sourcetype === 'knowledgecheck' ? 'fromkc' : 'fromquiz',
            'local_aiquizremedial',
            format_string($activityname)
        ) : '',
        'coursename' => $courseid ? '' : format_string($mod->coursename),
        'question' => !empty($mod->question_name)
            ? get_string('question_label', 'local_aiquizremedial', format_string($mod->question_name)) : '',
        'url' => (new moodle_url('/local/aiquizremedial/view.php', ['moduleid' => $mod->moduleid]))->out(false),
        'complete' => $state === 'complete',
    ];
}
$data['hasmodules'] = !empty($data['modules']);
$data['nomodules'] = empty($modules) && $preparing === 0;

$PAGE->requires->js_call_amd('local_aiquizremedial/autosubmit', 'init', ['form.aiqr-learner-filters']);
if ($preparing > 0) {
    $PAGE->requires->js_call_amd('local_aiquizremedial/banner', 'watch', [
        ['courseid' => $courseid, 'quizid' => $quizid, 'attemptid' => $attemptid, 'kcid' => $kcid],
        (int) $summary->ready,
    ]);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aiquizremedial/module_list', $data);
echo $OUTPUT->footer();
