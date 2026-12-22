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

use qtype_timeline\local\card;
use qtype_timeline\local\grading_config;
use qtype_timeline\local\link;
use qtype_timeline\local\response;

/**
 * A way to score the cause-and-effect arrows against the expected ones.
 *
 * Strategies are listed in {@see scoring}; the question stores the name of
 * the one it uses in its grading rules.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
interface graph_scoring {
    /**
     * Constructor.
     *
     * @param grading_config $config Grading rules.
     * @param string[] $labels Relationship labels offered to students, by index.
     */
    public function __construct(grading_config $config, array $labels);

    /**
     * Grades the arrows of a response.
     *
     * @param card[] $cards Cards keyed by number.
     * @param link[] $links Expected arrows.
     * @param response $response Student response.
     * @return topology_result
     */
    public function grade(array $cards, array $links, response $response): topology_result;
}
