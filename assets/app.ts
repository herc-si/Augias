// The type of the editorial, friendly and photographer document designs,
// served by the instance: from Google, every reader of an invoice would hand
// their address over to it. A browser only fetches the files a page uses.
import '@fontsource/cormorant-garamond/400.css';
import '@fontsource/cormorant-garamond/400-italic.css';
import '@fontsource/cormorant-garamond/600.css';
import '@fontsource/cormorant-garamond/600-italic.css';
import '@fontsource/cormorant-garamond/700.css';
import './scss/app.scss';
import './webmcp';

// @ts-expect-error - No types available
import CsrfProtection from '@solidworx/platform/controllers/csrf_protection';
// @ts-expect-error - No types available
import Loading from '@solidworx/platform/controllers/loading';
// @ts-expect-error - No types available
import Modal from '@solidworx/platform/controllers/modal';

import CheckboxSelectAll from '@stimulus-components/checkbox-select-all';
import PasswordVisibility from '@stimulus-components/password-visibility';
import Clipboard from '@stimulus-components/clipboard';

import { startStimulusApp } from '@symfony/stimulus-bridge';
import PasswordStrength from './controllers/password-strength-controller';
import { watchOpenCompany } from './open-company';
import { watchUnsavedForms } from './unsaved-form';

export const app = startStimulusApp(require.context(
    '@symfony/stimulus-bridge/lazy-controller-loader!./controllers',
    true,
    /\.[jt]sx?$/
));

app.register('checkbox-select-all', CheckboxSelectAll);
app.register('password-visibility', PasswordVisibility);
app.register('clipboard', Clipboard);
app.register('password-strength', PasswordStrength);

app.register('csrf-protection', CsrfProtection);
app.register('loading', Loading);
app.register('modal', Modal);

export default app

// What used to be inline scripts in the base layout: the CSP allows none.
const instanceLabel = document.querySelector<HTMLElement>('[data-instance-label]')?.dataset.instanceLabel;
if (instanceLabel) {
    document.title = `[${instanceLabel}] ${document.title}`;
}

watchOpenCompany();

// Before the bar below: a page the reader chose to stay on is not leaving.
watchUnsavedForms();

// A tap must be seen to be taken: over a phone network the next page can need a
// second, during which the current one would not move. A download leaves the
// page in place, so the bar also stops by itself.
const leaving = 'is-leaving';
let leavingTimer = 0;
window.addEventListener('beforeunload', (event) => {
    if (event.defaultPrevented) {
        return;
    }

    document.documentElement.classList.add(leaving);
    window.clearTimeout(leavingTimer);
    leavingTimer = window.setTimeout(() => document.documentElement.classList.remove(leaving), 8000);
});
// Coming back with the browser's button shows the page as it was left.
window.addEventListener('pageshow', () => document.documentElement.classList.remove(leaving));

// Registered only where the browser allows it: HTTPS, or localhost.
if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('/sw.js');
}
