/**
 * The sentences behind the history checks (Report tab, "History and complaint").
 * Only text in, text out: tried out by tests/js/history-text.test.mjs.
 *
 * A check is on while the sentence it wrote is still in the box, word for word. A sentence
 * that was changed by hand belongs to whoever typed it and is never touched again.
 */
const EARS = { right: 'right', left: 'left', both: 'B/L' };

/** The sentence for a check; see app/Reports/HistoryChecks.php for its fields. */
export function compose(check, answer, ear = null, choices = [], time = '') {
    if (answer === 'no') return check.no;

    const word = check.ear && ear ? EARS[ear] : '';
    let text = check.yes;
    if (text.includes('[ear]')) text = text.replaceAll('[ear]', word);
    else if (word) text = text.replace(/^H\/O /, `H/O ${word} `);
    text = text.replace(/\s+/g, ' ').trim();
    text = text.charAt(0).toUpperCase() + text.slice(1);

    const more = [...choices, check.time ? tidyTime(time) : ''].filter(Boolean);
    if (!more.length) return text;
    const end = /[.!?]$/.test(text) ? text.slice(-1) : '.';
    // "tinnitus at times, pulsatile", but "tinnitus, continuous, pulsatile"
    const link = /^(at|all|for|since|from|in|on|with|after|before|during|when|while|every|once|only|lasting) /i.test(more[0]) ? ' ' : ', ';
    return `${text.replace(/[.!?]$/, '')}${link}${more.join(', ')}${end}`;
}

/** What was typed as how long or how often: "2year" becomes "since 2 years", "10 min" "for 10 minutes". */
export function tidyTime(time) {
    const text = String(time ?? '').replace(/\s+/g, ' ').trim().replace(/[.!?,;]+$/, '').slice(0, 60).trim();
    const short = /^(since |for )?(\d+(?:\.\d+)?|few|a few|many|one|two|three|four|five|six|seven|eight|nine|ten) ?(years?|yrs?|months?|weeks?|days?|hours?|hrs?|minutes?|mins?|seconds?|secs?)$/i.exec(text);
    if (!short) return text;

    const unit = { y: 'year', w: 'week', d: 'day', h: 'hour', s: 'second' }[short[3][0].toLowerCase()] ?? (/^mo/i.test(short[3]) ? 'month' : 'minute');
    const word = short[1]?.trim().toLowerCase() ?? (['hour', 'minute', 'second'].includes(unit) ? 'for' : 'since');
    const amount = short[2].toLowerCase();
    return `${word} ${amount} ${unit}${['1', 'one'].includes(amount) ? '' : 's'}`;
}

/** Where this sentence stands, or -1. "H/O tinnitus." inside "No H/O tinnitus." doesn't count. */
export function find(text, sentence) {
    if (!sentence) return -1;
    for (let at = text.indexOf(sentence); at !== -1; at = text.indexOf(sentence, at + 1)) {
        if (/(^|[.!?:;,\n])[ \t]*$/.test(text.slice(0, at))) return at;
    }
    return -1;
}

export function add(text, sentence) {
    if (text.trim() === '') return sentence;
    if (/\n[ \t]*$/.test(text)) return text + sentence;
    const before = text.trimEnd();
    return `${before}${/[.!?:;,]$/.test(before) ? '' : '.'} ${sentence}`;
}

export function replace(text, from, to) {
    const at = find(text, from);
    return at === -1 ? add(text, to) : text.slice(0, at) + to + text.slice(at + from.length);
}

export function remove(text, sentence) {
    const at = find(text, sentence);
    if (at === -1) return text;
    const before = text.slice(0, at);
    const after = text.slice(at + sentence.length).replace(/^[ \t]+/, '');
    return after === '' || after.startsWith('\n') ? before.replace(/[ \t]+$/, '') + after : before + after;
}

/** Does the text already say something about this, in whatever words? "All others No" leaves it alone. */
export function mentions(text, check) {
    const all = text.toLowerCase();
    const subject = check.no.toLowerCase().replace(/^no (family )?h\/o /, '').replace(/[.!?]$/, '');
    return [check.label.toLowerCase(), subject].some((words) => all.includes(words));
}
