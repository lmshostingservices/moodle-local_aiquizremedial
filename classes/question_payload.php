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

namespace local_aiquizremedial;

/**
 * Builds the AI request payload for a quiz question attempt.
 *
 * @package    local_aiquizremedial
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class question_payload {
    /**
     * Builds the payload for one question attempt.
     *
     * @param \stdClass $quiz Quiz record.
     * @param \stdClass $attempt Quiz attempt record.
     * @param \question_attempt $qa Question attempt.
     * @return array Payload sent to the AI service.
     */
    public static function build(\stdClass $quiz, \stdClass $attempt, \question_attempt $qa): array {
        $question = $qa->get_question();
        $qtext = $question->questiontext ?? '';
        $response = $qa->get_last_qt_data();
        $correct = self::try_get_correct_answer($question);

        // Resolve the student's actual answer text so the AI receives the option wording
        // (e.g. "Bat") rather than a bare index number (e.g. "1"). get_response_summary()
        // is the Moodle API that returns the human-readable version of the student's choice.
        $responsesummary = '';
        try {
            $responsesummary = (string) ($qa->get_response_summary() ?? '');
        } catch (\Throwable $e) {
            // Silently continue — answertext will be empty and the server fallback applies.
            unset($e);
        }
        if (!empty($responsesummary) && is_array($response)) {
            $response['answertext'] = $responsesummary;
        } else if (!empty($responsesummary)) {
            $response = ['answertext' => $responsesummary];
        }

        return [
            'quiz' => [
                'id'   => (int) $quiz->id,
                'name' => (string) $quiz->name,
            ],
            'attempt' => [
                'id'      => (int) $attempt->id,
                'attempt' => (int) $attempt->attempt,
            ],
            'question' => [
                'id'        => (int) $question->id,
                'qtype'     => $question->get_type_name(),
                'name'      => (string) ($question->name ?? ''),
                'text_html' => (string) $qtext,
            ],
            'student_response' => $response,
            'correct_answer'   => $correct,
            'fraction'         => $qa->get_fraction(),
        ];
    }

    /**
     * Returns the correct answer(s) of a question when they can be read.
     *
     * @param object $question Question definition.
     * @return array|null List of ['answer' => ..., 'feedback' => ...], or null when unknown.
     */
    private static function try_get_correct_answer($question) {
        if (property_exists($question, 'answers') && is_array($question->answers)) {
            $correct = [];
            foreach ($question->answers as $ans) {
                if (isset($ans->fraction) && (float) $ans->fraction >= 1.0) {
                    $correct[] = [
                        'answer'   => $ans->answer ?? null,
                        'feedback' => $ans->feedback ?? null,
                    ];
                }
            }
            if (!empty($correct)) {
                return $correct;
            }
        }

        if (method_exists($question, 'get_right_answer_summary')) {
            $summary = $question->get_right_answer_summary();
            if (!empty($summary)) {
                return [['answer' => $summary, 'feedback' => null]];
            }
        }

        return null;
    }
}
