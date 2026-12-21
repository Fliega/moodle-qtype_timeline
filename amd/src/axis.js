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
 * Axis arithmetic: parsing, snapping, ticks and formatting. Mirrors classes/local/axis.php.
 *
 * @module     qtype_timeline/axis
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const MAX_TICKS = 400;

const clamp = (value, min, max) => Math.max(min, Math.min(max, value));

const daysInMonth = (year, month) => {
    if (month === 2) {
        const leap = (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0;
        return leap ? 29 : 28;
    }
    return [4, 6, 9, 11].includes(month) ? 30 : 31;
};

/**
 * Formats a number without trailing zeros.
 *
 * @param {number} value Number.
 * @param {number} decimals Maximum decimals.
 * @returns {string}
 */
export const formatNumber = (value, decimals) => {
    let text = value.toFixed(decimals);
    if (text.includes('.')) {
        text = text.replace(/0+$/, '').replace(/\.$/, '');
    }
    return text === '-0' ? '0' : text;
};

/**
 * Parses a tick interval, tolerance or weight.
 *
 * @param {string} raw Raw text.
 * @returns {number|null} Null when the text is not a number of 0 or more.
 */
export const parseInterval = (raw) => {
    const text = String(raw).trim().replace(',', '.');
    const value = Number(text);
    return text !== '' && Number.isFinite(value) && value >= 0 && value < 1e12 ? value : null;
};

/**
 * Parses a date given as YYYY-MM or YYYY-MM-DD.
 *
 * @param {Array} match Result of the date pattern.
 * @returns {number|null} Decimal year.
 */
const parseDate = (match) => {
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = match[3] === undefined ? 1 : Number(match[3]);
    if (month < 1 || month > 12 || day < 1 || day > daysInMonth(year, month)) {
        return null;
    }
    return year + (month - 1) / 12 + (day - 1) / (12 * daysInMonth(year, month));
};

/**
 * Parses an axis value typed by an author.
 *
 * @param {string} type Axis type.
 * @param {string} raw Raw text.
 * @returns {number|null}
 */
export const parseValue = (type, raw) => {
    const text = String(raw).trim();
    if (text === '') {
        return null;
    }
    const match = type === 'date' ? text.match(/^(-?\d{1,6})-(\d{1,2})(?:-(\d{1,2}))?$/) : null;
    if (match) {
        return parseDate(match);
    }
    const value = Number(text.replace(',', '.'));
    if (!Number.isFinite(value) || Math.abs(value) > 1e12 || (type === 'steps' && !Number.isInteger(value))) {
        return null;
    }
    return value;
};

/**
 * One axis with its range, ticks and snapping rule.
 */
export class Axis {
    /**
     * Constructor.
     *
     * @param {object} data Exported axis: type, min, max, tick, minortick, unit, snap.
     * @param {string} bce Language string for years before the common era.
     */
    constructor(data, bce) {
        Object.assign(this, data);
        this.bce = bce;
    }

    /**
     * Whether positions are measured on an axis.
     *
     * @returns {boolean}
     */
    get real() {
        return this.type !== 'none';
    }

    /**
     * The finest step positions snap to.
     *
     * @returns {number}
     */
    get snapStep() {
        return this.minortick > 0 ? this.minortick : this.tick;
    }

    /**
     * Distance of one fine keyboard step.
     *
     * @returns {number}
     */
    get fineStep() {
        if (this.snap || this.minortick > 0) {
            return this.snapStep;
        }
        const step = this.tick / 10;
        return this.type === 'steps' ? Math.max(1, Math.round(step)) : step;
    }

    /**
     * Clamps a value into the range and applies snapping.
     *
     * @param {number} raw Raw value.
     * @returns {number}
     */
    normalise(raw) {
        let value = clamp(raw, this.min, this.max);
        if (this.snap) {
            const step = this.type === 'steps' ? Math.max(1, this.snapStep) : this.snapStep;
            value = clamp(this.min + Math.round((value - this.min) / step) * step, this.min, this.max);
        } else if (this.type === 'steps') {
            value = clamp(Math.round(value), this.min, this.max);
        }
        return Number(value.toFixed(6));
    }

    /**
     * Values of the ticks.
     *
     * @param {number} step Distance between ticks.
     * @param {number} limit Maximum number of ticks.
     * @returns {number[]}
     */
    ticks(step, limit = MAX_TICKS) {
        const values = [];
        if (step > 0) {
            const count = Math.min(limit, Math.floor((this.max - this.min) / step + 1e-9));
            for (let i = 0; i <= count; i++) {
                values.push(this.min + i * step);
            }
        }
        return values;
    }

    /**
     * Number of decimals worth showing.
     *
     * @returns {number}
     */
    get decimals() {
        const step = this.snapStep;
        const exact = [0, 1, 2, 3].find((decimals) => [step, this.min].every((value) =>
            Math.abs(Number(value.toFixed(decimals)) - value) < 1e-9));
        if (exact !== undefined) {
            return exact;
        }
        return step >= 1 ? 0 : Math.min(6, Math.ceil(-Math.log10(step) - 1e-9));
    }

    /**
     * Formats a decimal year.
     *
     * @param {number} value Decimal year.
     * @param {boolean} display True for display, false for the form field.
     * @param {boolean} withday Whether to show month and day.
     * @returns {string}
     */
    formatDate(value, display, withday = this.snapStep < 1) {
        if (!withday) {
            const rounded = Math.round(value);
            return display && rounded < 0 ? this.bce.replace('{$a}', -rounded) : String(rounded);
        }
        const year = Math.floor(value + 1e-7);
        const fraction = Math.max(0, value - year) * 12;
        const month = Math.min(12, Math.floor(fraction + 1e-7) + 1);
        const days = daysInMonth(year, month);
        const day = Math.min(days, Math.floor((fraction - (month - 1)) * days + 1e-4) + 1);
        const pad = (number, length) => String(number).padStart(length, '0');
        return (year < 0 ? '-' : '') + pad(Math.abs(year), 4) + '-' + pad(month, 2) + '-' + pad(day, 2);
    }

    /**
     * Formats a value for display.
     *
     * @param {number} value Axis value.
     * @returns {string}
     */
    format(value) {
        if (this.type === 'date') {
            return this.formatDate(value, true);
        }
        if (this.type === 'steps') {
            return (this.unit === '' ? '' : this.unit + ' ') + Math.round(value);
        }
        return formatNumber(value, this.decimals) + (this.unit === '' ? '' : ' ' + this.unit);
    }

    /**
     * Formats a value for an author field.
     *
     * With snapping, the text reads back as exactly the same tick. Without it, a readable value is close enough.
     *
     * @param {number} value Axis value.
     * @returns {string}
     */
    formatInput(value) {
        if (this.type === 'steps') {
            return String(Math.round(value));
        }
        const texts = this.type === 'date' ? [this.formatDate(value, false), this.formatDate(value, false, true)]
            : [formatNumber(value, this.decimals)];
        if (!this.snap) {
            return texts[0];
        }
        return texts.find((text) => Math.abs(parseValue(this.type, text) - value) <= 1e-6) ?? formatNumber(value, 6);
    }
}
