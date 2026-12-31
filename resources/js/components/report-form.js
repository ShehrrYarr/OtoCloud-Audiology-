/**
 * The suite's Report tab. Each box saves when it is left, and the server answers
 * with the text of every line (one box can change another, e.g. "Tests done").
 *
 * A box holding typing that isn't saved yet is never overwritten by an answer.
 * `defaultValue` is the last text known to the server; Livewire doesn't touch
 * the boxes themselves (wire:ignore).
 */
const clean = (text) => String(text ?? '').replace(/\r\n?/g, '\n');

export default () => ({
    waiting: 0,
    answers: {}, // of the history checks (history-checks.js)
    last: Promise.resolve(),

    boxes() {
        // closest: also called from the history checks, whose $root is their own element.
        return [...this.$root.closest('.oto-report-form').querySelectorAll('textarea[data-line]')];
    },

    /** sent: { key: text } just saved; those boxes may be updated if untouched since. */
    apply(lines, sent = {}) {
        if (!lines) return; // refused: the message is shown under the box
        this.boxes().forEach((box) => {
            const key = box.dataset.line;
            if (!(key in lines)) return;
            const untouched = box.value === clean(box.defaultValue) || box.value === sent[key];
            box.defaultValue = clean(lines[key]);
            if (untouched && box.value !== clean(lines[key])) {
                box.value = clean(lines[key]);
                box.dispatchEvent(new Event('oto:text')); // the history checks read the box
            }
        });
    },

    request(call, sent = {}) {
        this.waiting++;
        this.last = call
            .then((lines) => this.apply(lines, sent))
            .catch(() => {}) // stays unsaved in the box; "Not saved" is shown by save-status.js
            .finally(() => this.waiting--);

        return this.last;
    },

    /** The history goes together with the answers of its checks, which can change while the text stays. */
    save(box, always = false) {
        if (!always && box.value === clean(box.defaultValue)) return;
        const key = box.dataset.line;
        const call = key === 'history' ? this.$wire.saveLine(key, box.value, { ...this.answers }) : this.$wire.saveLine(key, box.value);
        this.request(call, { [key]: box.value });
    },

    useAutomatic(key) {
        const box = this.boxes().find((b) => b.dataset.line === key);
        this.request(this.$wire.useAutomatic(key), { [key]: box?.value });
    },

    addReferral() {
        const plan = this.boxes().find((b) => b.dataset.line === 'plan');
        this.request(this.$wire.addReferral(), { plan: plan?.value });
    },

    /** Clicking Print preview straight from a box: wait for its save, or the preview shows the old text. */
    preview(event) {
        if (!this.waiting) return;
        event.preventDefault();
        const tab = window.open('', '_blank');
        const url = event.currentTarget.href;
        this.last.then(() => {
            if (!tab) return void (window.location = url);
            tab.opener = null;
            tab.location = url;
        });
    },
});
