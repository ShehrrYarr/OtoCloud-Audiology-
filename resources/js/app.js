import { bootHeroziShell } from './herozi-shell';
import datePicker from './components/date-picker';
import birthDate from './components/birth-date';
import reportForm from './components/report-form';
import historyChecks from './components/history-checks';
import confirmAction from './components/confirm';
import audiometer from './components/audiometer';
import reportDesigner from './components/report-designer';
import frameDesigner from './components/frame-designer';
import doctorPicker from './components/doctor-picker';
import searchSelect from './components/search-select';
import abrMarks from './components/abr-marks';
import { initBusy, withConfirmTracking } from './ux/busy';
import { initDownloads } from './ux/downloads';
import { initSaveStatus } from './ux/save-status';
import { initConnection } from './ux/connection';
import { initLaptopSwitch, laptopSwitch } from './ux/laptop-switch';
import { initTransitions } from './ux/transitions';
import { initNumberDashes } from './ux/number-dashes';
import { initFieldErrors } from './ux/field-errors';
import { initRequestErrors } from './ux/request-errors';

window.otoConfirm = withConfirmTracking(confirmAction);

document.addEventListener('alpine:init', () => {
    window.Alpine.data('datePicker', datePicker);
    window.Alpine.data('birthDate', birthDate);
    window.Alpine.data('reportForm', reportForm);
    window.Alpine.data('historyChecks', historyChecks);
    window.Alpine.data('audiometer', audiometer);
    window.Alpine.data('reportDesigner', reportDesigner);
    window.Alpine.data('frameDesigner', frameDesigner);
    window.Alpine.data('doctorPicker', doctorPicker);
    window.Alpine.data('searchSelect', searchSelect);
    window.Alpine.data('abrMarks', abrMarks);
    window.Alpine.data('laptopSwitch', laptopSwitch);
});

bootHeroziShell();
initBusy();
initDownloads();
initSaveStatus();
initLaptopSwitch();
initConnection();
initTransitions();
initNumberDashes();
initFieldErrors();
initRequestErrors();
