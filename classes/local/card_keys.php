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
 * Stable card keys and the card number maps built from them.
 *
 * Responses address cards by number, and numbers change when an author adds,
 * removes or sorts cards in a new question version. The key of a card stays
 * the same across versions, backup and XML, so regrading can tell which old
 * card is which new one. Cards saved before 2.0.0 got their card number as
 * key; new cards get a random key, so a removed card is never confused with
 * a card added later in the same place.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class card_keys {
    /** @var int Longest key (the cardkey column is char(16)). */
    public const MAX_LENGTH = 16;

    /**
     * A key as typed, imported or restored, reduced to lowercase letters and digits.
     *
     * @param mixed $key Raw key.
     * @return string Empty when nothing usable is left.
     */
    public static function clean(mixed $key): string {
        if (!is_scalar($key)) {
            return '';
        }
        return substr((string)preg_replace('/[^a-z0-9]/', '', strtolower((string)$key)), 0, self::MAX_LENGTH);
    }

    /**
     * A new random key that is not in use.
     *
     * @param string[] $used Keys already taken.
     * @return string
     */
    public static function fresh(array $used): string {
        do {
            $key = 'k' . bin2hex(random_bytes(5));
        } while (in_array($key, $used, true));
        return $key;
    }

    /**
     * Keeps the first use of every valid key and gives the other cards new keys.
     *
     * @param array $keys Raw keys by card (row or number).
     * @return string[] Unique keys, same array keys as the input.
     */
    public static function assign(array $keys): array {
        $result = [];
        $missing = [];
        foreach ($keys as $index => $key) {
            $key = self::clean($key);
            if ($key === '' || in_array($key, $result, true)) {
                $missing[] = $index;
                $result[$index] = '';
            } else {
                $result[$index] = $key;
            }
        }
        foreach ($missing as $index) {
            $result[$index] = self::fresh(array_values($result));
        }
        return $result;
    }

    /**
     * Short signature of a card numbering: which key has which number.
     *
     * @param string[] $keys Keys by card number.
     * @return string Twelve hexadecimal digits.
     */
    public static function signature(array $keys): string {
        ksort($keys);
        return substr(sha1(implode(',', $keys)), 0, 12);
    }

    /**
     * Maps the card numbers of one version to those of another.
     *
     * @param string[] $oldkeys Keys by card number in the old version.
     * @param string[] $newkeys Keys by card number in the new version.
     * @return int[] New number by old number, for the cards kept in the new version.
     */
    public static function map(array $oldkeys, array $newkeys): array {
        $numbers = array_flip(array_map('strval', $newkeys));
        $map = [];
        foreach ($oldkeys as $number => $key) {
            if (isset($numbers[$key])) {
                $map[(int)$number] = (int)$numbers[$key];
            }
        }
        return $map;
    }

    /**
     * Follows one map with another: old to middle, then middle to new.
     *
     * @param int[] $first Middle number by old number.
     * @param int[] $second New number by middle number.
     * @return int[] New number by old number.
     */
    public static function compose(array $first, array $second): array {
        $map = [];
        foreach ($first as $old => $middle) {
            if (isset($second[$middle])) {
                $map[(int)$old] = (int)$second[$middle];
            }
        }
        return $map;
    }

    /**
     * Whether a map keeps every card under its number.
     *
     * @param int[] $map New number by old number.
     * @param int $oldcount Number of cards in the old version.
     * @param int $newcount Number of cards in the new version.
     * @return bool
     */
    public static function is_identity(array $map, int $oldcount, int $newcount): bool {
        if ($oldcount !== $newcount || count($map) !== $oldcount) {
            return false;
        }
        foreach ($map as $old => $new) {
            if ($old !== $new) {
                return false;
            }
        }
        return true;
    }
}
