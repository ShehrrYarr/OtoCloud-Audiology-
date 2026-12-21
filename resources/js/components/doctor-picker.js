/*
 * "Referred by" on the client form: a searchable list of the lab's doctors (ARIA combobox)
 * with "+ Add 'Dr. X'" when the name isn't there. The chosen id is entangled with Livewire.
 *
 *   x-data="doctorPicker({ options: [...], value: $wire.entangle('form.referring_doctor_id') })"
 *
 * Quick add calls $wire.quickAddDoctor(name, force), which answers either
 * { doctor: option } or { similar: [option, ...] } (a similar doctor already exists).
 */
const TITLES = new Set(['dr', 'doctor', 'prof', 'professor', 'mr', 'mrs', 'ms', 'miss', 'assoc', 'asst', 'assistant', 'associate', 'brig', 'col', 'maj', 'lt', 'gen']);

// Same rule as App\Support\DoctorNames::key(): lowercase, no titles, dots or extra spaces.
const nameKey = (text) => (text || '')
    .toLowerCase()
    .split(/[\s.,\-/()]+/)
    .filter((word) => word && !TITLES.has(word))
    .join(' ');

export default function doctorPicker({ options = [], value = null }) {
    return {
        options,
        value,
        query: '',
        open: false,
        active: 0,
        busy: false,
        error: '',
        similar: [],

        get selected() {
            return this.options.find((o) => o.id === this.value) ?? null;
        },

        get matches() {
            const words = nameKey(this.query).split(' ').filter(Boolean);
            return this.options
                .filter((o) => !o.archived)
                .filter((o) => words.every((w) => o.key.includes(w) || (o.details || '').toLowerCase().includes(w)))
                .slice(0, 50);
        },

        // "+ Add" is offered for a typed name that isn't exactly one of the doctors.
        get canAdd() {
            const key = nameKey(this.query);
            return key.length >= 3 && !this.options.some((o) => !o.archived && o.key === key);
        },

        get itemCount() {
            return this.matches.length + (this.canAdd ? 1 : 0);
        },

        show() {
            this.open = true;
            this.active = 0;
            this.similar = [];
            this.error = '';
        },

        close() {
            this.open = false;
            this.similar = [];
        },

        move(step) {
            if (!this.open) {
                this.show();
                return;
            }
            if (this.itemCount === 0) return;
            this.active = (this.active + step + this.itemCount) % this.itemCount;
            this.$nextTick(() => this.$refs.list?.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' }));
        },

        enter() {
            if (!this.open) return;
            if (this.active < this.matches.length) {
                this.choose(this.matches[this.active]);
            } else if (this.canAdd) {
                this.add(false);
            }
        },

        choose(option) {
            if (!this.options.some((o) => o.id === option.id)) this.options.push(option);
            this.value = option.id;
            this.query = '';
            this.close();
            this.$refs.input?.focus();
        },

        clear() {
            this.value = null;
            this.query = '';
            this.$refs.input?.focus();
        },

        async add(force) {
            const name = this.query.trim();
            if (this.busy || nameKey(name).length < 3) return;
            this.busy = true;
            this.error = '';
            try {
                const result = await this.$wire.quickAddDoctor(name, force);
                if (result?.doctor) {
                    this.choose(result.doctor);
                } else if (result?.similar?.length) {
                    this.similar = result.similar;
                } else if (result?.error) {
                    this.error = result.error;
                }
            } finally {
                this.busy = false;
            }
        },

        optionId(index) {
            return `${this.$id('doctor-option')}-${index}`;
        },
    };
}
