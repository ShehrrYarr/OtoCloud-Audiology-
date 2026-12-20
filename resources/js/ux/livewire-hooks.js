/** Runs `register(Livewire)` once Livewire exists (it may load before or after this module). */
export function onLivewire(register) {
    if (window.Livewire?.hook) {
        register(window.Livewire);
    } else {
        document.addEventListener('livewire:init', () => register(window.Livewire), { once: true });
    }
}
