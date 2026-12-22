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

namespace qtype_timeline\grading;

use qtype_timeline\local\axis;
use qtype_timeline\local\grading_config;
use qtype_timeline\local\mode;

/**
 * The scoring strategies a question can choose, by name.
 *
 * A question stores the names in its grading rules. A name this site does
 * not know (a question from a newer release, for example) is graded with the
 * default strategy, and teachers see a notice.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scoring {
    /** @var string Name of the default strategy, for the axis and for arrows. */
    public const DEFAULT = 'standard';

    /** @var array<string, class-string<axis_scoring>> Axis strategies by name. */
    private const AXIS = [
        self::DEFAULT => axis_grader::class,
        'allornothing' => axis_allornothing::class,
        'rank' => axis_rank::class,
    ];

    /** @var array<string, class-string<graph_scoring>> Arrow strategies by name. */
    private const GRAPH = [
        self::DEFAULT => topology_grader::class,
        'exact' => graph_exact::class,
    ];

    /**
     * Names of the axis strategies.
     *
     * @return string[]
     */
    public static function axis_names(): array {
        return array_keys(self::AXIS);
    }

    /**
     * Names of the arrow strategies.
     *
     * @return string[]
     */
    public static function graph_names(): array {
        return array_keys(self::GRAPH);
    }

    /**
     * The axis strategy of a name, the default one for an unknown name.
     *
     * @param string $name Strategy name.
     * @param axis $axis Axis of the question.
     * @param grading_config $config Grading rules.
     * @param bool $uselanes Whether lanes are graded.
     * @return axis_scoring
     */
    public static function axis(string $name, axis $axis, grading_config $config, bool $uselanes): axis_scoring {
        $class = self::AXIS[$name] ?? self::AXIS[self::DEFAULT];
        return new $class($axis, $config, $uselanes);
    }

    /**
     * The arrow strategy of a name, the default one for an unknown name.
     *
     * @param string $name Strategy name.
     * @param grading_config $config Grading rules.
     * @param string[] $labels Relationship labels by index.
     * @return graph_scoring
     */
    public static function graph(string $name, grading_config $config, array $labels): graph_scoring {
        $class = self::GRAPH[$name] ?? self::GRAPH[self::DEFAULT];
        return new $class($config, $labels);
    }

    /**
     * Strategy names of a question that this site does not know, for the mode's scoring layers.
     *
     * @param grading_config $config Grading rules.
     * @param string $mode Timeline mode.
     * @return string[]
     */
    public static function unknown(grading_config $config, string $mode): array {
        $names = [];
        if (mode::has_axis($mode) && !isset(self::AXIS[$config->axisscoring])) {
            $names[] = $config->axisscoring;
        }
        if (mode::has_edges($mode) && !isset(self::GRAPH[$config->graphscoring])) {
            $names[] = $config->graphscoring;
        }
        return $names;
    }
}
