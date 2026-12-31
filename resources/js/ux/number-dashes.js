/**
 * Dashes that appear while typing: mobile 0300-1234567 and CNIC 31202-1234567-8.
 *
 * Put `data-dashes="mobile"`, `"phone"` (mobiles get a dash, landlines stay as typed)
 * or `"cnic"` on an input. The listener runs before Livewire's own, so what is saved
 * is what is shown. The server still accepts numbers with or without dashes.
 */
const CNIC = [5, 7, 1];
const MOBILE = [4, 7];

const digitsOf = (text) => text.replace(/\D/g, '');

/** +92 300…, 0092 300… and 92300… are the same number as 0300…; null while that isn't clear yet. */
function localDigits(text) {
    const digits = digitsOf(text);
    if (digits.startsWith('0092')) return `0${digits.slice(4)}`;
    if (text.trim().startsWith('+')) return digits.startsWith('92') ? `0${digits.slice(2)}` : null;
    return digits.startsWith('92') && digits.length >= 12 ? `0${digits.slice(2)}` : digits;
}

/** `open`: a full group already gets its dash, unless something is being deleted. */
export function withDashes(digits, groups, open = true) {
    let out = '';
    let at = 0;
    groups.forEach((size, i) => {
        const part = digits.slice(at, at + size);
        out += part;
        at += size;
        const more = i < groups.length - 1;
        if (more && part.length === size && (digits.length > at || open)) out += '-';
    });
    return out;
}

export function formatNumber(kind, text, open = true) {
    if (kind === 'cnic') return withDashes(digitsOf(text).slice(0, 13), CNIC, open);

    const digits = localDigits(text);
    if (digits === null || digits === '0092') return text;
    // Two numbers in one box are left alone too.
    if (kind === 'phone' && (!digits.startsWith('03') || digits.length > 11)) return text;
    return withDashes(digits.slice(0, 11), MOBILE, open);
}

function onInput(event) {
    const input = event.target;
    const kind = input?.dataset?.dashes;
    if (!kind || event.isComposing) return;

    const typed = input.value;
    const caret = input.selectionStart ?? typed.length;
    const atEnd = caret === typed.length;
    const deleting = (event.inputType ?? '').startsWith('delete');
    const next = formatNumber(kind, typed, !deleting);
    if (next === typed) return;

    // The caret stays behind the same digit when correcting something in the middle.
    const before = digitsOf(typed.slice(0, caret)).length;
    input.value = next;
    if (atEnd) return;
    let position = 0;
    for (let seen = 0; position < next.length && seen < before; position++) if (/\d/.test(next[position])) seen++;
    if (!deleting && next[position] === '-') position++;
    input.setSelectionRange(position, position);
}

export function initNumberDashes() {
    document.addEventListener('input', onInput, true);
}
