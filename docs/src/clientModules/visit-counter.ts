/**
 * Counts the visits of the published site with a GoatCounter instance: the
 * page, its title and where the visitor came from, nothing else. No cookie,
 * nothing stored in the browser, no script loaded from elsewhere.
 *
 * The address comes from the build that publishes the site
 * (AUGIAS_VISIT_COUNTER_URL, see docusaurus.config.ts). Anywhere else it is
 * empty and nothing is sent.
 */

import siteConfig from '@generated/docusaurus.config';

interface Location {
  pathname: string;
}

const endpoint = siteConfig.customFields?.visitCounterUrl as string | undefined;

/**
 * Where the visitor came from: the page, without what follows its address (a
 * search, an identifier), or the label of a link of ours, as in
 * `?ref=plaquette` on a leaflet. The bare domain redirects here, which would
 * make it the origin of every visit: its page hands the real one over the
 * same way (domain-root.html).
 */
function origin(): string {
  const ref = new URLSearchParams(window.location.search).get('ref') ?? '';
  if (/^[\p{L}\p{N}_. -]{1,60}$/u.test(ref)) return ref;
  try {
    const url = new URL(ref || document.referrer);
    return url.host === window.location.host ? '' : url.origin + url.pathname;
  } catch {
    return '';
  }
}

function refused(): boolean {
  const {globalPrivacyControl} = navigator as Navigator & {
    globalPrivacyControl?: boolean;
  };
  return globalPrivacyControl === true || navigator.doNotTrack === '1';
}

export function onRouteDidUpdate({
  location,
  previousLocation,
}: {
  location: Location;
  previousLocation: Location | null;
}): void {
  // An anchor or a search on the same page is not another page.
  if (!endpoint || location.pathname === previousLocation?.pathname) return;
  if (refused() || navigator.webdriver) return;

  const referrer = previousLocation ? '' : origin();

  // The title of the new page is set just after the route changes.
  window.setTimeout(() => {
    const query = new URLSearchParams({p: location.pathname, t: document.title});
    if (referrer) query.set('r', referrer);
    navigator.sendBeacon(`${endpoint}?${query}`);
  }, 100);
}
