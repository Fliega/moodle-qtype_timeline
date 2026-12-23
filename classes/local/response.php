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

namespace qtype_timeline\local;

/**
 * A student response: where each card was placed and which arrows were drawn.
 *
 * The response travels as one JSON string in the question attempt step
 * variable "answer":
 *
 *     {"p": {"1": {"x": 1789.5, "l": 2}, "3": {"x": 540, "x2": 630}, "4": {"x": 0.25, "y": 0.6}},
 *      "e": [[1, 4, 0], [4, 2, -1]]}
 *
 * In an attempt the browser numbers the cards by their place in the bank, see
 * {@see \qtype_timeline_question::parse_response()}.
 * "p" maps card numbers to positions ("x" axis value or free canvas x, "y"
 * free canvas y, "l" lane number, "x2" end of a duration card). A duration
 * card without "x2" (a response from before 1.2.0) ends where it starts.
 * "e" lists arrows as [from, to, label index]
 * with -1 for no label. Everything coming from the browser is untrusted, so
 * parsing drops anything that does not fit the question.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class response {
    /** @var int Largest accepted JSON payload in bytes. */
    public const MAX_LENGTH = 65536;

    /** @var array<int, array{x: float, y: ?float, lane: ?int, x2: ?float}> Placements keyed by card number. */
    private array $placements = [];

    /** @var array<string, array{from: int, to: int, label: int}> Arrows keyed by "from>to". */
    private array $edges = [];

    /**
     * Parses and sanitises a raw response.
     *
     * @param string|null $json Raw JSON from the browser or the attempt step.
     * @param int $numcards Number of cards in the question.
     * @param int $numlanes Number of lanes (0 when lanes are not used).
     * @param axis $axis Axis of the question.
     * @param int $numlabels Number of relationship labels.
     * @param bool $withedges Whether the mode allows arrows.
     * @param int[] $durations Numbers of the duration cards, the only ones that keep an end.
     * @param int[]|null $cardmap Current card number by the number in the response, for a response saved
     *     with another version of the question; cards missing from the map are dropped.
     * @return self
     */
    public static function parse(
        ?string $json,
        int $numcards,
        int $numlanes,
        axis $axis,
        int $numlabels,
        bool $withedges,
        array $durations = [],
        ?array $cardmap = null
    ): self {
        $response = new self();
        if ($json === null || $json === '' || strlen($json) > self::MAX_LENGTH) {
            return $response;
        }
        $data = json_decode($json, true, 6);
        if (!is_array($data)) {
            return $response;
        }
        if ($cardmap !== null) {
            $data = self::renumber($data, $cardmap);
        }
        foreach ((array)($data['p'] ?? []) as $number => $place) {
            $number = filter_var($number, FILTER_VALIDATE_INT);
            if ($number === false || $number < 1 || $number > $numcards || !is_array($place)) {
                continue;
            }
            if (!isset($place['x']) || !is_numeric($place['x'])) {
                continue;
            }
            $x = (float)$place['x'];
            $y = null;
            if ($axis->has_axis()) {
                $x = $axis->normalise($x);
            } else {
                $x = round(max(0.0, min(1.0, $x)), 5);
                $y = isset($place['y']) && is_numeric($place['y']) ? round(max(0.0, min(1.0, (float)$place['y'])), 5) : 0.5;
            }
            $lane = null;
            if ($numlanes > 0) {
                $lane = isset($place['l']) && is_numeric($place['l']) ? (int)$place['l'] : 1;
                $lane = max(1, min($numlanes, $lane));
            }
            $x2 = null;
            if ($axis->has_axis() && in_array($number, $durations, true)) {
                $x2 = isset($place['x2']) && is_numeric($place['x2']) ? $axis->normalise((float)$place['x2']) : $x;
                [$x, $x2] = [min($x, $x2), max($x, $x2)];
            }
            $response->placements[(int)$number] = ['x' => $x, 'y' => $y, 'lane' => $lane, 'x2' => $x2];
        }
        if ($withedges) {
            foreach ((array)($data['e'] ?? []) as $edge) {
                if (!is_array($edge) || count($edge) < 2) {
                    continue;
                }
                $edge = array_values($edge);
                $from = filter_var($edge[0], FILTER_VALIDATE_INT);
                $to = filter_var($edge[1], FILTER_VALIDATE_INT);
                $label = isset($edge[2]) ? filter_var($edge[2], FILTER_VALIDATE_INT) : -1;
                if ($from === false || $to === false || $from === $to) {
                    continue;
                }
                // Arrows may only connect cards that are on the canvas.
                if (!isset($response->placements[$from]) || !isset($response->placements[$to])) {
                    continue;
                }
                if ($label === false || $label < 0 || $label >= $numlabels) {
                    $label = -1;
                }
                $response->edges[$from . '>' . $to] = ['from' => $from, 'to' => $to, 'label' => $label];
            }
        }
        ksort($response->placements);
        ksort($response->edges, SORT_NATURAL);
        return $response;
    }

    /**
     * Moves the cards and arrows of decoded response data to other card numbers.
     *
     * @param array $data Decoded response data.
     * @param int[] $cardmap New card number by old card number.
     * @return array
     */
    private static function renumber(array $data, array $cardmap): array {
        $places = [];
        foreach ((array)($data['p'] ?? []) as $number => $place) {
            $number = filter_var($number, FILTER_VALIDATE_INT);
            if ($number !== false && isset($cardmap[$number])) {
                $places[$cardmap[$number]] = $place;
            }
        }
        $edges = [];
        foreach ((array)($data['e'] ?? []) as $edge) {
            $edge = is_array($edge) ? array_values($edge) : [];
            $from = filter_var($edge[0] ?? null, FILTER_VALIDATE_INT);
            $to = filter_var($edge[1] ?? null, FILTER_VALIDATE_INT);
            if ($from !== false && $to !== false && isset($cardmap[$from], $cardmap[$to])) {
                $edges[] = [$cardmap[$from], $cardmap[$to], $edge[2] ?? -1];
            }
        }
        return ['p' => $places, 'e' => $edges];
    }

    /**
     * A copy with other card numbers. Cards missing from the map are dropped.
     *
     * @param int[] $cardmap New card number by current card number.
     * @return self
     */
    public function renumbered(array $cardmap): self {
        $placements = [];
        foreach ($this->placements as $number => $place) {
            if (isset($cardmap[$number])) {
                $placements[$cardmap[$number]] = $place;
            }
        }
        $edges = [];
        foreach ($this->edges as $edge) {
            if (isset($cardmap[$edge['from']], $cardmap[$edge['to']])) {
                $edges[] = ['from' => $cardmap[$edge['from']], 'to' => $cardmap[$edge['to']], 'label' => $edge['label']];
            }
        }
        return self::from_parts($placements, $edges);
    }

    /**
     * Builds a response from known values (correct responses, tests).
     *
     * @param array $placements Card number => ['x' => float, 'y' => ?float, 'lane' => ?int, 'x2' => ?float].
     * @param array $edges List of ['from' => int, 'to' => int, 'label' => int].
     * @return self
     */
    public static function from_parts(array $placements, array $edges = []): self {
        $response = new self();
        foreach ($placements as $number => $place) {
            $response->placements[(int)$number] = [
                'x' => (float)$place['x'],
                'y' => isset($place['y']) ? (float)$place['y'] : null,
                'lane' => isset($place['lane']) ? (int)$place['lane'] : null,
                'x2' => isset($place['x2']) ? (float)$place['x2'] : null,
            ];
        }
        foreach ($edges as $edge) {
            $response->edges[$edge['from'] . '>' . $edge['to']] = [
                'from' => (int)$edge['from'],
                'to' => (int)$edge['to'],
                'label' => (int)($edge['label'] ?? -1),
            ];
        }
        ksort($response->placements);
        ksort($response->edges, SORT_NATURAL);
        return $response;
    }

    /**
     * Canonical JSON, identical for identical responses.
     *
     * @return string
     */
    public function to_json(): string {
        if ($this->is_empty()) {
            return '';
        }
        $places = [];
        foreach ($this->placements as $number => $place) {
            $item = ['x' => $place['x']];
            if ($place['y'] !== null) {
                $item['y'] = $place['y'];
            }
            if ($place['lane'] !== null) {
                $item['l'] = $place['lane'];
            }
            if ($place['x2'] !== null) {
                $item['x2'] = $place['x2'];
            }
            $places[(string)$number] = $item;
        }
        $edges = [];
        foreach ($this->edges as $edge) {
            $edges[] = [$edge['from'], $edge['to'], $edge['label']];
        }
        return json_encode(['p' => (object)$places, 'e' => $edges], JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * Whether nothing was placed and nothing drawn.
     *
     * @return bool
     */
    public function is_empty(): bool {
        return !$this->placements && !$this->edges;
    }

    /**
     * Placements keyed by card number.
     *
     * @return array<int, array{x: float, y: ?float, lane: ?int, x2: ?float}>
     */
    public function get_placements(): array {
        return $this->placements;
    }

    /**
     * Placement of one card.
     *
     * @param int $number Card number.
     * @return array{x: float, y: ?float, lane: ?int, x2: ?float}|null Null when the card is in the bank.
     */
    public function get_placement(int $number): ?array {
        return $this->placements[$number] ?? null;
    }

    /**
     * Arrows keyed by "from>to".
     *
     * @return array<string, array{from: int, to: int, label: int}>
     */
    public function get_edges(): array {
        return $this->edges;
    }

    /**
     * A copy keeping only some cards and arrows (used by "clear incorrect responses").
     *
     * @param int[] $cards Card numbers to keep.
     * @param string[] $edgekeys Arrow keys to keep.
     * @return self
     */
    public function filtered(array $cards, array $edgekeys): self {
        $copy = new self();
        $copy->placements = array_intersect_key($this->placements, array_flip($cards));
        foreach (array_intersect_key($this->edges, array_flip($edgekeys)) as $key => $edge) {
            if (isset($copy->placements[$edge['from']], $copy->placements[$edge['to']])) {
                $copy->edges[$key] = $edge;
            }
        }
        return $copy;
    }
}
