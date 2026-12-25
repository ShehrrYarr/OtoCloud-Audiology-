/**
 * Manual "virtual audiometer" modelled on the Diagnostic Suite channel panel.
 *
 * Channel 1 chooses what is being recorded (output = ear/transducer,
 * input = stimulus, level = dB HL). Channel 2 is the masking channel.
 * Nothing is sent to hardware: "Stimuli" / Enter simply stores the current
 * frequency + level as a threshold through Livewire.
 *
 * Keyboard (when focus is not in a text field):
 *   ↓ / ↑        cursor down / up the chart: louder +5 dB / softer −5 dB
 *   Shift+↑/↓    masking level ±5 dB
 *   ← / →        previous / next frequency (full octaves; half-octaves
 *                such as 750 Hz are reached by clicking the chart)
 *   Enter/Space  store threshold        N           store as no response
 *   Delete       remove point here (masked or not)   M   masking on/off
 *   Ctrl+Z       undo     Ctrl+Y / Ctrl+Shift+Z   redo  (last 10 steps; normal text undo in text boxes)
 */

// Channel 1 outputs → what gets stored. The server re-checks each combination (suite/audiometry guardCombination).
export const OUTPUTS = {
    phone_right: { label: 'Phone right', side: 'right', ear: 'right', conduction: 'air', transducer: 'phone' },
    phone_left: { label: 'Phone left', side: 'left', ear: 'left', conduction: 'air', transducer: 'phone' },
    bone_right: { label: 'Bone right', side: 'right', ear: 'right', conduction: 'bone', transducer: 'bone' },
    bone_left: { label: 'Bone left', side: 'left', ear: 'left', conduction: 'bone', transducer: 'bone' },
    ff1: { label: 'Free field 1', side: 'right', ear: 'ff1', conduction: 'free_field', transducer: 'free_field' },
    ff2: { label: 'Free field 2', side: 'left', ear: 'ff2', conduction: 'free_field', transducer: 'free_field' },
    insert_right: { label: 'Insert right', side: 'right', ear: 'right', conduction: 'air', transducer: 'insert' },
    insert_left: { label: 'Insert left', side: 'left', ear: 'left', conduction: 'air', transducer: 'insert' },
    hf_right: { label: 'HF phone R', side: 'right', ear: 'right', conduction: 'air', transducer: 'hf_phone', hf: true },
    hf_left: { label: 'HF phone L', side: 'left', ear: 'left', conduction: 'air', transducer: 'hf_phone', hf: true },
};

export const MASKING_OUTPUTS = {
    phone_right: 'Phone right', phone_left: 'Phone left', ff1: 'Free field 1', ff2: 'Free field 2',
    insert_right: 'Insert right', insert_left: 'Insert left', insert_mask: 'Insert mask',
    hf_right: 'HF phone R', hf_left: 'HF phone L', off: 'Off',
};

export const INPUTS = { tone: 'Tone', warble: 'Warble', nb: 'NB', wn: 'WN' };

const STANDARD = [125, 250, 500, 750, 1000, 1500, 2000, 3000, 4000, 6000, 8000];
const HIGH = [8000, 9000, 10000, 11200, 12500, 14000, 16000, 18000, 20000];
// Half-octaves are skipped when stepping; clicking the chart still reaches them.
export const HALF_OCTAVES = [750, 1500, 3000, 6000];
const SIDE_SWAP = {
    phone_right: 'phone_left', phone_left: 'phone_right', bone_right: 'bone_left', bone_left: 'bone_right',
    ff1: 'ff2', ff2: 'ff1', insert_right: 'insert_left', insert_left: 'insert_right', hf_right: 'hf_left', hf_left: 'hf_right',
};

const clamp = (value, min, max) => Math.min(max, Math.max(min, value));

/**
 * Next frequency when stepping one place left (-1) or right (+1).
 * Half-octaves are skipped; from a half-octave the move goes to the full
 * octave on that side (750 → 1000 or 500). Stays put at either end.
 */
export function nextFrequency(list, current, direction) {
    const steps = list.filter((f) => !HALF_OCTAVES.includes(f));
    const index = steps.indexOf(current);
    if (index !== -1) return steps[clamp(index + direction, 0, steps.length - 1)];
    const candidates = direction > 0 ? steps.filter((f) => f > current) : steps.filter((f) => f < current).reverse();
    return candidates[0] ?? current;
}

function isTyping(event) {
    const el = event.target;
    return el && (el.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName));
}

/** Text boxes keep the browser's own Ctrl+Z (undo typing); checkboxes and buttons do not. */
function isTextEntry(el) {
    if (!el) return false;
    if (el.isContentEditable || el.tagName === 'TEXTAREA') return true;
    return el.tagName === 'INPUT' && !['checkbox', 'radio', 'button', 'submit', 'reset', 'range', 'color', 'file'].includes(el.type);
}

/** Keys pressed in a menu (e.g. Delete AC / BC) move through the menu, not the audiometer. */
function isControlKey(event) {
    return Boolean(event.target?.closest?.('.dropdown-menu, [data-bs-toggle="dropdown"]'));
}

export default function audiometer({ geometry, hfGeometry, curve, hf }) {
    return {
        outputs: OUTPUTS,
        maskingOutputs: MASKING_OUTPUTS,
        inputs: INPUTS,
        geometry,
        hfGeometry,
        hf,
        curve,

        ch1: { output: 'phone_right', input: 'tone', db: 30, mode: 'man' },
        ch2: { output: 'phone_left', input: 'nb', db: 40, mode: 'rev' },
        masking: false,
        pulse: 'single',
        frequency: 1000,
        hover: null,
        busy: false,

        init() {
            this.onKey = this.onKey.bind(this);
            window.addEventListener('keydown', this.onKey);
            // Livewire tells us when the HF option changes.
            this.$watch('hf', () => this.snapFrequency());
        },

        destroy() {
            window.removeEventListener('keydown', this.onKey);
        },

        get output() {
            return OUTPUTS[this.ch1.output];
        },

        get side() {
            return this.output.side;
        },

        get frequencies() {
            if (this.output.hf) return HIGH;
            return this.hf ? [...STANDARD, ...HIGH.slice(1)] : STANDARD;
        },

        get frequencyLabel() {
            return this.frequency >= 1000 ? `${this.frequency} Hz` : `${this.frequency} Hz`;
        },

        get isMasked() {
            return this.masking && this.ch2.output !== 'off';
        },

        setOutput(key) {
            this.ch1.output = key;
            // Sensible masking default: the opposite ear.
            const opposite = SIDE_SWAP[key];
            if (opposite && MASKING_OUTPUTS[opposite]) this.ch2.output = opposite;
            this.snapFrequency();
        },

        snapFrequency() {
            const list = this.frequencies;
            if (!list.includes(this.frequency)) {
                this.frequency = list.reduce((best, f) => (Math.abs(f - this.frequency) < Math.abs(best - this.frequency) ? f : best), list[0]);
            }
        },

        stepFrequency(direction) {
            this.frequency = nextFrequency(this.frequencies, this.frequency, direction);
        },

        stepLevel(direction) {
            this.ch1.db = clamp(this.ch1.db + 5 * direction, -10, 120);
        },

        stepMasking(direction) {
            this.ch2.db = clamp(this.ch2.db + 5 * direction, 0, 120);
        },

        payload(noResponse = false) {
            return {
                ear: this.output.ear,
                conduction: this.output.conduction,
                transducer: this.output.transducer,
                stimulus: this.ch1.input,
                masked: this.isMasked,
                masking_level_db: this.isMasked ? this.ch2.db : null,
                curve_type: this.curve,
                frequency_hz: this.frequency,
                db_hl: this.ch1.db,
                no_response: noResponse,
            };
        },

        async store(noResponse = false) {
            if (this.busy) return;
            this.busy = true;
            try {
                const stored = await this.$wire.storePoint(this.payload(noResponse));
                // Diagnostic Suite habit: move on to the next octave after storing
                // (not when the entry was refused, e.g. unmasked over a masked threshold).
                if (stored !== false) this.stepFrequency(1);
            } finally {
                this.busy = false;
            }
        },

        /** Del: remove the point drawn at the cursor, masked or not (the server picks masked first). */
        async remove() {
            const p = this.payload();
            await this.$wire.deletePointAt(p.ear, p.conduction, p.frequency_hz);
        },

        // ---- Chart interaction -------------------------------------------------

        geometryFor() {
            return this.hf || this.output.hf ? this.hfGeometry : this.geometry;
        },

        fromPointer(event, svgEl) {
            const g = this.geometryFor();
            const rect = svgEl.getBoundingClientRect();
            const scale = g.width / rect.width;
            const x = (event.clientX - rect.left) * scale;
            const y = (event.clientY - rect.top) * scale;
            if (x < g.left || x > g.left + g.plotWidth || y < g.top - 6 || y > g.top + g.plotHeight + 6) return null;

            const octave = ((x - g.left) / g.plotWidth) * g.spanOctaves - g.padOctaves;
            const freqRaw = 125 * 2 ** octave;
            const list = this.frequencies;
            const frequency = list.reduce((best, f) => (Math.abs(Math.log2(f / freqRaw)) < Math.abs(Math.log2(best / freqRaw)) ? f : best), list[0]);
            const dbRaw = g.minDb + ((y - g.top) / g.plotHeight) * (g.maxDb - g.minDb);
            const db = clamp(Math.round(dbRaw / 5) * 5, -10, 120);
            return { frequency, db };
        },

        hoverChart(side, event) {
            const svg = event.currentTarget.querySelector('svg.oto-audiogram');
            const hit = svg && this.fromPointer(event, svg);
            this.hover = hit ? { side, ...hit } : null;
        },

        clickChart(side, event) {
            const svg = event.currentTarget.querySelector('svg.oto-audiogram');
            const hit = svg && this.fromPointer(event, svg);
            if (!hit) return;
            if (side !== this.side) this.setOutput(SIDE_SWAP[this.ch1.output]);
            this.frequency = hit.frequency;
            this.ch1.db = hit.db;
            this.store(event.shiftKey);
        },

        /** Position (in viewBox units) of the cursor / hover marker for a chart side. */
        marker(side, kind = 'cursor') {
            const g = this.geometryFor();
            const source = kind === 'cursor' ? (side === this.side ? { frequency: this.frequency, db: this.ch1.db } : null)
                : (this.hover && this.hover.side === side ? this.hover : null);
            if (!source) return null;
            const octave = Math.log2(source.frequency / 125) + g.padOctaves;
            return {
                x: g.left + (octave / g.spanOctaves) * g.plotWidth,
                y: g.top + ((source.db - g.minDb) / (g.maxDb - g.minDb)) * g.plotHeight,
            };
        },

        // ---- Keyboard ------------------------------------------------------------

        onKey(event) {
            // Undo / redo the last AUD steps (the server keeps the history).
            if ((event.ctrlKey || event.metaKey) && !event.altKey && !isTextEntry(event.target)) {
                const key = event.key.toLowerCase();
                if (key === 'z' || key === 'y') {
                    event.preventDefault();
                    if (key === 'y' || event.shiftKey) this.$wire.redo();
                    else this.$wire.undo();
                    return;
                }
            }
            if (isTyping(event) || isControlKey(event) || event.ctrlKey || event.metaKey || event.altKey) return;
            const handled = {
                // The audiogram puts louder levels lower down, so ↓ moves the cursor down (+5 dB).
                ArrowUp: () => (event.shiftKey ? this.stepMasking(1) : this.stepLevel(-1)),
                ArrowDown: () => (event.shiftKey ? this.stepMasking(-1) : this.stepLevel(1)),
                ArrowLeft: () => this.stepFrequency(-1),
                ArrowRight: () => this.stepFrequency(1),
                Enter: () => this.store(false),
                ' ': () => this.store(false),
                n: () => this.store(true),
                N: () => this.store(true),
                m: () => (this.masking = !this.masking),
                M: () => (this.masking = !this.masking),
                Delete: () => this.remove(),
                Backspace: () => this.remove(),
            }[event.key];

            if (handled) {
                event.preventDefault();
                handled();
            }
        },
    };
}
