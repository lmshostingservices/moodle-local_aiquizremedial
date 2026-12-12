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
 * Part of the local_aiquizremedial plugin.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once('../../config.php');
require_once(__DIR__ . '/lib.php');

$moduleid = required_param('moduleid', PARAM_INT);

global $DB, $USER, $OUTPUT, $PAGE;

// Require login before any DB access.
require_login();
require_sesskey();

$module = $DB->get_record('local_aiquizremedial_module', ['id' => $moduleid], '*', MUST_EXIST);
$job    = $DB->get_record('local_aiquizremedial_job', ['id' => $module->jobid], '*', MUST_EXIST);

require_login($job->courseid);

$context = context_course::instance($job->courseid);

// Only the learner answers their own quick check; teachers review modules read-only (v1.7.0).
if ((int) $job->userid !== (int) $USER->id) {
    throw new required_capability_exception($context, 'local/aiquizremedial:viewown', 'nopermissions', '');
}
require_capability('local/aiquizremedial:viewown', $context);

$completion = $DB->get_record('local_aiquizremedial_compl', ['moduleid' => $moduleid, 'userid' => $USER->id]);
if (!$completion) {
    $completion = (object) [
        'moduleid'       => $moduleid,
        'userid'         => $USER->id,
        'state'          => 'notstarted',
        'attempts_count' => 0,
        'completed_at'   => null,
        'timecreated'    => time(),
        'timemodified'   => time(),
    ];
    $completion->id = $DB->insert_record('local_aiquizremedial_compl', $completion);
}

if ($completion->state === 'complete') {
    // Already finished: nothing to record (a resubmitted form must not add attempts).
    redirect(new moodle_url('/local/aiquizremedial/view.php', ['moduleid' => $moduleid]));
}

$check    = json_decode($module->check_question_json, true);
$feedback = json_decode($module->feedback_json, true);

$choice  = required_param('choice', PARAM_INT);
$correct = (int) ($check['correct_index'] ?? -1);

$completion->attempts_count = (int) $completion->attempts_count + 1;
$completion->state          = 'inprogress';
$completion->timemodified   = time();

$iscorrect = ($choice === $correct);

if ($iscorrect || $completion->attempts_count >= 2) {
    $completion->state        = 'complete';
    $completion->completed_at = time();
}

$DB->update_record('local_aiquizremedial_compl', $completion);

// Build the activity URL so we can offer a "Back to Quiz / Activity" button on the result page.
$activityurl = null;
$sourcetype  = $job->sourcetype ?? 'quiz';
if ($sourcetype === 'knowledgecheck' && !empty($job->kcid) && \local_aiquizremedial\helper::kc_installed()) {
    $kccm = get_coursemodule_from_instance('aiknowledgecheck', $job->kcid, $job->courseid);
    if ($kccm) {
        $activityurl = new moodle_url('/mod/aiknowledgecheck/view.php', ['id' => $kccm->id]);
    }
} else if (!empty($job->quizid)) {
    $activityurl = new moodle_url('/mod/quiz/view.php', ['q' => $job->quizid]);
}

$PAGE->set_url(new moodle_url('/local/aiquizremedial/submit.php', ['moduleid' => $moduleid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('feedback_title', 'local_aiquizremedial'));
$PAGE->set_heading(get_string('feedback_title', 'local_aiquizremedial'));
$PAGE->set_pagelayout('standard');

// FIX-RL-FEEDBACK-AUTOPLAY: feedback audio auto-plays when the admin has enabled it.
$voiceoverplayback = get_config('local_aiquizremedial', 'voiceoverplayback') ?: 'manual';
$autoplayenabled   = ($voiceoverplayback === 'auto');

$fb = $feedback[$choice] ?? null;
$data = [
    'correct' => $iscorrect,
    'reveal' => '',
    'feedbackhtml' => '',
    'audio' => null,
    'showcard' => false,
    'reveal_card' => false,
    'completed' => $completion->state === 'complete',
    'activityurl' => $activityurl ? $activityurl->out(false) : null,
    'moduleurl' => (new moodle_url('/local/aiquizremedial/view.php', ['moduleid' => $moduleid]))->out(false),
    'mymodulesurl' => (new moodle_url('/local/aiquizremedial/index.php', ['courseid' => $job->courseid]))->out(false),
];

// FIX-QR-QA-FORMAT: on the second wrong attempt, one clean sentence reveals the correct answer.
if (!$iscorrect && $completion->attempts_count >= 2) {
    $options     = $check['options'] ?? [];
    $correcttext = isset($options[$correct]) ? (string) $options[$correct] : '';
    $correctfb   = $feedback[$correct] ?? null;

    // Strip the "That's correct." prefix the AI writes at the start of the correct feedback.
    $correctexplain = '';
    if ($correctfb && !empty($correctfb['explain'])) {
        $correctexplain = trim(preg_replace('/^That\'?s correct\.?\s*/i', '', $correctfb['explain']));
    }

    // The explanation already names the correct answer, so it is used as it is.
    $reveal = '';
    if ($correctexplain !== '') {
        $reveal = get_string('reveal_incorrect_explained', 'local_aiquizremedial', $correctexplain);
    } else if ($correcttext !== '') {
        $reveal = get_string('reveal_incorrect_answer', 'local_aiquizremedial', $correcttext);
    }
    $data['showcard'] = true;
    $data['reveal_card'] = true;
    if ($reveal !== '') {
        $data['reveal'] = $reveal;
    } else if ($fb && !empty($fb['explain'])) {
        $data['feedbackhtml'] = format_text($fb['explain'], FORMAT_HTML, ['context' => $context]);
    }

    // Version 1.2.29 FIX-VOICEOVER-MISMATCH: the stored audio for the correct option says
    // "That's correct.", so fresh narration is made from the same sentence that is shown.
    // If voiceover is off or fails, no player is shown.
    if ($reveal !== '' && \local_aiquizremedial\credit_calculator::is_voiceover_enabled()) {
        $audiourl = local_aiquizremedial_tts_generate($reveal) ?? '';
        if ($audiourl !== '') {
            $data['audio'] = ['src' => $audiourl, 'autoplay' => $autoplayenabled, 'extraclass' => 'mt-2'];
        }
    }
} else if ($fb) {
    // First wrong attempt (or correct): the feedback for the chosen option.
    $data['showcard'] = true;
    $data['feedbackhtml'] = format_text($fb['explain'] ?? '', FORMAT_HTML, ['context' => $context]);
    if (!empty($fb['audio_url'])) {
        $data['audio'] = ['src' => $fb['audio_url'], 'autoplay' => $autoplayenabled, 'extraclass' => ''];
    }
}

if ($autoplayenabled && $data['audio']) {
    $PAGE->requires->js_call_amd('local_aiquizremedial/lesson', 'autoplay', ['aiqr-feedback-audio']);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aiquizremedial/feedback', $data);
echo $OUTPUT->footer();
