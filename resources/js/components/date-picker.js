/**
 * Herozi's Air Datepicker as an Alpine component bound to a Livewire property.
 *
 *   <div x-data="datePicker({ value: $wire.entangle('scheduled_at'), timepicker: true })" wire:ignore>
 *       <input x-ref="input" class="form-control">
 *   </div>
 *
 * Values travel as ISO strings: "YYYY-MM-DD" or "YYYY-MM-DDTHH:mm".
 * The picker instance is destroyed when Alpine tears the element down
 * (wire:navigate, morphs), so no calendars leak between pages.
 */
const EN = {
    days: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    daysShort: ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'],
    daysMin: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
    months: ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    monthsShort: ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    today: 'Today',
    clear: 'Clear',
    dateFormat: 'dd/MM/yyyy',
    timeFormat: 'hh:mm aa',
    firstDay: 1,
};

const pad = (n) => String(n).padStart(2, '0');

function toIso(date, withTime) {
    if (!date) return null;
    const day = `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
    return withTime ? `${day}T${pad(date.getHours())}:${pad(date.getMinutes())}` : day;
}

function fromIso(value) {
    if (!value) return null;
    const [datePart, timePart = '00:00'] = String(value).replace(' ', 'T').split('T');
    const [y, m, d] = datePart.split('-').map(Number);
    const [hh, mm] = timePart.split(':').map(Number);
    if (!y || !m || !d) return null;
    return new Date(y, m - 1, d, hh || 0, mm || 0);
}

export default function datePicker({ value, timepicker = false, maxDate = null, minDate = null }) {
    return {
        value,
        picker: null,
        syncing: false,

        init() {
            if (!window.AirDatepicker) return;

            this.picker = new window.AirDatepicker(this.$refs.input, {
                locale: EN,
                timepicker,
                autoClose: !timepicker,
                buttons: ['today', 'clear'],
                maxDate: maxDate ? fromIso(maxDate) : '',
                minDate: minDate ? fromIso(minDate) : '',
                selectedDates: this.value ? [fromIso(this.value)] : [],
                onSelect: ({ date }) => {
                    if (this.syncing) return;
                    this.value = toIso(Array.isArray(date) ? date[0] : date, timepicker);
                },
            });

            // Server-side changes (e.g. another client loaded) flow back into the calendar.
            this.$watch('value', (next) => {
                if (!this.picker) return; // already closed, e.g. by opening another session
                const current = toIso(this.picker.selectedDates[0], timepicker);
                if (next === current) return;
                this.syncing = true;
                this.picker.clear({ silent: true });
                const parsed = fromIso(next);
                if (parsed) this.picker.selectDate(parsed, { silent: true, updateTime: true });
                this.syncing = false;
            });
        },

        destroy() {
            this.picker?.destroy();
            this.picker = null;
        },
    };
}
