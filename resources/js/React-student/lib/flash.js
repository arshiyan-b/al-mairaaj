// A message for the next page: set by the server when it redirects (see the
// preload Blade view) or by a page just before it navigates.
export function setFlash(flash) {
  window.__flash = flash;
}

/** Read it once, so it isn't shown again later. */
export function takeFlash() {
  const flash = window.__flash;
  delete window.__flash;
  return flash?.success || flash?.error ? flash : null;
}
