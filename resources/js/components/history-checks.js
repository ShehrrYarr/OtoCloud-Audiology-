/**
 * Yes / No checks above "History and complaint", inside the Report tab's reportForm.
 * They change the box straight away; the box and the answers are saved together.
 */
import { add, compose, find, mentions, remove, replace, tidyTime } from '../history-text';

const OPEN = 'oto-history-checks';

export default (groups) => ({
    groups,
    open: true,
    text: '',

    init() {
        try { this.open = localStorage.getItem(OPEN) !== 'closed'; } catch { /* private window */ }
        // Kept in the page (data-answers): going Back restores the page as it was left, not as it was first opened.
        this.answers = JSON.parse(this.$root.dataset.answers);
        this.text = this.box().value;
    },

    box() {
        return this.boxes().find((box) => box.dataset.line === 'history');
    },

    toggle() {
        this.open = !this.open;
        try { localStorage.setItem(OPEN, this.open ? 'open' : 'closed'); } catch { /* stays for this page */ }
    },

    /** The answer whose sentence is still in the box, or null. */
    state(check) {
        const answer = this.answers[check.id];
        return answer && find(this.text, answer.text) !== -1 ? answer : null;
    },

    is(check, answer) {
        return this.state(check)?.answer === answer;
    },

    /** What "All others No" would answer: not answered yet, and the box says nothing about it. */
    others(group) {
        return group.checks.filter((check) => check.all_no && !this.state(check) && !mentions(this.text, check));
    },

    /** Yes or No was clicked; clicking the one that is on takes its sentence out. */
    choose(check, answer) {
        const now = this.state(check);
        if (now?.answer === answer) {
            delete this.answers[check.id];
            return this.write(remove(this.text, now.text));
        }
        this.set(check, { answer, ear: null, choices: [], time: '' });
    },

    ear(check, ear) {
        const now = this.state(check);
        if (now) this.set(check, { ...now, ear: now.ear === ear ? null : ear });
    },

    /** One choice of a list can be on; clicking it again switches it off. */
    pick(check, list, choice) {
        const now = this.state(check);
        if (!now) return;
        const on = (now.choices ?? []).includes(choice);
        const picked = (now.choices ?? []).filter((c) => !list.includes(c));
        if (!on) picked.push(choice);
        // In the order of the settings, whatever was clicked first.
        this.set(check, { ...now, choices: check.choices.flat().filter((c) => picked.includes(c)) });
    },

    time(check, field) {
        const now = this.state(check);
        if (!now) return;
        field.value = tidyTime(field.value);
        if (field.value !== now.time) this.set(check, { ...now, time: field.value });
    },

    othersNo(group) {
        let text = this.text;
        this.others(group).forEach((check) => {
            const sentence = compose(check, 'no');
            this.answers[check.id] = { answer: 'no', ear: null, choices: [], time: '', text: sentence };
            text = add(text, sentence);
        });
        this.write(text);
    },

    set(check, { answer, ear, choices, time }) {
        const now = this.state(check);
        const sentence = compose(check, answer, ear, choices ?? [], time);
        // Typed by hand already, word for word: that one is used instead of a second one.
        const text = now ? replace(this.text, now.text, sentence) : find(this.text, sentence) !== -1 ? this.text : add(this.text, sentence);
        this.answers[check.id] = { answer, ear, choices: choices ?? [], time, text: sentence };
        this.write(text);
    },

    write(text) {
        const box = this.box();
        box.value = this.text = text;
        box.scrollTop = box.scrollHeight;
        this.$root.closest('.oto-history').dataset.answers = JSON.stringify(this.answers);
        this.save(box, true);
    },
});
