import { bootHeroziShell } from './herozi-shell';
import datePicker from './components/date-picker';
import confirmAction from './components/confirm';
import audiometer from './components/audiometer';
import reportDesigner from './components/report-designer';

window.otoConfirm = confirmAction;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('datePicker', datePicker);
    window.Alpine.data('audiometer', audiometer);
    window.Alpine.data('reportDesigner', reportDesigner);
});

bootHeroziShell();
