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
 * One event card of a timeline question (definition side, not the response).
 *
 * Cards are addressed by their 1-based number everywhere outside the
 * database, so responses stay valid across backup, restore and import.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class card {
    /**
     * Constructor.
     *
     * @param int $number 1-based card number.
     * @param int $id Database id (0 for unsaved cards).
     * @param string $title Short title.
     * @param string $content Optional rich body.
     * @param int $contentformat Text format of the body (FORMAT_HTML by default; the constant is a string).
     * @param bool $isdistractor Whether the card must stay off the canvas.
     * @param float|null $target Target axis value.
     * @param float $tolerance Half width of the full-credit window.
     * @param int|null $lane Expected lane number (1-based), null for none.
     * @param float $weight Relative weight in the axis score.
     * @param float|null $layoutx Author layout x (0 to 1) on the free canvas.
     * @param float|null $layouty Author layout y (0 to 1) on the free canvas.
     * @param string $feedback Feedback for this card.
     * @param int $feedbackformat Text format of the feedback.
     * @param float|null $targetend Target end of a duration card, null for a card that marks a single point.
     * @param float $endtolerance Half width of the full-credit window around the end.
     * @param string $key Stable key, kept across question versions (see {@see card_keys}).
     */
    public function __construct(
        /** @var int 1-based card number. */
        public readonly int $number,
        /** @var int Database id (0 for unsaved cards). */
        public readonly int $id,
        /** @var string Short title. */
        public readonly string $title,
        /** @var string Optional rich body. */
        public readonly string $content = '',
        /** @var int Text format of the body (FORMAT_HTML by default; the constant is a string). */
        public readonly int $contentformat = 1,
        /** @var bool Whether the card must stay off the canvas. */
        public readonly bool $isdistractor = false,
        /** @var float|null Target axis value. */
        public readonly ?float $target = null,
        /** @var float Half width of the full-credit window. */
        public readonly float $tolerance = 0.0,
        /** @var int|null Expected lane number (1-based), null for none. */
        public readonly ?int $lane = null,
        /** @var float Relative weight in the axis score. */
        public readonly float $weight = 1.0,
        /** @var float|null Author layout x (0 to 1) on the free canvas. */
        public readonly ?float $layoutx = null,
        /** @var float|null Author layout y (0 to 1) on the free canvas. */
        public readonly ?float $layouty = null,
        /** @var string Feedback for this card. */
        public readonly string $feedback = '',
        /** @var int Text format of the feedback. */
        public readonly int $feedbackformat = 1,
        /** @var float|null Target end of a duration card, null for a card that marks a single point. */
        public readonly ?float $targetend = null,
        /** @var float Half width of the full-credit window around the end. */
        public readonly float $endtolerance = 0.0,
        /** @var string Stable key, kept across question versions. */
        public readonly string $key = '',
    ) {
    }

    /**
     * Whether the card stands for a period with a start and an end.
     *
     * @return bool
     */
    public function is_duration(): bool {
        return $this->targetend !== null && $this->target !== null && !$this->isdistractor;
    }

    /**
     * Builds a card from a qtype_timeline_nodes record.
     *
     * @param \stdClass $node Database row (all fields are strings).
     * @param array $lanenumbers Map of lane id to lane number.
     * @return self
     */
    public static function from_record(\stdClass $node, array $lanenumbers): self {
        $laneid = isset($node->laneid) && $node->laneid !== null ? (int)$node->laneid : 0;
        $number = fn(string $field): ?float => isset($node->$field) && $node->$field !== '' ? (float)$node->$field : null;
        return new self(
            (int)$node->sortorder,
            (int)$node->id,
            (string)$node->title,
            (string)($node->content ?? ''),
            (int)($node->contentformat ?? FORMAT_HTML),
            !empty($node->isdistractor),
            isset($node->targetpos) && $node->targetpos !== null && $node->targetpos !== '' ? (float)$node->targetpos : null,
            max(0.0, (float)($node->tolerance ?? 0)),
            $laneid && isset($lanenumbers[$laneid]) ? (int)$lanenumbers[$laneid] : null,
            max(0.0, (float)($node->weight ?? 1)),
            isset($node->layoutx) && $node->layoutx !== null && $node->layoutx !== '' ? (float)$node->layoutx : null,
            isset($node->layouty) && $node->layouty !== null && $node->layouty !== '' ? (float)$node->layouty : null,
            (string)($node->feedback ?? ''),
            (int)($node->feedbackformat ?? FORMAT_HTML),
            $number('targetend'),
            max(0.0, (float)($node->endtolerance ?? 0)),
            // Cards saved before 2.0.0 are keyed by their number.
            card_keys::clean($node->cardkey ?? '') ?: (string)(int)$node->sortorder,
        );
    }
}
