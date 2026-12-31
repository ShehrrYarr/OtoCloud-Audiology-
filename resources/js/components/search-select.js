/**
 * Herozi's searchable dropdown (Choices) as an Alpine component bound to a Livewire property.
 * Used through <x-search-select>, which holds the <select> with its options.
 *
 * Without Choices the plain <select> keeps working. The instance is destroyed when Alpine
 * tears the element down (wire:navigate, a new wire:key), so nothing leaks between pages.
 */
export default function searchSelect({ value, search = 'Search…', label = '' }) {
    return {
        value,
        choices: null,

        init() {
            const select = this.$refs.select;
            select.value = this.value ?? '';
            select.addEventListener('change', () => (this.value = select.value));

            if (window.Choices) {
                this.choices = new window.Choices(select, {
                    allowHTML: false,
                    shouldSort: false, // the server's order: archived doctors last
                    itemSelectText: '',
                    searchPlaceholderValue: search,
                    noResultsText: 'Nothing found',
                    noChoicesText: 'Nothing to choose',
                    searchFields: ['label'],
                    searchResultLimit: 100,
                    // Every typed word has to appear, in any order; small typing mistakes are forgiven.
                    fuseOptions: { useExtendedSearch: true, ignoreLocation: true, threshold: 0.25 },
                    labelId: label,
                });
                // A click on the label opens the list, as it focuses a plain <select>.
                if (label) {
                    this.onLabel = (event) => {
                        event.preventDefault();
                        this.choices?.showDropdown();
                    };
                    document.getElementById(label)?.addEventListener('click', this.onLabel);
                }
            }

            // Changed by the server, e.g. "Clear filters".
            this.$watch('value', (next) => {
                if (select.value === (next ?? '')) return;
                if (this.choices) this.choices.setChoiceByValue(next ?? '');
                else select.value = next ?? '';
            });
        },

        destroy() {
            document.getElementById(label)?.removeEventListener('click', this.onLabel);
            this.choices?.destroy();
            this.choices = null;
        },
    };
}
