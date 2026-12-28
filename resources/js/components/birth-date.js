/**
 * Birth date field: type dd/mm/yyyy (the slashes fill themselves in), or pick
 * year, then month, then day. Every year since 1900 is one click away, unlike
 * a normal calendar that starts at the current month. The age is shown next
 * to the date so a mistyped year is easy to spot.
 *
 * The bound Livewire property holds "YYYY-MM-DD" for a real date, the text as
 * typed when it isn't one (the server then rejects it), or null when empty.
 */
const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
const FIRST_YEAR = 1900;
const COLUMNS = { year: 10, month: 3, day: 7 };

const pad = (n) => String(n).padStart(2, '0');
const iso = (y, m, d) => `${y}-${pad(m)}-${pad(d)}`;
const daysIn = (y, m) => new Date(y, m, 0).getDate(); // m is 1-12

/** "20/12/2000", "20-12-2000", "20 12 2000", "20122000" or "2000-12-20" → "2000-12-20"; null if not a real date. */
export function parseBirthDate(text) {
    const value = String(text ?? '').trim();
    let y, m, d, match;
    if ((match = value.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/))) [, y, m, d] = match.map(Number);
    else if ((match = value.match(/^(\d{1,2})\D+(\d{1,2})\D+(\d{4})$/) ?? value.match(/^(\d{2})(\d{2})(\d{4})$/))) [, d, m, y] = match.map(Number);
    else return null;

    return y >= 1000 && m >= 1 && m <= 12 && d >= 1 && d <= daysIn(y, m) ? iso(y, m, d) : null;
}

/** Slashes while typing: "2012" → "20/12/", "5" → "05/", "2/3/" → "02/03/". */
export function maskBirthDate(text) {
    const parsed = /^\s*\d{4}-/.test(text) ? parseBirthDate(text) : null; // a pasted ISO date
    if (parsed) return displayBirthDate(parsed);

    const parts = [''];
    const next = () => {
        parts[parts.length - 1] = parts.at(-1).padStart(2, '0');
        parts.push('');
    };
    for (const char of text) {
        const current = parts.at(-1);
        if (/\d/.test(char)) {
            if (parts.length === 3 && current.length === 4) break;
            parts[parts.length - 1] = current + char;
            // Two digits, or a first digit that can only be a whole day (4-9) or month (2-9).
            const whole = current.length === 1 || Number(char) > (parts.length === 1 ? 3 : 1);
            if (parts.length < 3 && whole) next();
        } else if (current !== '' && parts.length < 3) {
            next();
        }
    }
    return parts.join('/');
}

export function displayBirthDate(value) {
    const [y, m, d] = value.split('-');
    return `${d}/${m}/${y}`;
}

/** Age as clinics say it: days for newborns, months up to two years, then years. '' if in the future. */
export function ageLabel(value, today) {
    const [y, m, d] = value.split('-').map(Number);
    const [ty, tm, td] = today.split('-').map(Number);
    if (value > today) return '';
    const months = (ty - y) * 12 + (tm - m) - (td < d ? 1 : 0);
    if (months >= 24) return `${Math.floor(months / 12)} yrs`;
    if (months >= 1) return `${months} mo`;
    const days = Math.round((Date.UTC(ty, tm - 1, td) - Date.UTC(y, m - 1, d)) / 86400000);
    return days === 1 ? '1 day' : `${days} days`;
}

export default function birthDate({ value, today }) {
    const [maxYear, maxMonth, maxDay] = today.split('-').map(Number);

    return {
        value,
        text: '',
        problem: '',
        open: false,
        step: 'year',
        // What the picker is on; only written to the field once a day is chosen.
        year: null,
        month: null,
        day: null,

        init() {
            this.show(this.value);
            // Server-side changes (another client loaded, New client) flow back into the field.
            this.$watch('value', (next) => {
                if (next !== this.fieldValue()) this.show(next);
            });
        },

        // ---- Typing -------------------------------------------------------------

        show(next) {
            const parsed = parseBirthDate(next);
            this.text = parsed ? displayBirthDate(parsed) : (next ?? '');
            this.problem = '';
        },

        fieldValue() {
            const typed = this.text.trim();
            return typed === '' ? null : (parseBirthDate(typed) ?? typed);
        },

        typed(event) {
            const input = event.target;
            const deleting = event.inputType?.startsWith('delete');
            const atEnd = input.selectionStart === input.value.length;
            // Leave edits in the middle alone, or the cursor would jump to the end.
            this.text = !deleting && atEnd ? maskBirthDate(input.value) : input.value;
            input.value = this.text;
            this.problem = '';
            this.value = this.fieldValue();
            if (! this.open) return;
            // A whole date was typed: the picker has nothing left to add.
            if (! deleting && this.text.length === 10 && parseBirthDate(this.text)) this.close();
            else this.follow();
        },

        /** Leaving the field: tidy what was typed and say at once if it isn't a usable date. */
        check() {
            const next = this.fieldValue();
            const parsed = parseBirthDate(next);
            if (parsed) this.text = displayBirthDate(parsed);
            this.problem = next === null ? ''
                : ! parsed ? 'Enter a real date as day/month/year, e.g. 20/12/2000.'
                    : parsed > today ? 'The birth date can\'t be in the future.' : '';
        },

        get age() {
            const parsed = parseBirthDate(this.text);
            return parsed ? ageLabel(parsed, today) : '';
        },

        // ---- Picking ------------------------------------------------------------

        /** Point the picker at the date in the field (or at an empty year grid). */
        follow() {
            const parsed = parseBirthDate(this.text);
            const usable = parsed && parsed <= today && Number(parsed.slice(0, 4)) >= FIRST_YEAR;
            [this.year, this.month, this.day] = usable ? parsed.split('-').map(Number) : [null, null, null];
            this.step = usable ? 'day' : 'year';
        },

        openPicker(focus = false) {
            if (! this.open) {
                this.follow();
                this.open = true;
            }
            this.$nextTick(() => {
                if (! this.open) return;
                const { field, panel } = this.$refs;
                const { top, bottom } = field.getBoundingClientRect();
                const height = panel.offsetHeight + 8;
                // Set directly, not through Alpine: it must be in place before focusing and scrolling.
                panel.classList.toggle('is-above', bottom + height > window.innerHeight && top > height);
                if (focus) this.focusGrid();
                // Room on neither side (small laptops): bring the whole picker into view.
                panel.scrollIntoView({ block: 'nearest', behavior: 'instant' });
            });
        },

        close(refocus = false) {
            if (! this.open) return;
            this.open = false;
            if (refocus) this.$refs.input.focus();
        },

        /** Tabbing out of the field closes the picker. */
        left(event) {
            if (event.relatedTarget && ! this.$root.contains(event.relatedTarget)) this.close();
        },

        goTo(step) {
            this.step = step;
            this.$nextTick(() => this.focusGrid());
        },

        /** The step's choices: [value, text, full name, date it starts on]. */
        choices() {
            if (this.step === 'year') {
                return this.decades().flatMap((decade) => Array.from({ length: 10 }, (_, i) => decade + i))
                    .map((y) => [y, pad(y % 100), `${pad(y % 100)}, ${y}`, iso(y, 1, 1)]);
            }
            if (this.step === 'month') return MONTHS.map((name, i) => [i + 1, name, `${name} ${this.year}`, iso(this.year, i + 1, 1)]);

            return Array.from({ length: daysIn(this.year, this.month) }, (_, i) => i + 1)
                .map((d) => [d, d, `${d} ${MONTHS[this.month - 1]} ${this.year}`, iso(this.year, this.month, d)]);
        },

        /** The grid's buttons (numbers and month names only, so safe as HTML). Future dates can't be chosen. */
        get gridHtml() {
            if (! this.open) return '';
            const now = { year: maxYear, month: this.year === maxYear && maxMonth, day: this.year === maxYear && this.month === maxMonth && maxDay }[this.step];
            // Weeks start on Monday: push the 1st to its weekday.
            const first = this.step === 'day' ? ((new Date(this.year, this.month - 1, 1).getDay() + 6) % 7) + 1 : 1;

            return this.choices().map(([value, text, name, starts], i) => `<button type="button" value="${value}" aria-label="${name}"
                aria-pressed="${value === this[this.step]}"${starts > today ? ' disabled' : ''}${value === now ? ' class="is-now"' : ''}${i ? '' : ` style="grid-column-start: ${first}"`}>${text}</button>`).join('');
        },

        /** Decades beside the year grid, newest first. */
        decades() {
            const list = [];
            for (let decade = Math.floor(maxYear / 10) * 10; decade >= FIRST_YEAR; decade -= 10) list.push(decade);
            return list;
        },

        get monthName() {
            return this.month ? MONTHS[this.month - 1].slice(0, 3) : '';
        },

        pick(event) {
            const button = event.target.closest('button');
            if (! button) return undefined;
            const chosen = Number(button.value);
            if (this.step === 'year') {
                this.year = chosen;
                if (this.month && iso(chosen, this.month, 1) > today) this.month = null;
                return this.goTo('month');
            }
            if (this.step === 'month') {
                this.month = chosen;
                if (this.day > daysIn(this.year, chosen) || iso(this.year, chosen, this.day ?? 1) > today) this.day = null;
                return this.goTo('day');
            }
            this.day = chosen;
            this.text = displayBirthDate(iso(this.year, this.month, chosen));
            this.problem = '';
            this.value = this.fieldValue();
            return this.close(true);
        },

        focusGrid() {
            if (! this.open) return;
            const buttons = [...this.$refs.grid.querySelectorAll('button')];
            (buttons.find((b) => b.getAttribute('aria-pressed') === 'true') ?? buttons.find((b) => ! b.disabled))?.focus({ preventScroll: true });
        },

        /** Arrow keys move around the grid, stopping at its edges and at future dates. */
        move(event) {
            const columns = COLUMNS[this.step];
            const by = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -columns, ArrowDown: columns }[event.key];
            if (! by) return;
            event.preventDefault();
            const buttons = [...this.$refs.grid.querySelectorAll('button')];
            const target = buttons[buttons.indexOf(document.activeElement) + by];
            if (target && ! target.disabled) target.focus();
        },
    };
}
