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
 * Timeline question definition: runtime state, response handling and grading dispatch.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

declare(strict_types=1);

use qtype_timeline\grading\edge_result;
use qtype_timeline\grading\grade_result;
use qtype_timeline\grading\grader;
use qtype_timeline\grading\response_classes;
use qtype_timeline\grading\scoring;
use qtype_timeline\local\axis;
use qtype_timeline\local\card;
use qtype_timeline\local\card_keys;
use qtype_timeline\local\grading_config;
use qtype_timeline\local\link;
use qtype_timeline\local\mode;
use qtype_timeline\local\orientation;
use qtype_timeline\local\response;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/question/type/questionbase.php');

/**
 * Represents a timeline question.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_timeline_question extends question_graded_automatically {
    /** @var string Timeline mode, see {@see mode}. */
    public string $timelinemode = mode::SCALE;

    /** @var axis Axis of the question. */
    public axis $axis;

    /** @var string Direction of the axis, see {@see orientation}. */
    public string $orientation = orientation::HORIZONTAL;

    /** @var grading_config Grading rules. */
    public grading_config $gradingconfig;

    /** @var card[] Cards keyed by number. */
    public array $cards = [];

    /** @var link[] Expected arrows. */
    public array $links = [];

    /** @var array<int, stdClass> Lanes keyed by number, each with label and colorhex. */
    public array $lanes = [];

    /** @var string[] Relationship labels offered for arrows. */
    public array $relationtypes = [];

    /** @var float Axis weight in hybrid mode. */
    public float $axisweight = 1.0;

    /** @var float Causal weight in hybrid mode. */
    public float $causalweight = 0.0;

    /** @var bool Whether the card bank is shuffled. */
    public bool $shufflecards = true;

    /** @var bool True when the stored data comes from an incompatible earlier build. */
    public bool $incompatible = false;

    /** @var string Feedback for any correct response. */
    public $correctfeedback;
    /** @var int Format of $correctfeedback. */
    public $correctfeedbackformat;
    /** @var string Feedback for any partially correct response. */
    public $partiallycorrectfeedback;
    /** @var int Format of $partiallycorrectfeedback. */
    public $partiallycorrectfeedbackformat;
    /** @var string Feedback for any incorrect response. */
    public $incorrectfeedback;
    /** @var int Format of $incorrectfeedback. */
    public $incorrectfeedbackformat;

    /** @var int[] Card numbers in the order shown in the bank for this attempt. */
    protected array $cardorder = [];

    /**
     * @var bool Whether every response of this attempt names the cards by their place in the bank. Attempts started
     *     before 2.0.1 may hold responses with the card numbers of the question itself.
     */
    protected bool $byposition = false;

    /** @var array<string, grade_result> Grading results cached per response for this request. */
    protected array $gradecache = [];

    /**
     * @var array<string, int[]> Card number maps of a regraded attempt, keyed by the numbering signature of the
     *     responses they apply to ('' for responses without one). Each maps old card numbers to current ones;
     *     the maps named p0, p1 ... start from the places in the bank instead.
     */
    protected array $cardmaps = [];

    #[\Override]
    public function start_attempt(question_attempt_step $step, $variant) {
        $order = array_keys($this->cards);
        if ($this->shufflecards) {
            shuffle($order);
        }
        $this->cardorder = $order;
        $this->byposition = true;
        $this->cardmaps = [];
        $step->set_qt_var('_order', implode(',', $order));
        $step->set_qt_var('_byposition', '1');
    }

    #[\Override]
    public function apply_attempt_state(question_attempt_step $step) {
        $this->cardorder = $this->decode_order((string)$step->get_qt_var('_order'));
        $this->byposition = (bool)$step->get_qt_var('_byposition');
        $this->cardmaps = self::decode_card_maps((string)$step->get_qt_var('_cardmap'));
    }

    /**
     * Reads a stored card order.
     *
     * @param string $stored Card numbers separated by commas.
     * @return int[]
     */
    protected function decode_order(string $stored): array {
        $order = array_filter(array_map('intval', explode(',', $stored)));
        // Keep only cards that exist and add any missing ones, so a damaged step never hides a card.
        $order = array_values(array_unique(array_intersect($order, array_keys($this->cards))));
        foreach (array_keys($this->cards) as $number) {
            if (!in_array($number, $order, true)) {
                $order[] = $number;
            }
        }
        return $order;
    }

    /**
     * Reads the card number maps stored in the first step of a regraded attempt.
     *
     * @param string $json Stored JSON.
     * @return array<string, int[]>
     */
    protected static function decode_card_maps(string $json): array {
        $data = $json === '' ? null : json_decode($json, true);
        $maps = [];
        foreach (is_array($data) ? $data : [] as $signature => $map) {
            if (!is_array($map)) {
                continue;
            }
            $maps[(string)$signature] = [];
            foreach ($map as $old => $new) {
                $maps[(string)$signature][(int)$old] = (int)$new;
            }
        }
        return $maps;
    }

    /**
     * Signature of the card numbering of this version, sent along with every response before 2.0.1.
     *
     * @return string
     */
    public function get_numbering(): string {
        return card_keys::signature(array_map(fn(card $card) => $card->key, $this->cards));
    }

    /**
     * Mark for responses that name the cards by their place in the bank of this attempt.
     *
     * The number of the card in the question would tell students the order in which the author entered the cards.
     * Regrading with changed cards also changes the places, so every such regrade starts a new mark.
     *
     * @return string p0, p1 ...
     */
    public function get_response_numbering(): string {
        return self::next_position_numbering($this->cardmaps);
    }

    /**
     * First mark of the form p0, p1 ... that has no card number map yet.
     *
     * @param array $maps Card number maps by mark.
     * @return string
     */
    protected static function next_position_numbering(array $maps): string {
        $next = 0;
        while (isset($maps['p' . $next])) {
            $next++;
        }
        return 'p' . $next;
    }

    /**
     * Card numbers by their place in the bank, counted from 1.
     *
     * @param int[] $order Card numbers in bank order.
     * @return int[]
     */
    protected static function by_place(array $order): array {
        $numbers = [];
        foreach (array_values($order) as $index => $number) {
            $numbers[$index + 1] = $number;
        }
        return $numbers;
    }

    /**
     * Places in the bank by card number: the only card numbers the browser gets to see.
     *
     * @return int[]
     */
    public function get_shown_numbers(): array {
        return array_flip(self::by_place($this->get_card_order()));
    }

    #[\Override]
    public function validate_can_regrade_with_other_version(question_definition $otherversion): ?string {
        $basemessage = parent::validate_can_regrade_with_other_version($otherversion);
        if ($basemessage) {
            return $basemessage;
        }
        // Cards may be added, removed or reordered: they are matched by key. A new mode changes what a response means.
        if ($otherversion->timelinemode !== $this->timelinemode) {
            return get_string('regradeissuemodechanged', 'qtype_timeline');
        }
        return null;
    }

    /**
     * Prepares an attempt at another version for regrading with this one.
     *
     * Core replays the later steps with their submitted data unchanged, so
     * the responses keep the card numbers of the version they were saved
     * with. The map from those numbers to the current ones goes into the
     * first step as "_cardmap", one map per numbering signature, and
     * {@see self::parse_response()} applies it. Responses saved from now on
     * carry the current mark and are not mapped. Cards that are gone
     * drop out of old responses; new cards start in the bank.
     *
     * @param question_attempt_step $oldstep First step of the attempt at the other version.
     * @param question_definition $oldquestion The other version.
     * @return array Data for the first step of the regraded attempt.
     */
    #[\Override]
    public function update_attempt_state_data_for_new_version(
        question_attempt_step $oldstep,
        question_definition $oldquestion
    ) {
        $data = parent::update_attempt_state_data_for_new_version($oldstep, $oldquestion);
        $step = card_keys::map(
            array_map(fn(card $card) => $card->key, $oldquestion->cards),
            array_map(fn(card $card) => $card->key, $this->cards)
        );
        // The places in the bank of the attempt so far, for the responses that name cards by their place.
        $oldplaces = self::by_place($oldquestion->decode_order((string)($data['_order'] ?? '')));
        $data['_order'] = implode(',', card_keys::compose($oldplaces, $step));

        $earlier = self::decode_card_maps((string)($data['_cardmap'] ?? ''));
        if (!$earlier && card_keys::is_identity($step, count($oldquestion->cards), count($this->cards))) {
            unset($data['_cardmap']);
            return $data;
        }
        $maps = [];
        foreach ($earlier as $signature => $map) {
            $maps[$signature] = card_keys::compose($map, $step);
        }
        $maps[$oldquestion->get_numbering()] = $step;
        // Responses without a signature were saved with the numbering the attempt started with.
        $maps[''] = $maps[''] ?? $step;
        $maps[self::next_position_numbering($earlier)] = card_keys::compose($oldplaces, $step);
        $data['_cardmap'] = json_encode(array_map(fn(array $map) => (object)$map, $maps));
        return $data;
    }

    /**
     * Card numbers in bank order for this attempt.
     *
     * @return int[]
     */
    public function get_card_order(): array {
        return $this->cardorder ?: array_keys($this->cards);
    }

    #[\Override]
    public function get_expected_data() {
        return ['answer' => PARAM_RAW, 'numbering' => PARAM_ALPHANUM];
    }

    /**
     * Parses the raw response into a sanitised response object.
     *
     * @param array $response Response data as from get_expected_data().
     * @return response
     */
    public function parse_response(array $response): response {
        return response::parse(
            isset($response['answer']) ? (string)$response['answer'] : null,
            count($this->cards),
            mode::has_lanes($this->timelinemode) ? count($this->lanes) : 0,
            $this->axis,
            count($this->relationtypes),
            mode::has_edges($this->timelinemode),
            $this->get_duration_cards(),
            $this->card_map_for($response),
        );
    }

    /**
     * The card number map a response needs, null when it uses the card numbers of this version.
     *
     * @param array $response Response data.
     * @return int[]|null
     */
    protected function card_map_for(array $response): ?array {
        $numbering = (string)($response['numbering'] ?? '');
        if ($this->byposition && !preg_match('/^p\d+$/', $numbering)) {
            // The mark comes from the browser: leaving it out must not open the way to the numbers of the question.
            $numbering = 'p0';
        }
        $places = self::by_place($this->get_card_order());
        if ($numbering === $this->get_response_numbering()) {
            return $places;
        }
        if ($numbering === $this->get_numbering()) {
            return null;
        }
        return $this->cardmaps[$numbering] ?? ($this->byposition ? $places : null);
    }

    /**
     * Response data for a response object, as the browser would send it.
     *
     * @param response $response Response.
     * @return array Empty for an empty response.
     */
    protected function response_data(response $response): array {
        $json = $response->renumbered($this->get_shown_numbers())->to_json();
        return $json === '' ? [] : ['answer' => $json, 'numbering' => $this->get_response_numbering()];
    }

    /**
     * Numbers of the cards that stand for a period.
     *
     * @return int[]
     */
    public function get_duration_cards(): array {
        if (!mode::has_axis($this->timelinemode)) {
            return [];
        }
        return array_keys(array_filter($this->cards, fn(card $card) => $card->is_duration()));
    }

    /**
     * Text for a placed value, or for a period such as "08:00 – 09:30".
     *
     * @param array $place Placement.
     * @return string
     */
    public function format_place(array $place): string {
        $text = $this->axis->format_value($place['x']);
        if (($place['x2'] ?? null) !== null) {
            $text = get_string('period', 'qtype_timeline', ['start' => $text, 'end' => $this->axis->format_value($place['x2'])]);
        }
        return $text;
    }

    /**
     * The correct response as a response object.
     *
     * @return response
     */
    public function get_correct_response_object(): response {
        $placements = [];
        $hasaxis = mode::has_axis($this->timelinemode);
        $uselanes = mode::has_lanes($this->timelinemode) && $this->lanes;
        $free = array_values(array_filter($this->cards, fn(card $c) => !$c->isdistractor));
        foreach ($free as $index => $card) {
            if ($hasaxis) {
                if ($card->target === null) {
                    continue;
                }
                $placements[$card->number] = [
                    'x' => $this->axis->answer_value($card->target, $card->tolerance),
                    'lane' => $uselanes ? ($card->lane ?? 1) : null,
                    'x2' => $card->is_duration() ? $this->axis->answer_value($card->targetend, $card->endtolerance) : null,
                ];
            } else {
                // Cards without an author layout are spread in a grid.
                $columns = max(1, (int)ceil(sqrt(count($free))));
                $placements[$card->number] = [
                    'x' => $card->layoutx ?? (($index % $columns) + 0.5) / $columns,
                    'y' => $card->layouty ?? (floor($index / $columns) + 0.5) / ceil(count($free) / $columns),
                ];
            }
        }
        $edges = [];
        if (mode::has_edges($this->timelinemode)) {
            foreach ($this->links as $link) {
                $index = $link->label === '' ? false : array_search($link->label, $this->relationtypes, true);
                $edges[] = ['from' => $link->from, 'to' => $link->to, 'label' => $index === false ? -1 : (int)$index];
            }
        }
        return response::from_parts($placements, $edges);
    }

    #[\Override]
    public function get_correct_response() {
        return $this->response_data($this->get_correct_response_object());
    }

    #[\Override]
    public function summarise_response(array $response) {
        return $this->summarise_response_object($this->parse_response($response));
    }

    /**
     * Plain text summary of a response, used in reports and the responses table.
     *
     * @param response $response Response.
     * @param bool $asshown List the cards in the order of the bank, for students during an attempt.
     * @return string|null
     */
    public function summarise_response_object(response $response, bool $asshown = false): ?string {
        if ($response->is_empty()) {
            return null;
        }
        $parts = [];
        foreach ($asshown ? $this->get_card_order() : array_keys($this->cards) as $number) {
            $place = $response->get_placement($number);
            if (!$place) {
                continue;
            }
            $title = $this->cards[$number]->title;
            if ($this->axis->has_axis()) {
                $text = $title . ': ' . $this->format_place($place);
                if ($place['lane'] !== null && isset($this->lanes[$place['lane']])) {
                    $text .= ' (' . $this->lanes[$place['lane']]->label . ')';
                }
            } else {
                $text = $title;
            }
            $parts[] = $text;
        }
        foreach ($asshown ? $this->sort_as_shown($response->get_edges()) : $response->get_edges() as $edge) {
            $parts[] = $this->describe_edge($edge['from'], $edge['to'], $edge['label']);
        }
        return implode('; ', $parts);
    }

    /**
     * Sorts arrows by the places of their cards in the bank.
     *
     * @param array $edges Arrows with from and to, as arrays or objects.
     * @return array List of the same arrows.
     */
    public function sort_as_shown(array $edges): array {
        $shown = $this->get_shown_numbers();
        $key = fn(array $edge): array => [$shown[$edge['from']] ?? 0, $shown[$edge['to']] ?? 0];
        usort($edges, fn($a, $b): int => $key((array)$a) <=> $key((array)$b));
        return $edges;
    }

    /**
     * Plain text description of an arrow, such as "Drought → Crop failure (Contributing factor)".
     *
     * @param int $from Cause card number.
     * @param int $to Effect card number.
     * @param int|string $label Label index, or label text.
     * @return string
     */
    public function describe_edge(int $from, int $to, int|string $label): string {
        $text = ($this->cards[$from]->title ?? '?') . ' → ' . ($this->cards[$to]->title ?? '?');
        $labeltext = is_int($label) ? ($this->relationtypes[$label] ?? '') : $label;
        return $labeltext === '' ? $text : $text . ' (' . $labeltext . ')';
    }

    #[\Override]
    public function get_right_answer_summary() {
        return $this->summarise_response_object($this->get_correct_response_object());
    }

    #[\Override]
    public function is_complete_response(array $response) {
        return !$this->incompatible && !$this->parse_response($response)->is_empty();
    }

    #[\Override]
    public function is_gradable_response(array $response) {
        return $this->is_complete_response($response);
    }

    #[\Override]
    public function get_validation_error(array $response) {
        if ($this->is_complete_response($response)) {
            return '';
        }
        return get_string('pleaseplacecards', 'qtype_timeline');
    }

    #[\Override]
    public function is_same_response(array $prevresponse, array $newresponse) {
        return $this->parse_response($prevresponse)->to_json() === $this->parse_response($newresponse)->to_json();
    }

    /**
     * Builds the grader for this question.
     *
     * @return grader
     */
    protected function get_grader(): grader {
        return new grader(
            $this->timelinemode,
            $this->axis,
            $this->gradingconfig,
            $this->cards,
            $this->links,
            $this->relationtypes,
            count($this->lanes),
            $this->axisweight,
            $this->causalweight
        );
    }

    /**
     * Grades a response and returns the detailed outcome.
     *
     * @param response $response Response.
     * @return grade_result
     */
    public function grade_response_object(response $response): grade_result {
        $key = $response->to_json();
        if (!isset($this->gradecache[$key])) {
            // The review page asks several times for the same response; cache the result per request.
            if (count($this->gradecache) > 20) {
                $this->gradecache = [];
            }
            $this->gradecache[$key] = $this->get_grader()->grade($response);
        }
        return $this->gradecache[$key];
    }

    #[\Override]
    public function grade_response(array $response) {
        if ($this->incompatible) {
            return [0, question_state::$gradedwrong];
        }
        $fraction = $this->grade_response_object($this->parse_response($response))->fraction;
        return [$fraction, question_state::graded_state_for_fraction($fraction)];
    }

    #[\Override]
    public function get_num_parts_right(array $response) {
        $result = $this->grade_response_object($this->parse_response($response));
        return $result->count_parts(count($this->links));
    }

    #[\Override]
    public function clear_wrong_from_response(array $response) {
        $parsed = $this->parse_response($response);
        $result = $this->grade_response_object($parsed);
        $keepcards = [];
        if ($result->axis) {
            foreach ($result->axis->cards as $number => $cardresult) {
                if ($cardresult->is_fully_correct() && $parsed->get_placement($number)) {
                    $keepcards[] = $number;
                }
            }
        } else {
            // Without an axis, positions are not graded: keep every non-distractor card.
            foreach ($parsed->get_placements() as $number => $place) {
                if (isset($this->cards[$number]) && !$this->cards[$number]->isdistractor) {
                    $keepcards[] = $number;
                }
            }
        }
        $keepedges = [];
        if ($result->topology) {
            foreach ($result->topology->edges as $edge) {
                if ($edge->status === edge_result::CORRECT) {
                    $keepedges[] = $edge->key();
                }
            }
        }
        return $this->response_data($parsed->filtered($keepcards, $keepedges));
    }

    #[\Override]
    public function classify_response(array $response) {
        $parsed = $this->parse_response($response);
        $result = $this->grade_response_object($parsed);
        $classified = [];
        foreach ($this->cards as $number => $card) {
            $cardresult = $result->axis?->cards[$number] ?? null;
            $class = response_classes::card_class($card, $cardresult, (bool)$parsed->get_placement($number));
            $fraction = $cardresult ? $cardresult->score : response_classes::card_classes($card, false)[$class] ?? 0.0;
            $classified[$number] = new question_classified_response(
                $class,
                get_string('class' . $class, 'qtype_timeline'),
                $fraction
            );
        }
        if ($result->topology) {
            foreach (response_classes::arrow_parts($this->links, $result->topology, $parsed) as $part => [$class, $fraction]) {
                $stringid = ($part === response_classes::EXTRA_PART ? 'classextra' : 'classarrow') . $class;
                $classified[$part] = new question_classified_response($class, get_string($stringid, 'qtype_timeline'), $fraction);
            }
        }
        return $classified;
    }

    /**
     * Names of the scoring strategies this question asks for that this site does not know.
     *
     * Such questions are graded with the default strategy.
     *
     * @return string[]
     */
    public function get_unknown_scoring(): array {
        return scoring::unknown($this->gradingconfig, $this->timelinemode);
    }

    /**
     * Whether the feedback names a card. An additional card that was left in the bank, where it belongs, is no news.
     *
     * @param int $number Number of the card.
     * @param response $response Response.
     * @param bool $correctness Whether the status of the cards is shown.
     * @return bool
     */
    public function lists_card(int $number, response $response, bool $correctness): bool {
        return !$response->is_empty()
            && (!$this->cards[$number]->isdistractor || $response->get_placement($number) || !$correctness);
    }

    #[\Override]
    public function check_file_access($qa, $options, $component, $filearea, $args, $forcedownload) {
        if ($component === 'qtype_timeline') {
            $ids = array_map(fn(card $card): int => (int)$card->id, $this->cards);
            $number = array_search((int)reset($args), $ids, true);
            return $number !== false && match ($filearea) {
                'nodecontent' => true,
                'nodefeedback' => $options->feedback
                    && $this->lists_card($number, $this->parse_response($qa->get_last_qt_data()), (bool)$options->correctness),
                default => false,
            };
        }
        if (
            $component === 'question' && in_array(
                $filearea,
                ['correctfeedback', 'partiallycorrectfeedback', 'incorrectfeedback'],
                true
            )
        ) {
            return $this->check_combined_feedback_file_access($qa, $options, $filearea, $args);
        }
        if ($component === 'question' && $filearea === 'hint') {
            return $this->check_hint_file_access($qa, $options, $args);
        }
        return parent::check_file_access($qa, $options, $component, $filearea, $args, $forcedownload);
    }
}
