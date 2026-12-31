/**
 * Wave marks on an ABR chart (App\Charts\AbrChart): drag a mark along its curve, click a
 * curve to place the chosen wave, or use the arrow keys and Delete on a focused mark.
 * The server draws the chart; this only moves a mark until it is dropped.
 */
export default (testId) => ({
    wave: 'V',
    picked: null, // { wave, trace } last touched mark
    readout: '',
    drag: null,
    // Named here so that each ear has its own: Alpine puts unnamed ones in the scope both ears share.
    move: null,
    drop: null,
    timer: null,

    init() {
        this.move = (e) => this.onMove(e);
        this.drop = (e) => this.onDrop(e);
    },

    destroy() {
        this.release();
    },

    svg() {
        return this.$root.querySelector('svg.oto-abr');
    },

    /** Time under the pointer, on a measured sample. */
    timeAt(event) {
        const svg = this.svg();
        const { x0, x1, ms, perMs } = svg.dataset;
        const x = new DOMPoint(event.clientX, event.clientY).matrixTransform(svg.getScreenCTM().inverse()).x;
        const time = ((x - x0) / (x1 - x0)) * ms;

        return Math.round(Math.min(ms - 1 / perMs, Math.max(0, time)) * perMs) / perMs;
    },

    /** Moves a mark along its curve on the screen. */
    show(mark, time) {
        const svg = this.svg();
        const points = svg.querySelector(`[data-trace="${mark.dataset.on}"]`).points;
        const point = points.getItem(Math.min(points.numberOfItems - 1, Math.round(time * svg.dataset.perMs)));
        const y = Math.max(svg.dataset.y0, Math.min(svg.dataset.y1, point.y)); // a tall curve can leave the drawing
        mark.setAttribute('transform', `translate(${point.x} ${y})`);
        this.readout = `${mark.dataset.mark}  ${time.toFixed(2)} ms`;
    },

    grab(event) {
        const mark = event.target.closest('.oto-abr-mark');
        if (!mark || event.button) return;
        event.preventDefault();
        mark.focus({ preventScroll: true });
        this.drag = { mark, from: event.clientX, time: null };
        window.addEventListener('pointermove', this.move);
        window.addEventListener('pointerup', this.drop);
        window.addEventListener('pointercancel', this.drop);
    },

    onMove(event) {
        if (!this.drag || (this.drag.time === null && Math.abs(event.clientX - this.drag.from) < 3)) return;
        this.drag.time = this.timeAt(event);
        this.show(this.drag.mark, this.drag.time);
    },

    onDrop(event) {
        const { mark, time } = this.drag ?? {};
        this.release();
        if (!mark || time === null) return;
        if (event.type === 'pointercancel') {
            this.show(mark, Number(mark.dataset.at));
            return;
        }
        this.save(mark, time);
    },

    release() {
        this.drag = null;
        window.removeEventListener('pointermove', this.move);
        window.removeEventListener('pointerup', this.drop);
        window.removeEventListener('pointercancel', this.drop);
    },

    save(mark, time) {
        mark.dataset.at = time;
        this.$wire.mark(testId, Number(mark.dataset.on), mark.dataset.mark, time);
    },

    /** Click on a curve: the chosen wave goes there. */
    place(event) {
        const curve = event.target.closest('[data-hit]');
        if (curve) this.$wire.mark(testId, Number(curve.dataset.hit), this.wave, this.timeAt(event));
    },

    hover(event) {
        if (!this.drag) this.readout = event.target.closest('svg') ? `${this.timeAt(event).toFixed(1)} ms` : '';
    },

    pick(event) {
        const mark = event.target.closest('.oto-abr-mark');
        if (mark) this.picked = { wave: mark.dataset.mark, trace: Number(mark.dataset.on), label: mark.getAttribute('aria-label') };
    },

    key(event) {
        const mark = event.target.closest('.oto-abr-mark');
        if (!mark) return;
        if (event.key === 'Delete' || event.key === 'Backspace') {
            event.preventDefault();
            this.pick(event);
            this.remove();
            return;
        }
        const step = { ArrowLeft: -1, ArrowRight: 1 }[event.key];
        if (!step) return;
        event.preventDefault();
        const { ms, perMs } = this.svg().dataset;
        const time = Math.min(ms - 1 / perMs, Math.max(0, Number(mark.dataset.at) + (step * (event.shiftKey ? 4 : 1)) / perMs));
        mark.dataset.at = time;
        this.show(mark, time);
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(mark, time), 350);
    },

    remove() {
        if (!this.picked) return;
        clearTimeout(this.timer);
        this.$wire.mark(testId, this.picked.trace, this.picked.wave, null);
        this.picked = null;
    },
});
