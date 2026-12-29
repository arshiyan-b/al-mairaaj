import { useCallback, useEffect, useState } from "react";

// Page data, remembered while the student moves between pages: a page
// they have already seen shows at once and is refreshed in the background.
const cache = new Map(); // url => { data, at }
const pending = new Map(); // url => promise

export const LIVE_CLASSES_URL = "/api/student/live-classes-data";
export const BROWSE_URL = "/api/student/browse-live-classes-data";
export const WALLET_URL = "/api/student/wallet-data";
export const PROFILE_URL = "/api/student/profile-data";
/** `owner` is "batches/4" or "live-classes/9". */
export const materialsUrl = (owner) => `/api/${owner}/materials`;
export const batchUrl = (id) => `/api/student/live-class-batch/${id}`;

function request(url) {
  // The page itself starts the first request (see the preload Blade view).
  const early = window.__early;
  if (early?.url === url) {
    delete window.__early;
    return early.response;
  }
  return fetch(url, { headers: { Accept: "application/json" }, credentials: "same-origin" });
}

function load(url) {
  if (pending.has(url)) return pending.get(url);

  const promise = request(url)
    .then((res) => {
      if (res.status === 401 || res.status === 419) throw new Error("You have been logged out. Please log in again.");
      if (res.status === 404) throw new Error("This isn't available any more.");
      if (!res.ok) throw new Error("This page couldn't be loaded. Please try again.");
      return res.json();
    })
    .catch((err) => {
      throw err instanceof TypeError ? new Error("No connection. Check your internet and try again.") : err;
    })
    .then((data) => {
      cache.set(url, { data, at: Date.now() });
      return data;
    })
    .finally(() => pending.delete(url));

  pending.set(url, promise);
  return promise;
}

/** Load a page's data before it is opened, e.g. when a link is hovered or touched. */
export function prefetch(url) {
  if (Date.now() - (cache.get(url)?.at ?? 0) > 30000) load(url).catch(() => {});
}

/** Keep the remembered copy in step with a change made on the page. */
export function remember(url, change) {
  const entry = cache.get(url);
  if (entry) cache.set(url, { ...entry, data: { ...entry.data, ...change } });
}

export const prefetchOn = (url) => ({
  onMouseEnter: () => prefetch(url),
  onFocus: () => prefetch(url),
  onTouchStart: () => prefetch(url),
});

export function usePageData(url) {
  const [state, setState] = useState(() => ({ url, data: cache.get(url)?.data ?? null, error: null }));

  const refresh = useCallback(
    () =>
      load(url)
        .then((data) => setState({ url, data, error: null }))
        // Keep showing what we have if only the refresh failed.
        .catch((err) => setState((s) => (s.url === url && s.data ? s : { url, data: null, error: err.message }))),
    [url]
  );

  const retry = useCallback(() => {
    setState({ url, data: null, error: null });
    refresh();
  }, [url, refresh]);

  useEffect(() => {
    setState({ url, data: cache.get(url)?.data ?? null, error: null });
    refresh();

    const onReturn = () => {
      if (!document.hidden && Date.now() - (cache.get(url)?.at ?? 0) > 60000) refresh();
    };
    document.addEventListener("visibilitychange", onReturn);
    return () => document.removeEventListener("visibilitychange", onReturn);
  }, [url, refresh]);

  // Never show one page's data on another.
  const current = state.url === url ? state : { data: cache.get(url)?.data ?? null, error: null };
  return { data: current.data, error: current.error, retry, refresh };
}
