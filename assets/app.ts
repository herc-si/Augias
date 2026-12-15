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

// Registered only where the browser allows it: HTTPS, or localhost.
if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('/sw.js');
}
