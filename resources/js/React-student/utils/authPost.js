import { fetchCsrfToken } from "./csrf";

/**
 * Send one of the logged-out forms. Always resolves to { ok, data, message },
 * where `message` is ready to show if it didn't work.
 */
export async function authPost(url, body) {
  try {
    const token = await fetchCsrfToken();
    const res = await fetch(url, {
      method: "POST",
      headers: { Accept: "application/json", "Content-Type": "application/json", "X-CSRF-TOKEN": token },
      credentials: "include",
      body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({}));
    if (res.ok && data.status === "success") return { ok: true, data };

    const known = { 419: "Your session had expired. Please try again." }[res.status];
    const tooFast = res.status === 429 && (!data.message || data.message === "Too Many Attempts.");
    const message =
      known ||
      (tooFast && "Too many tries. Please wait a minute and try again.") ||
      (res.status < 500 && (Object.values(data.errors ?? {})[0]?.[0] || data.message)) ||
      "Something went wrong. Please try again.";
    return { ok: false, data, message };
  } catch {
    return { ok: false, data: {}, message: "We couldn't reach the server. Check your connection and try again." };
  }
}
