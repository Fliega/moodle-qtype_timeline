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
 * Direction of the axis on the canvas. It only affects the display, never the grading.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class orientation {
    /** @var string Axis from left to right, lanes as rows. */
    public const HORIZONTAL = 'horizontal';
    /** @var string Axis from top to bottom, lanes as columns. */
    public const VERTICAL = 'vertical';
    /** @var string Vertical on narrow canvases, otherwise horizontal. */
    public const AUTO = 'auto';

    /** @var string[] All orientations. */
    public const ALL = [self::HORIZONTAL, self::VERTICAL, self::AUTO];

    /**
     * Normalises an unknown value to the horizontal axis.
     *
     * @param string|null $orientation Raw value.
     * @return string
     */
    public static function clean(?string $orientation): string {
        return in_array($orientation, self::ALL, true) ? $orientation : self::HORIZONTAL;
    }
}
