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
 * The four timeline modes and what each one uses.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class mode {
    /** @var string Cards on a proportional axis. */
    public const SCALE = 'scale';
    /** @var string Cards on an axis split into parallel tracks. */
    public const SWIMLANE = 'swimlane';
    /** @var string Free node-and-arrow canvas without an axis. */
    public const CAUSAL = 'causal';
    /** @var string Axis plus cause-and-effect arrows. */
    public const HYBRID = 'hybrid';

    /** @var string[] All modes. */
    public const ALL = [self::SCALE, self::SWIMLANE, self::CAUSAL, self::HYBRID];

    /**
     * Whether the mode has a proportional axis.
     *
     * @param string $mode Mode.
     * @return bool
     */
    public static function has_axis(string $mode): bool {
        return $mode !== self::CAUSAL;
    }

    /**
     * Whether the mode uses swimlanes (required in swimlane mode, optional in hybrid mode).
     *
     * @param string $mode Mode.
     * @return bool
     */
    public static function has_lanes(string $mode): bool {
        return $mode === self::SWIMLANE || $mode === self::HYBRID;
    }

    /**
     * Whether the mode uses arrows.
     *
     * @param string $mode Mode.
     * @return bool
     */
    public static function has_edges(string $mode): bool {
        return $mode === self::CAUSAL || $mode === self::HYBRID;
    }

    /**
     * Normalises an unknown value to the default mode.
     *
     * @param string|null $mode Raw value.
     * @return string
     */
    public static function clean(?string $mode): string {
        return in_array($mode, self::ALL, true) ? $mode : self::SCALE;
    }
}
