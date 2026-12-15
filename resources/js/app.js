import './workout-draft-guard.js';
import './workout-ordering.js';
import './workout-logging.js';
import './food-illustration-cropper.js';
import './account-data-download.js';
import { moduleVisibility } from './module-visibility.js';
import { habitChecklist } from './habit-checklist.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('moduleVisibility', moduleVisibility);
    window.Alpine.data('habitChecklist', habitChecklist);
});
