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

$moduleid = required_param('moduleid', PARAM_INT);
$userid   = optional_param('userid', 0, PARAM_INT); // Passed when teacher opens from teacher view.
// FIX-RL-FILTER-PERSIST (v1.2.44): teacher filter context — passed through from
// index.php so the same filter panel can be rendered here and so "Back to My
// Modules" returns the teacher to the filtered list instead of the unfiltered overview.
$filterquizid = optional_param('filterquizid', 0, PARAM_INT);
$filteruserid = optional_param('filteruserid', 0, PARAM_INT);
// Version 1.3.0: the teacher report passes its full filter state as returnurl so "Back" restores it.
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);

global $DB, $USER, $OUTPUT, $PAGE;

// Require login before any DB access.
require_login();

$module = $DB->get_record('local_aiquizremedial_module', ['id' => $moduleid], '*', MUST_EXIST);
$job    = $DB->get_record('local_aiquizremedial_job', ['id' => $module->jobid], '*', MUST_EXIST);

require_login($job->courseid);

$context = context_course::instance($job->courseid);

// Version 1.7.0: teachers in separate groups only see learners who share a group with them.
if (!\local_aiquizremedial\helper::can_view_job($job)) {
    throw new required_capability_exception($context, 'local/aiquizremedial:viewall', 'nopermissions', '');
}

// Anyone other than the learner reviews the module read-only (teacher-review mode).
$teacherview = (int) $job->userid !== (int) $USER->id;
// The subject user whose completion data we should display.
$subjectuserid = $teacherview ? (int) $job->userid : (int) $USER->id;

$completion = $DB->get_record('local_aiquizremedial_compl', ['moduleid' => $moduleid, 'userid' => $subjectuserid]);
if (!$completion && !$teacherview) {
    // Only create a completion record when the student is viewing their own module.
    $completion = (object) [
        'moduleid'       => $moduleid,
        'userid'         => $subjectuserid,
        'state'          => 'notstarted',
        'attempts_count' => 0,
        'completed_at'   => null,
        'firstviewed'    => time(),
        'timecreated'    => time(),
        'timemodified'   => time(),
    ];
    $completion->id = $DB->insert_record('local_aiquizremedial_compl', $completion);
} else if ($completion && !$teacherview && empty($completion->firstviewed)) {
    // Version 1.5.0: record the first time the learner opened the module (Insights "opened" stage).
    $DB->set_field('local_aiquizremedial_compl', 'firstviewed', time(), ['id' => $completion->id]);
    $completion->firstviewed = time();
}
if (!$completion) {
    // Teacher viewing a module the student has not yet opened — use a stub for display only.
    $completion = (object) ['state' => 'notstarted', 'attempts_count' => 0, 'completed_at' => null];
}

$check    = json_decode($module->check_question_json, true);
$feedback = json_decode($module->feedback_json, true);

$sourcetype = $job->sourcetype ?? 'quiz';

$activityname = '';
$originalquestiontext = '';
$questiontextformatted = false;
$studentresponsetext  = '';

if ($sourcetype === 'knowledgecheck' && \local_aiquizremedial\helper::kc_installed()) {
    // Load activity name from the KC table.
    $kc = $DB->get_record('aiknowledgecheck', ['id' => $job->kcid], 'name');
    if ($kc) {
        $activityname = format_string($kc->name);
    }

    // Load original KC question and student answer.
    if (!empty($job->questionid) && !empty($job->attemptid)) {
        try {
            $kcquestion = $DB->get_record('aiknowledgecheck_questions', ['id' => $job->questionid]);
            $kcattempt  = $DB->get_record('aiknowledgecheck_attempts', ['id' => $job->attemptid]);

            if ($kcquestion) {
                $originalquestiontext = (string) ($kcquestion->questiontext ?? '');
            }
            if ($kcquestion && $kcattempt) {
                $answers = json_decode($kcattempt->answers, true) ?: [];
                $ans = $answers[(string) $job->questionid] ?? $answers[$job->questionid] ?? null;
                if ($ans !== null) {
                    // Answer is stored 0-based (JS sends answerIndex 0-3).
                    // KC DB columns are 1-indexed: answer1..answer4.
                    // Old guard "$studentIndex1 >= 1" wrongly skipped option 0 and
                    // had an off-by-one for all other options.
                    $studentindex0 = (int) ($ans['answer'] ?? -1);
                    if ($studentindex0 >= 0 && $studentindex0 <= 4) {
                        $studentresponsetext = (string) ($kcquestion->{'answer' . ($studentindex0 + 1)} ?? '');
                    }
                }
            }
        } catch (\Throwable $e) {
            // Silently continue if KC data is unavailable.
            unset($e);
        }
    }
} else if ($sourcetype !== 'knowledgecheck') {
    // Standard Moodle quiz.
    $quiz = $DB->get_record('quiz', ['id' => $job->quizid], 'name');
    if ($quiz) {
        $activityname = format_string($quiz->name);
    }

    if (!empty($job->attemptid) && !empty($job->questionid)) {
        try {
            require_once($CFG->libdir  . '/questionlib.php');
            require_once($CFG->dirroot . '/question/engine/lib.php');
            $quizattempt = $DB->get_record('quiz_attempts', ['id' => $job->attemptid]);
            if ($quizattempt) {
                $quba = \question_engine::load_questions_usage_by_activity($quizattempt->uniqueid);
                foreach ($quba->get_slots() as $slot) {
                    $qa = $quba->get_question_attempt($slot);
                    if ((int) $qa->get_question()->id === (int) $job->questionid) {
                        // Version 1.4.1: format through the question engine so @@PLUGINFILE@@ image
                        // links in the question resolve (raw format_text() left them broken).
                        try {
                            $originalquestiontext = $qa->get_question()->format_questiontext($qa);
                            $questiontextformatted = true;
                        } catch (\Throwable $e) {
                            $originalquestiontext = $qa->get_question()->questiontext ?? '';
                        }
                        $studentresponsetext  = $qa->get_response_summary();
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            // Silently continue if question data is unavailable.
            unset($e);
        }
    }
}

$pageurlparams = ['moduleid' => $moduleid];
if ($teacherview && $userid > 0) {
    $pageurlparams['userid'] = $userid;
}
$PAGE->set_url(new moodle_url('/local/aiquizremedial/view.php', $pageurlparams));
$PAGE->set_context($context);
$PAGE->set_title(get_string('fixmodule_title', 'local_aiquizremedial'));
$PAGE->set_heading(get_string('fixmodule_title', 'local_aiquizremedial'));
$PAGE->set_pagelayout('standard');

// Back link — preserve teacher context so the back button returns to the right view.
// FIX-RL-FILTER-PERSIST (v1.2.44): when the teacher opened this module from a filtered
// list, send them back to that same filtered list.
$backparams = ['courseid' => $job->courseid];
if ($filterquizid > 0 || $filteruserid > 0) {
    if ($filterquizid > 0) {
        $backparams['quizid'] = $filterquizid;
    }
    if ($filteruserid > 0) {
        $backparams['filteruserid'] = $filteruserid;
    }
} else if ($teacherview) {
    $backparams['userid'] = (int) $job->userid;
    $backparams['attemptid'] = $job->attemptid;
} else {
    $backparams['attemptid'] = $job->attemptid;
}
$backurl = new moodle_url('/local/aiquizremedial/index.php', $backparams);
if ($returnurl !== '' && has_capability('local/aiquizremedial:viewall', $context)) {
    $backurl = new moodle_url($returnurl);
}

// Back to Quiz / Activity button.
$activityurl = null;
if ($sourcetype === 'knowledgecheck' && !empty($job->kcid) && \local_aiquizremedial\helper::kc_installed()) {
    $kccm = get_coursemodule_from_instance('aiknowledgecheck', $job->kcid, $job->courseid);
    if ($kccm) {
        $activityurl = new moodle_url('/mod/aiknowledgecheck/view.php', ['id' => $kccm->id]);
    }
} else if (!empty($job->quizid)) {
    $activityurl = new moodle_url('/mod/quiz/view.php', ['q' => $job->quizid]);
}

// Replace [[N]] placeholders (Select Missing Words question type) with a visible blank.
$originalquestiontext = preg_replace('/\[\[\d+\]\]/', '___', $originalquestiontext);

$data = [
    'backurl' => $backurl->out(false),
    'activityurl' => $activityurl ? $activityurl->out(false) : null,
    'from' => $activityname !== ''
        ? get_string($sourcetype === 'knowledgecheck' ? 'fromkc' : 'fromquiz', 'local_aiquizremedial', $activityname)
        : '',
    'youranswer' => null,
];

// Section 0: Your answer — the original question and what the learner selected.
if (!empty($originalquestiontext) || !empty($studentresponsetext)) {
    $data['youranswer'] = [
        'questionhtml' => empty($originalquestiontext) ? '' : ($questiontextformatted ? $originalquestiontext
            : format_text(str_replace('@@PLUGINFILE@@/', '', $originalquestiontext), FORMAT_HTML, ['context' => $context])),
        'response' => (string) $studentresponsetext,
    ];
}

// Section 1: Tutor lesson (v1.4.0) — 2x2 cards. Older modules render the same card style
// from explain_text. Each language is its own block; the language picker shows one block.
$lessondata = !empty($module->lesson_json)
    ? \local_aiquizremedial\lesson::normalise(json_decode($module->lesson_json, true))
    : null;
$translationsdata = !empty($module->translations_json) ? (json_decode($module->translations_json, true) ?: []) : [];
$imageurl = !empty($module->explain_image_url) ? $module->explain_image_url : null;
$hasaudio = !empty($module->explain_audio_url);
$hastranslations = !empty($translationsdata);

// FIX-RL-VOICEOVER-PLAYBACK: default 'manual'; teachers never auto-play.
$voiceoverplayback = get_config('local_aiquizremedial', 'voiceoverplayback') ?: 'manual';
$autoplayenabled = !$teacherview && ($voiceoverplayback === 'auto');

$data['mediabar'] = $hasaudio || $hastranslations;
$data['audio'] = $hasaudio ? ['src' => $module->explain_audio_url, 'autoplay' => $autoplayenabled] : null;
$data['languages'] = [];
if ($hastranslations) {
    $data['languages'][] = ['code' => 'en', 'name' => get_string('lang_english', 'local_aiquizremedial'), 'selected' => true];
    foreach (array_keys($translationsdata) as $code) {
        $code = clean_param($code, PARAM_ALPHANUMEXT);
        $data['languages'][] = [
            'code' => $code,
            'name' => get_string_manager()->string_exists('lang_' . $code, 'local_aiquizremedial')
                ? get_string('lang_' . $code, 'local_aiquizremedial') : strtoupper($code),
            'selected' => false,
        ];
    }
}
$data['haslanguages'] = !empty($data['languages']);

$data['langblocks'] = [[
    'code' => 'en',
    'hidden' => false,
    'lesson' => $lessondata
        ? \local_aiquizremedial\lesson::export($lessondata, $imageurl, $teacherview)
        : \local_aiquizremedial\lesson::export_legacy((string) ($module->explain_text ?? ''), $imageurl),
]];
$audiomap = ['en' => (string) ($module->explain_audio_url ?? '')];
foreach ($translationsdata as $code => $t) {
    $code = clean_param($code, PARAM_ALPHANUMEXT);
    $audiomap[$code] = (string) ($t['audio_url'] ?? '');
    $tlesson = ($lessondata && !empty($t['lesson'])) ? \local_aiquizremedial\lesson::normalise($t['lesson']) : null;
    $data['langblocks'][] = [
        'code' => $code,
        'hidden' => true,
        'lesson' => $tlesson
            ? \local_aiquizremedial\lesson::export($tlesson, $imageurl, $teacherview)
            : \local_aiquizremedial\lesson::export_legacy((string) ($t['explain_text'] ?? ''), $imageurl),
    ];
}

// Version 1.4.1: image status for teachers (never shown to learners).
$data['imagenotes'] = [];
if (
    has_capability('local/aiquizremedial:viewall', $context)
        && \local_aiquizremedial\credit_calculator::is_images_enabled()
) {
    $notes = [];
    $imgstatus = (string) ($module->image_status ?? '');
    if (empty($module->explain_image_url) && in_array($imgstatus, ['', 'retry', 'failed', 'rejected'], true)) {
        $notes[] = get_string('imagestatus_' . ($imgstatus === '' ? 'retry' : $imgstatus), 'local_aiquizremedial');
        if (!empty($module->image_error)) {
            $notes[] = get_string('imagestatus_reason', 'local_aiquizremedial', $module->image_error);
        }
    }
    $meta = !empty($module->image_meta) ? (json_decode($module->image_meta, true) ?: []) : [];
    $prov = $meta['provenance'] ?? [];
    if (!empty($module->explain_image_url) && ($prov['promptMode'] ?? '') === 'context_only') {
        $notes[] = get_string('imagestatus_contextonly', 'local_aiquizremedial');
    }
    $qsnap = !empty($module->question_json) ? (json_decode($module->question_json, true) ?: []) : [];
    if (!empty($qsnap['undescribed_images'])) {
        $notes[] = get_string('imagestatus_undescribed', 'local_aiquizremedial', (int) $qsnap['undescribed_images']);
    }
    if (!empty($module->explain_image_url) && !empty($prov['model'])) {
        $notes[] = get_string(
            'imagestatus_provenance',
            'local_aiquizremedial',
            (object) ['model' => $prov['model'], 'mode' => $prov['promptMode'] ?? '']
        );
    }
    foreach ($notes as $note) {
        $data['imagenotes'][] = ['text' => $note];
    }
}
$data['hasimagenotes'] = !empty($data['imagenotes']);

// Section 2: Quick check.
$options = [];
foreach (($check['options'] ?? []) as $idx => $opt) {
    // FIX-OPT-CAPS (v1.2.53): Capitalise first letter of every option for consistency.
    $options[] = ['index' => (int) $idx, 'id' => 'opt_' . (int) $idx, 'label' => ucfirst((string) $opt)];
}
$prompt = trim((string) ($check['prompt'] ?? ''));
$state = $completion->state ?? 'notstarted';
$attempts = (int) ($completion->attempts_count ?? 0);
$data['teacherreview'] = null;
$data['form'] = null;
$data['completed'] = false;
if ($teacherview) {
    // Teacher review: the check question read-only with the correct answer marked.
    // v1.2.18 FIX-QRL-EXPLAIN: the generator writes 'correct_index' ('correct' on old modules).
    $correctindex = isset($check['correct_index'])
        ? (int) $check['correct_index']
        : (isset($check['correct']) ? (int) $check['correct'] : -1);
    foreach ($options as $i => $opt) {
        $options[$i]['correct'] = $opt['index'] === $correctindex;
    }
    if ($state === 'complete') {
        $alert = ['class' => 'alert-success',
            'text' => get_string('teacherreview_studentcomplete', 'local_aiquizremedial', $attempts)];
    } else if ($state === 'inprogress') {
        $alert = ['class' => 'alert-warning',
            'text' => get_string('teacherreview_studentinprogress', 'local_aiquizremedial', $attempts)];
    } else {
        $alert = ['class' => 'alert-info', 'text' => get_string('teacherreview_studentnotstarted', 'local_aiquizremedial')];
    }
    $data['teacherreview'] = ['prompt' => $prompt, 'options' => $options, 'alert' => $alert];
} else if ($state !== 'complete') {
    $data['form'] = [
        'action' => (new moodle_url('/local/aiquizremedial/submit.php'))->out(false),
        'moduleid' => $moduleid,
        'sesskey' => sesskey(),
        'transfer' => !empty($lessondata),
        'prompt' => $prompt !== '' ? $prompt : get_string('chooseananswer', 'local_aiquizremedial'),
        'options' => $options,
    ];
} else {
    $data['completed'] = true;
}

$data['status'] = get_string('state_' . $state, 'local_aiquizremedial');
$data['attempts'] = $attempts;

if ($hastranslations) {
    $PAGE->requires->js_call_amd('local_aiquizremedial/lesson', 'init', [$audiomap, $autoplayenabled]);
}
if ($autoplayenabled && $hasaudio) {
    $PAGE->requires->js_call_amd('local_aiquizremedial/lesson', 'autoplay', ['aiqr-audio-main']);
}

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_aiquizremedial/view', $data);
echo $OUTPUT->footer();
