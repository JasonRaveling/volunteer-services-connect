import * as bootstrap from 'bootstrap';
window.bootstrap = bootstrap;
// Transitional glue for the Bootstrap modals/buttons still in the views (remove in phase 5).
import './bootstrap-bridge';

// Framework-free UI behaviours (T-040): state lives in aria-*, data-* and `hidden`.
import './dialog';
import './disclosure';
import './tabs';
import './dismiss';
import './autofocus';

import './theme';
import './confirm-submit';
import './copy-buttons';
import './congregation-quick-add';
import './department-overseers';
import './edit-lock';
import './template-editor';
import './two-factor';
import './security-keys';
