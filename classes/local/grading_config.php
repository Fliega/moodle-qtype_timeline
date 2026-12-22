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
 * Grading rules of one question, stored as JSON in qtype_timeline_options.gradingconfig.
 *
 * Missing keys fall back to the site defaults from the plugin settings, so
 * questions keep working when new rules are added in later versions.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class grading_config {
    /** @var string[] Keys of the boolean rules. */
    private const BOOLEANS = ['orderfallback', 'transitive'];

    /** @var string Duration cards: start and end scored separately and averaged. */
    public const INTERVAL_ENDS = 'ends';

    /** @var string Duration cards: overlap of the placed and the right period (intersection over union). */
    public const INTERVAL_OVERLAP = 'overlap';

    /** @var array<string, string[]> Keys of the rules that pick one of several names, with the allowed names. */
    private const CHOICES = ['intervalscoring' => [self::INTERVAL_ENDS, self::INTERVAL_OVERLAP]];

    /** @var string[] Keys of the scoring strategy names, kept as stored even when unknown. */
    private const NAMES = ['axisscoring', 'graphscoring'];

    /** @var string[] Keys of the numeric rules that must stay between 0 and 1. */
    private const FRACTIONS = ['lanemultiplier', 'ordercredit', 'labelmultiplier', 'transitivecredit', 'distractorpenalty'];

    /**
     * Constructor.
     *
     * @param float $falloff Margin (axis units) over which credit decays to zero outside the tolerance.
     * @param float $lanemultiplier Credit multiplier for the right position in the wrong lane.
     * @param bool $orderfallback Whether a correctly ordered card earns at least $ordercredit.
     * @param float $ordercredit Credit for correct relative order.
     * @param float $labelmultiplier Credit for a right arrow with the wrong label.
     * @param bool $transitive Whether shortcut arrows (A to C instead of A to B to C) earn credit.
     * @param float $transitivecredit Credit for a shortcut arrow.
     * @param float $distractorpenalty Deduction for each distractor placed on the canvas.
     * @param string $intervalscoring How duration cards are scored, one of the INTERVAL_ constants.
     * @param string $axisscoring Name of the axis scoring strategy, see {@see \qtype_timeline\grading\scoring}.
     * @param string $graphscoring Name of the arrow scoring strategy, see {@see \qtype_timeline\grading\scoring}.
     */
    public function __construct(
        /** @var float Margin (axis units) over which credit decays to zero outside the tolerance. */
        public readonly float $falloff = 0.0,
        /** @var float Credit multiplier for the right position in the wrong lane. */
        public readonly float $lanemultiplier = 0.5,
        /** @var bool Whether a correctly ordered card earns at least $ordercredit. */
        public readonly bool $orderfallback = false,
        /** @var float Credit for correct relative order. */
        public readonly float $ordercredit = 0.4,
        /** @var float Credit for a right arrow with the wrong label. */
        public readonly float $labelmultiplier = 0.5,
        /** @var bool Whether shortcut arrows (A to C instead of A to B to C) earn credit. */
        public readonly bool $transitive = false,
        /** @var float Credit for a shortcut arrow. */
        public readonly float $transitivecredit = 0.5,
        /** @var float Deduction for each distractor placed on the canvas. */
        public readonly float $distractorpenalty = 0.25,
        /** @var string How duration cards are scored, one of the INTERVAL_ constants. */
        public readonly string $intervalscoring = self::INTERVAL_ENDS,
        /** @var string Name of the axis scoring strategy. */
        public readonly string $axisscoring = 'standard',
        /** @var string Name of the arrow scoring strategy. */
        public readonly string $graphscoring = 'standard',
    ) {
    }

    /**
     * Site defaults from the admin settings.
     *
     * @return self
     */
    public static function defaults(): self {
        $config = get_config('qtype_timeline');
        $get = fn(string $name, float $default): float => isset($config->$name) && is_numeric($config->$name)
            ? max(0.0, min(1.0, (float)$config->$name)) : $default;
        return new self(
            0.0,
            $get('lanemultiplier', 0.5),
            false,
            $get('ordercredit', 0.4),
            $get('labelmultiplier', 0.5),
            false,
            $get('transitivecredit', 0.5),
            $get('distractorpenalty', 0.25),
            self::INTERVAL_ENDS,
            'standard',
            'standard',
        );
    }

    /**
     * Reads the JSON stored with a question.
     *
     * @param string|null $json Stored JSON (may be empty or damaged).
     * @return self
     */
    public static function from_json(?string $json): self {
        $data = $json ? json_decode($json, true) : null;
        return self::from_array(is_array($data) ? $data : []);
    }

    /**
     * Builds the rules from an array, filling gaps from the site defaults.
     *
     * @param array $data Rule values.
     * @return self
     */
    public static function from_array(array $data): self {
        $defaults = self::defaults()->to_array();
        $values = [];
        foreach ($defaults as $key => $default) {
            $value = $data[$key] ?? $default;
            if (in_array($key, self::NAMES, true)) {
                $name = is_scalar($value) ? (string)preg_replace('/[^a-z0-9_]/', '', strtolower((string)$value)) : '';
                $name = substr($name, 0, 40);
                $values[$key] = $name === '' ? $default : $name;
            } else if (isset(self::CHOICES[$key])) {
                $values[$key] = in_array($value, self::CHOICES[$key], true) ? $value : $default;
            } else if (in_array($key, self::BOOLEANS, true)) {
                $values[$key] = (bool)$value;
            } else if (in_array($key, self::FRACTIONS, true)) {
                $values[$key] = is_numeric($value) ? max(0.0, min(1.0, (float)$value)) : (float)$default;
            } else {
                $values[$key] = is_numeric($value) ? max(0.0, (float)$value) : (float)$default;
            }
        }
        return new self(...$values);
    }

    /**
     * The rules as an array (same keys as the constructor parameters).
     *
     * @return array
     */
    public function to_array(): array {
        return get_object_vars($this);
    }

    /**
     * The rules as JSON for storage.
     *
     * @return string
     */
    public function to_json(): string {
        return json_encode($this->to_array());
    }
}
