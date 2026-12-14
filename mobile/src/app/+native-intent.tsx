/**
 * Links that open the app. `panmotive://auth?...` is the end of "Continue with Google": the sign-in
 * screen reads it from the browser session, so the router must not open a page for it.
 */
export function redirectSystemPath({ path, initial }: { path: string; initial: boolean }) {
  if (/^(panmotive:\/\/|\/)auth(\?|$)/.test(path)) return initial ? '/' : '';
  return path;
}
