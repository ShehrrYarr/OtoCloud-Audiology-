/**
 * Birth date field, typed as dd/mm/yyyy; the slashes fill themselves in.
 * The age is shown next to the date so a mistyped year is easy to spot.
 *
 * The bound Livewire property holds "YYYY-MM-DD" for a real date, the text as
 * typed when it isn't one (the server then rejects it), or null when empty.
 */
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
    return {
        value,
        text: '',
        problem: '',

        init() {
            this.show(this.value);
            // Server-side changes (another client loaded, New client) flow back into the field.
            this.$watch('value', (next) => {
                if (next !== this.fieldValue()) this.show(next);
            });
        },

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
    };
}
