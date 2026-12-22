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

const DAY = 1440;

/** Interval units of date and time axes in minutes, largest first. */
const UNITS = [['w', 10080], ['d', 1440], ['h', 60], ['min', 1]];

const UNIT_ALIASES = {
    '': 'min', m: 'min', min: 'min', mins: 'min', minute: 'min', minutes: 'min',
    h: 'h', hr: 'h', hrs: 'h', hour: 'h', hours: 'h',
    d: 'd', day: 'd', days: 'd',
    w: 'w', wk: 'w', wks: 'w', week: 'w', weeks: 'w',
};

const pad = (number, length) => String(number).padStart(length, '0');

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
 * Days between 1970-01-01 and a date of the proleptic Gregorian calendar.
 *
 * @param {number} year Year.
 * @param {number} month Month 1 to 12.
 * @param {number} day Day of the month.
 * @returns {number}
 */
export const daysFromCivil = (year, month, day) => {
    const y = year - (month <= 2 ? 1 : 0);
    const era = Math.floor(y / 400);
    const yoe = y - era * 400;
    const doy = Math.floor((153 * (month + (month > 2 ? -3 : 9)) + 2) / 5) + day - 1;
    const doe = yoe * 365 + Math.floor(yoe / 4) - Math.floor(yoe / 100) + doy;
    return era * 146097 + doe - 719468;
};

/**
 * Date of the proleptic Gregorian calendar for a number of days since 1970-01-01.
 *
 * @param {number} days Days.
 * @returns {number[]} Year, month and day.
 */
export const civilFromDays = (days) => {
    const z = days + 719468;
    const era = Math.floor(z / 146097);
    const doe = z - era * 146097;
    const yoe = Math.floor((doe - Math.floor(doe / 1460) + Math.floor(doe / 36524) - Math.floor(doe / 146096)) / 365);
    const doy = doe - (365 * yoe + Math.floor(yoe / 4) - Math.floor(yoe / 100));
    const mp = Math.floor((5 * doy + 2) / 153);
    const day = doy - Math.floor((153 * mp + 2) / 5) + 1;
    const month = mp < 10 ? mp + 3 : mp - 9;
    return [yoe + era * 400 + (month <= 2 ? 1 : 0), month, day];
};

/**
 * Formats an interval of a date and time axis for an author field, such as "90 min" or "2 h".
 *
 * @param {number} minutes Interval in minutes.
 * @returns {string}
 */
export const formatInterval = (minutes) => {
    const whole = Math.round(Math.abs(minutes));
    const unit = UNITS.find(([, size]) => whole >= size && whole % size === 0);
    return unit ? `${whole / unit[1]} ${unit[0]}` : '0';
};

/**
 * Parses a tick interval, tolerance or weight.
 *
 * Date and time axes take a unit (15 min, 2 h, 1 d, 1 w; minutes without one) and need whole minutes.
 *
 * @param {string} raw Raw text.
 * @param {string} type Axis type, when the value is a distance on an axis.
 * @returns {number|null} Null when the text is not a number of 0 or more.
 */
export const parseInterval = (raw, type = '') => {
    const text = String(raw).trim().replace(',', '.');
    if (type === 'datetime') {
        const match = text.match(/^(\d+(?:\.\d+)?)\s*([a-z]*)$/i);
        const unit = match && UNIT_ALIASES[match[2].toLowerCase()];
        if (!unit) {
            return null;
        }
        const minutes = Number(match[1]) * UNITS.find(([name]) => name === unit)[1];
        return Math.abs(minutes - Math.round(minutes)) < 1e-6 && minutes < 1e12 ? Math.round(minutes) : null;
    }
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
 * Minutes since midnight for a time of day.
 *
 * @param {number} hours Hours, 24 only with 0 minutes.
 * @param {number} minutes Minutes.
 * @returns {number|null}
 */
const minutesOfDay = (hours, minutes) => (minutes > 59 || hours > 24 || (hours === 24 && minutes > 0) ? null
    : hours * 60 + minutes);

/**
 * Parses a date with an optional time, or a time of the first day.
 *
 * @param {string} text Trimmed text.
 * @returns {number|null} Minutes since 1970-01-01 00:00.
 */
const parseDateTime = (text) => {
    const time = text.match(/^(\d{1,2}):(\d{2})$/);
    if (time) {
        return minutesOfDay(Number(time[1]), Number(time[2]));
    }
    const match = text.match(/^(-?\d{1,6})-(\d{1,2})-(\d{1,2})(?:[T ]+(\d{1,2}):(\d{2}))?$/i);
    if (!match) {
        return null;
    }
    const [year, month, day] = [1, 2, 3].map((index) => Number(match[index]));
    if (month < 1 || month > 12 || day < 1 || day > daysInMonth(year, month)) {
        return null;
    }
    const minutes = match[4] === undefined ? 0 : minutesOfDay(Number(match[4]), Number(match[5]));
    return minutes === null ? null : daysFromCivil(year, month, day) * DAY + minutes;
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
    if (type === 'datetime') {
        return parseDateTime(text);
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
     * Whether values are whole numbers: steps, or minutes.
     *
     * @returns {boolean}
     */
    get whole() {
        return this.type === 'steps' || this.type === 'datetime';
    }

    /**
     * Whether a date and time axis lies within the first day, so values show as times only.
     *
     * @returns {boolean}
     */
    get timeOnly() {
        return this.type === 'datetime' && this.min >= 0 && this.max <= DAY;
    }

    /**
     * Whether values on a date and time axis show their time of day.
     *
     * @returns {boolean}
     */
    get showsTime() {
        return this.snapStep % DAY !== 0 || this.min % DAY !== 0;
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
        return this.whole ? Math.max(1, Math.round(step)) : step;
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
            const step = this.whole ? Math.max(1, this.snapStep) : this.snapStep;
            value = clamp(this.min + Math.round((value - this.min) / step) * step, this.min, this.max);
        } else if (this.whole) {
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
        if (this.whole) {
            return 0;
        }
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
        return (year < 0 ? '-' : '') + pad(Math.abs(year), 4) + '-' + pad(month, 2) + '-' + pad(day, 2);
    }

    /**
     * Formats minutes since 1970-01-01 00:00.
     *
     * @param {number} value Minutes.
     * @param {boolean} withtime Whether to show the time of day.
     * @returns {string} Such as 2026-03-01 08:30, or 08:30 on an axis within the first day.
     */
    formatDateTime(value, withtime = this.showsTime) {
        const minutes = Math.round(value);
        const clock = (time) => pad(Math.floor(time / 60), 2) + ':' + pad(time % 60, 2);
        if (this.timeOnly && minutes >= 0 && minutes <= DAY) {
            return clock(minutes);
        }
        const days = Math.floor(minutes / DAY);
        const [year, month, day] = civilFromDays(days);
        const date = (year < 0 ? '-' : '') + pad(Math.abs(year), 4) + '-' + pad(month, 2) + '-' + pad(day, 2);
        return withtime ? date + ' ' + clock(minutes - days * DAY) : date;
    }

    /**
     * Formats a distance on this axis for an author field: a tolerance or an interval.
     *
     * @param {number} value Distance.
     * @returns {string}
     */
    formatDistance(value) {
        return this.type === 'datetime' ? formatInterval(value) : formatNumber(value, 6);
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
        if (this.type === 'datetime') {
            return this.formatDateTime(value);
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
        if (this.type === 'datetime') {
            return this.formatDateTime(value, this.showsTime || Math.round(value) % DAY !== 0);
        }
        const texts = this.type === 'date' ? [this.formatDate(value, false), this.formatDate(value, false, true)]
            : [formatNumber(value, this.decimals)];
        if (!this.snap) {
            return texts[0];
        }
        return texts.find((text) => Math.abs(parseValue(this.type, text) - value) <= 1e-6) ?? formatNumber(value, 6);
    }
}
