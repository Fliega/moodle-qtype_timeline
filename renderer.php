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

/**
 * Renderer for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use qtype_timeline\grading\card_result;
use qtype_timeline\grading\edge_result;
use qtype_timeline\grading\grade_result;
use qtype_timeline\local\axis;
use qtype_timeline\local\card;
use qtype_timeline\local\mode;
use qtype_timeline\local\response;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/rendererbase.php');

/**
 * Generates the output for timeline questions.
 *
 * The canvas itself is drawn by amd/src/student_timeline.js from a JSON
 * configuration. Everything shown in colour on the canvas is also given as
 * text (card status lines, arrow list and the feedback list below), so
 * nothing depends on colour or JavaScript alone.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_timeline_renderer extends qtype_with_combined_feedback_renderer {
    #[\Override]
    public function formulation_and_controls(question_attempt $qa, question_display_options $options) {
        /** @var qtype_timeline_question $question */
        $question = $qa->get_question();
        $output = html_writer::tag('div', $question->format_questiontext($qa), ['class' => 'qtext']);

        if ($question->incompatible) {
            return $output . $this->output->notification(get_string('incompatibledata', 'qtype_timeline'), 'warning', false);
        }

        $response = $question->parse_response($qa->get_last_qt_data());
        $uniqid = 'qtype_timeline-' . preg_replace('/[^a-z0-9_-]/i', '_', $qa->get_qt_field_name('answer'));
        $config = $this->build_config($qa, $question, $response, $options);
        $context = [
            'uniqid' => $uniqid,
            'config' => json_encode($config, JSON_PRESERVE_ZERO_FRACTION | JSON_UNESCAPED_UNICODE),
            'fieldname' => $options->readonly ? '' : $qa->get_qt_field_name('answer'),
            'value' => $response->to_json(),
            'hasedges' => mode::has_edges($question->timelinemode),
            'hasperiods' => (bool)$question->get_duration_cards(),
            'editable' => !$options->readonly,
            'author' => false,
            'banklabel' => get_string($options->readonly ? 'banklabelreview' : 'banklabel', 'qtype_timeline'),
            'summary' => $question->summarise_response_object($response) ?? get_string('noresponse', 'qtype_timeline'),
        ];
        $output .= $this->render_from_template('qtype_timeline/canvas', $context);
        $this->page->requires->js_call_amd('qtype_timeline/student_timeline', 'init', [$uniqid]);

        if ($qa->get_state() == question_state::$invalid) {
            $output .= html_writer::nonempty_tag(
                'div',
                $question->get_validation_error($qa->get_last_qt_data()),
                ['class' => 'validationerror']
            );
        }
        return $output;
    }

    /**
     * Builds the JSON configuration for the canvas.
     *
     * @param question_attempt $qa Attempt.
     * @param qtype_timeline_question $question Question.
     * @param response $response Current response.
     * @param question_display_options $options Display options.
     * @return array
     */
    protected function build_config(
        question_attempt $qa,
        qtype_timeline_question $question,
        response $response,
        question_display_options $options
    ): array {
        $context = $options->context;
        $cards = [];
        foreach ($question->get_card_order() as $number) {
            $card = $question->cards[$number];
            $html = $card->content === '' ? '' : $question->format_text(
                $card->content,
                $card->contentformat,
                $qa,
                'qtype_timeline',
                'nodecontent',
                $card->id
            );
            $cards[] = [
                'number' => $number,
                'title' => format_string($card->title, true, ['context' => $context, 'escape' => false]),
                'html' => $html,
                'duration' => $question->axis->has_axis() && $card->is_duration(),
            ];
        }
        $lanes = [];
        if (mode::has_lanes($question->timelinemode)) {
            foreach ($question->lanes as $number => $lane) {
                $lanes[] = [
                    'number' => $number,
                    'label' => format_string($lane->label, true, ['context' => $context, 'escape' => false]),
                    'color' => $lane->colorhex,
                ];
            }
        }
        $labels = array_map(
            fn($label) => format_string($label, true, ['context' => $context, 'escape' => false]),
            $question->relationtypes
        );
        $data = json_decode($response->to_json() ?: '{"p":{},"e":[]}', true);
        $config = [
            'mode' => $question->timelinemode,
            'orientation' => $question->orientation,
            'axis' => $question->axis->export_for_js(),
            'lanes' => $lanes,
            'labels' => $labels,
            'cards' => $cards,
            'response' => $data,
            'readonly' => (bool)$options->readonly,
        ];
        if ($options->readonly && ($options->correctness || $options->rightanswer || $options->feedback)) {
            $config['review'] = $this->build_review($qa, $question, $response, $options);
        }
        return $config;
    }

    /**
     * Review overlay data: statuses, ghosts, deltas, missed arrows and feedback.
     *
     * @param question_attempt $qa Attempt.
     * @param qtype_timeline_question $question Question.
     * @param response $response Response.
     * @param question_display_options $options Display options.
     * @return array
     */
    protected function build_review(
        question_attempt $qa,
        qtype_timeline_question $question,
        response $response,
        question_display_options $options
    ): array {
        $result = $question->grade_response_object($response);
        $review = ['cards' => new stdClass(), 'edges' => new stdClass(), 'missed' => []];
        $cards = [];
        foreach ($question->cards as $number => $card) {
            $info = [];
            $cardresult = $result->axis?->cards[$number] ?? null;
            $placed = (bool)$response->get_placement($number);
            $status = $cardresult?->status ?? ($card->isdistractor
                ? ($placed ? card_result::DISTRACTOR_PLACED : card_result::DISTRACTOR_OK)
                : ($placed ? 'placed' : card_result::UNPLACED));
            if ($options->correctness) {
                $info['status'] = $status;
                $info['lanecorrect'] = $cardresult?->lanecorrect;
                $info['statustext'] = $this->status_text($question, $status, $cardresult);
            }
            if ($options->rightanswer && $question->axis->has_axis() && !$card->isdistractor && $card->target !== null) {
                $info['target'] = $question->axis->grading_target($card->target, $card->tolerance);
                if ($card->is_duration()) {
                    $info['targetend'] = $question->axis->grading_target($card->targetend, $card->endtolerance);
                }
                $info['targetlane'] = mode::has_lanes($question->timelinemode) && $question->lanes ? ($card->lane ?? 1) : null;
                if ($status !== card_result::CORRECT) {
                    $info['deltatext'] = $this->delta_text($question, $cardresult);
                }
            }
            if ($options->feedback && $card->feedback !== '') {
                $info['feedback'] = $this->plain($question->format_text(
                    $card->feedback,
                    $card->feedbackformat,
                    $qa,
                    'qtype_timeline',
                    'nodefeedback',
                    $card->id
                ));
            }
            if ($info) {
                $cards[$number] = $info;
            }
        }
        $review['cards'] = (object)$cards;

        if ($result->topology) {
            $links = [];
            foreach ($question->links as $link) {
                $links[$link->key()] = $link;
            }
            $edges = [];
            foreach ($result->topology->edges as $edge) {
                $info = [];
                if ($options->correctness) {
                    $info['status'] = $edge->status;
                    $info['statustext'] = get_string('edgestatus' . $edge->status, 'qtype_timeline');
                }
                if ($options->feedback && isset($links[$edge->key()]) && $links[$edge->key()]->feedback !== '') {
                    $info['feedback'] = format_string(
                        $links[$edge->key()]->feedback,
                        true,
                        ['context' => $options->context, 'escape' => false]
                    );
                }
                $edges[$edge->key()] = $info;
            }
            $review['edges'] = (object)$edges;
            if ($options->rightanswer) {
                foreach ($result->topology->missed as $link) {
                    $review['missed'][] = [
                        'from' => $link->from,
                        'to' => $link->to,
                        'label' => format_string($link->label, true, ['context' => $options->context, 'escape' => false]),
                        'feedback' => $options->feedback ? format_string(
                            $link->feedback,
                            true,
                            ['context' => $options->context, 'escape' => false]
                        ) : '',
                    ];
                }
            }
        }
        return $review;
    }

    /**
     * Human-readable status of a card.
     *
     * @param qtype_timeline_question $question Question.
     * @param string $status Status code.
     * @param card_result|null $result Card result.
     * @return string
     */
    protected function status_text(qtype_timeline_question $question, string $status, ?card_result $result): string {
        $text = get_string('status' . $status, 'qtype_timeline');
        if ($result && $result->lanecorrect === false) {
            $text .= ' · ' . get_string('statuswronglane', 'qtype_timeline');
        }
        return $text;
    }

    /**
     * How far a misplaced card is off: one delta, or the deltas of the start and the end of a period.
     *
     * @param qtype_timeline_question $question Question.
     * @param card_result|null $result Card result.
     * @return string Empty when there is nothing to say.
     */
    protected function delta_text(qtype_timeline_question $question, ?card_result $result): string {
        if (!$result || $result->delta === null) {
            return '';
        }
        $axis = $question->axis;
        if ($result->enddelta === null) {
            return get_string('offby', 'qtype_timeline', $axis->format_delta($result->delta));
        }
        $text = fn(float $delta): string => abs($delta) < axis::EPSILON
            ? get_string('ontarget', 'qtype_timeline') : $axis->format_delta($delta);
        return get_string('offbyperiod', 'qtype_timeline', ['start' => $text($result->delta), 'end' => $text($result->enddelta)]);
    }

    /**
     * HTML to plain text for the canvas tooltips.
     *
     * @param string $html HTML.
     * @return string
     */
    protected function plain(string $html): string {
        return trim(html_to_text($html, 0, false));
    }

    #[\Override]
    public function specific_feedback(question_attempt $qa) {
        /** @var qtype_timeline_question $question */
        $question = $qa->get_question();
        if ($question->incompatible) {
            return '';
        }
        $response = $question->parse_response($qa->get_last_qt_data());
        if ($response->is_empty()) {
            return $this->combined_feedback($qa);
        }
        $result = $question->grade_response_object($response);
        $items = [];
        foreach ($question->cards as $number => $card) {
            $cardresult = $result->axis?->cards[$number] ?? null;
            $placed = (bool)$response->get_placement($number);
            if ($card->isdistractor) {
                if (!$placed) {
                    continue;
                }
                $status = card_result::DISTRACTOR_PLACED;
            } else {
                $status = $cardresult?->status ?? ($placed ? 'placed' : card_result::UNPLACED);
            }
            $detail = $status === card_result::CORRECT ? '' : $this->delta_text($question, $cardresult);
            $state = $status === 'placed' ? 'correct' : $this->state_for_status($status, $cardresult);
            $items[] = [
                'title' => format_string($card->title, true, ['context' => context::instance_by_id($question->contextid)]),
                'status' => $this->status_text($question, $status, $cardresult),
                'badgeclass' => $this->badge_class($state),
                'detail' => $detail,
                'feedback' => $card->feedback === '' ? '' : $question->format_text(
                    $card->feedback,
                    $card->feedbackformat,
                    $qa,
                    'qtype_timeline',
                    'nodefeedback',
                    $card->id
                ),
            ];
        }
        $edgeitems = [];
        if ($result->topology) {
            $links = [];
            foreach ($question->links as $link) {
                $links[$link->key()] = $link;
            }
            foreach ($result->topology->edges as $edge) {
                $state = $edge->status === edge_result::CORRECT ? 'correct'
                    : ($edge->status === edge_result::INCORRECT ? 'incorrect' : 'partial');
                $link = $links[$edge->key()] ?? null;
                $edgeitems[] = [
                    'title' => s($question->describe_edge($edge->from, $edge->to, $edge->label)),
                    'status' => get_string('edgestatus' . $edge->status, 'qtype_timeline'),
                    'badgeclass' => $this->badge_class($state),
                    'detail' => '',
                    'feedback' => $link && $link->feedback !== '' ? s($link->feedback) : '',
                ];
            }
        }
        $data = [
            'hascards' => !empty($items),
            'cards' => $items,
            'hasedges' => (bool)$result->topology,
            'edges' => $edgeitems,
            'edgesummary' => $result->topology ? get_string('edgesummary', 'qtype_timeline', [
                'found' => count(array_filter($result->topology->edges, fn($e) => $e->status === edge_result::CORRECT)),
                'expected' => count($question->links),
            ]) : '',
            'penalty' => $result->placeddistractors ? get_string('distractorpenaltyapplied', 'qtype_timeline', [
                'count' => $result->placeddistractors,
                'penalty' => format_float(100 * $result->penalty, 0) . '%',
            ]) : '',
        ];
        return $this->render_from_template('qtype_timeline/review_summary', $data) . $this->combined_feedback($qa);
    }

    /**
     * Colour state for a card status.
     *
     * @param string $status Status.
     * @param card_result|null $result Result.
     * @return string correct, partial or incorrect.
     */
    protected function state_for_status(string $status, ?card_result $result): string {
        if ($status === card_result::CORRECT) {
            return $result && $result->lanecorrect === false ? 'partial' : 'correct';
        }
        if (in_array($status, [card_result::NEAR, card_result::ORDERED], true)) {
            return 'partial';
        }
        return 'incorrect';
    }

    /**
     * Bootstrap 5 badge class for a state.
     *
     * @param string $state State.
     * @return string
     */
    protected function badge_class(string $state): string {
        return ['correct' => 'text-bg-success', 'partial' => 'text-bg-warning'][$state] ?? 'text-bg-danger';
    }

    /**
     * Text for the right place of a card, with its tolerance, such as "08:00 to 09:30 (± 15 min)".
     *
     * @param qtype_timeline_question $question Question.
     * @param card $card Card with a target.
     * @return string Escaped text.
     */
    protected function right_place(qtype_timeline_question $question, card $card): string {
        $axis = $question->axis;
        $tolerance = fn(float $value): string => $value > 0
            ? ' ' . get_string('withtolerance', 'qtype_timeline', s(ltrim($axis->format_delta($value), '+'))) : '';
        $text = s($axis->format_value($axis->grading_target($card->target, $card->tolerance))) . $tolerance($card->tolerance);
        if (!$card->is_duration()) {
            return $text;
        }
        $end = s($axis->format_value($axis->grading_target($card->targetend, $card->endtolerance)))
            . $tolerance($card->endtolerance);
        return get_string('period', 'qtype_timeline', ['start' => $text, 'end' => $end]);
    }

    #[\Override]
    public function correct_response(question_attempt $qa) {
        /** @var qtype_timeline_question $question */
        $question = $qa->get_question();
        if ($question->incompatible) {
            return '';
        }
        $context = context::instance_by_id($question->contextid);
        $cards = [];
        $distractors = [];
        foreach ($question->cards as $card) {
            $title = format_string($card->title, true, ['context' => $context]);
            if ($card->isdistractor) {
                $distractors[] = ['text' => $title];
                continue;
            }
            $text = $title;
            if ($question->axis->has_axis() && $card->target !== null) {
                $text .= ': ' . $this->right_place($question, $card);
                if (mode::has_lanes($question->timelinemode) && $card->lane && isset($question->lanes[$card->lane])) {
                    $text .= ' (' . format_string($question->lanes[$card->lane]->label, true, ['context' => $context]) . ')';
                }
            }
            $cards[] = ['text' => $text];
        }
        $edges = [];
        if (mode::has_edges($question->timelinemode)) {
            foreach ($question->links as $link) {
                $edges[] = ['text' => s($question->describe_edge($link->from, $link->to, $link->label))];
            }
        }
        return $this->render_from_template('qtype_timeline/correct_response', [
            'showcards' => mode::has_axis($question->timelinemode) && !empty($cards),
            'cards' => $cards,
            'hasedges' => !empty($edges),
            'edges' => $edges,
            'hasdistractors' => !empty($distractors),
            'distractors' => $distractors,
        ]);
    }
}
