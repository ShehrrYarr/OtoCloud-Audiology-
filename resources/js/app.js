import { bootHeroziShell } from './herozi-shell';
import datePicker from './components/date-picker';
import confirmAction from './components/confirm';
import audiometer from './components/audiometer';

window.otoConfirm = confirmAction;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('datePicker', datePicker);
    window.Alpine.data('audiometer', audiometer);
});

bootHeroziShell();
