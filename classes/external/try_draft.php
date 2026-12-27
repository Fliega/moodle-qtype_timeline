<?php
// This file is part of Moodle - https://moodle.org/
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

namespace qtype_timeline\external;

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use qtype_timeline\grading\card_result;
use qtype_timeline\grading\edge_result;
use qtype_timeline\local\card;
use qtype_timeline\local\draft;
use qtype_timeline\local\plain_text;
use qtype_timeline\local\review_data;

/**
 * Grades an answer to the question on the editing form, so the author can try it before saving.
 *
 * Stores nothing: no question, no attempt and no files.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class try_draft extends external_api {
    /** @var array<string, string> Badge class of each card and arrow status. */
    private const BADGES = [
        card_result::CORRECT => 'text-bg-success', card_result::DISTRACTOR_OK => 'text-bg-success',
        card_result::NEAR => 'text-bg-warning', card_result::ORDERED => 'text-bg-warning',
        edge_result::WRONG_LABEL => 'text-bg-warning', edge_result::TRANSITIVE => 'text-bg-warning',
        'placed' => 'text-bg-success',
    ];

    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'Context of the question bank'),
            'formdata' => new external_value(PARAM_RAW, 'Form fields as a JSON object of name and value'),
            'response' => new external_value(PARAM_RAW, 'Answer in the format of the answer field of an attempt'),
        ]);
    }

    /**
     * Grades the answer.
     *
     * @param int $contextid Context of the question bank.
     * @param string $formdata Form fields as JSON.
     * @param string $response Answer as JSON.
     * @return array
     */
    public static function execute(int $contextid, string $formdata, string $response): array {
        $params = self::validate_parameters(
            self::execute_parameters(),
            ['contextid' => $contextid, 'formdata' => $formdata, 'response' => $response]
        );
        $context = \context::instance_by_id($params['contextid']);
        self::validate_context($context);
        draft::require_can_author($context);

        $draft = draft::from_json($params['formdata']);
        $problem = $draft->blocking_problem();
        $result = ['ok' => $problem === null, 'message' => (string)$problem, 'fraction' => 0.0, 'scoretext' => '',
            'penaltytext' => '', 'cards' => [], 'edges' => [], 'missed' => [], 'review' => '{}'];
        if ($problem !== null) {
            return $result;
        }
        $question = $draft->question($context);
        $answer = $question->parse_response(['answer' => $params['response']]);
        $grade = $question->grade_response_object($answer);
        $format = fn(string $text): string => plain_text::format($text, ['context' => $context]);
        $review = review_data::build(
            $question,
            $answer,
            ['correctness' => true, 'rightanswer' => true, 'feedback' => true],
            fn(card $card): string => trim(html_to_text($card->feedback, 0, false)),
            $format
        );
        $result['fraction'] = $grade->fraction;
        $result['scoretext'] = self::percent($grade->fraction);
        if ($grade->placeddistractors) {
            $result['penaltytext'] = get_string(
                'trypenalty',
                'qtype_timeline',
                ['count' => $grade->placeddistractors, 'penalty' => self::percent($grade->penalty)]
            );
        }
        $rows = array_keys($draft->records->nodes);
        foreach ($question->cards as $number => $card) {
            $info = $review['cards']->$number ?? [];
            $status = $info['status'] ?? card_result::UNPLACED;
            $score = $grade->axis?->cards[$number]?->score;
            $result['cards'][] = [
                'number' => $rows[$number - 1],
                'title' => $format($card->title),
                'status' => $status,
                'statustext' => $info['statustext'] ?? '',
                'badgeclass' => self::BADGES[$status] ?? 'text-bg-danger',
                'scoretext' => $score === null || $card->isdistractor ? '' : self::percent($score),
                'deltatext' => $info['deltatext'] ?? '',
            ];
        }
        $describe = fn(int $from, int $to, string $label): string => $question->describe_edge($from, $to, $label);
        foreach ($grade->topology?->edges ?? [] as $edge) {
            $label = $question->relationtypes[$edge->label] ?? '';
            $result['edges'][] = [
                'text' => $describe($edge->from, $edge->to, $label),
                'status' => $edge->status,
                'statustext' => get_string('edgestatus' . $edge->status, 'qtype_timeline'),
                'badgeclass' => self::BADGES[$edge->status] ?? ($edge->status === edge_result::CORRECT
                    ? 'text-bg-success' : 'text-bg-danger'),
                'scoretext' => self::percent($edge->credit),
            ];
        }
        foreach ($grade->topology?->missed ?? [] as $link) {
            $result['missed'][] = ['text' => $describe($link->from, $link->to, $link->label)];
        }
        $result['review'] = json_encode($review);
        return $result;
    }

    /**
     * A fraction as a percentage.
     *
     * @param float $fraction Fraction.
     * @return string
     */
    private static function percent(float $fraction): string {
        return format_float(100 * $fraction, 0) . '%';
    }

    /**
     * Result.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'ok' => new external_value(PARAM_BOOL, 'Whether the question could be graded'),
            'message' => new external_value(PARAM_TEXT, 'What to fix first, when it could not'),
            'fraction' => new external_value(PARAM_FLOAT, 'Grade from 0 to 1'),
            'scoretext' => new external_value(PARAM_TEXT, 'Grade as a percentage'),
            'penaltytext' => new external_value(PARAM_TEXT, 'Deduction for distractors, empty for none'),
            'cards' => new external_multiple_structure(new external_single_structure([
                'number' => new external_value(PARAM_INT, 'Card number on the form'),
                'title' => new external_value(PARAM_RAW, 'Title, plain text'),
                'status' => new external_value(PARAM_ALPHA, 'Status code'),
                'statustext' => new external_value(PARAM_TEXT, 'Status'),
                'badgeclass' => new external_value(PARAM_NOTAGS, 'Badge class'),
                'scoretext' => new external_value(PARAM_TEXT, 'Credit for the card, empty for distractors'),
                'deltatext' => new external_value(PARAM_TEXT, 'How far the card is off, empty when on target'),
            ])),
            'edges' => new external_multiple_structure(new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'Arrow, plain text'),
                'status' => new external_value(PARAM_ALPHA, 'Status code'),
                'statustext' => new external_value(PARAM_TEXT, 'Status'),
                'badgeclass' => new external_value(PARAM_NOTAGS, 'Badge class'),
                'scoretext' => new external_value(PARAM_TEXT, 'Credit for the arrow'),
            ])),
            'missed' => new external_multiple_structure(new external_single_structure([
                'text' => new external_value(PARAM_RAW, 'Expected arrow that was not drawn, plain text'),
            ])),
            'review' => new external_value(PARAM_RAW, 'Review overlay data for the canvas as JSON'),
        ]);
    }
}
