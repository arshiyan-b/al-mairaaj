import { getCsrfToken } from "./csrf";

/**
 * Send a form to the server. `body` is an object or FormData. Failed
 * validation throws an error with `fields`: { name: "message" }.
 */
export async function post(url, body) {
  const isForm = body instanceof FormData;
  const token = getCsrfToken();
  let res;

  try {
    res = await fetch(url, {
      method: "POST",
      credentials: "same-origin",
      headers: {
        Accept: "application/json",
        ...(isForm ? {} : { "Content-Type": "application/json" }),
        ...(token ? { "X-XSRF-TOKEN": token } : {}),
      },
      body: isForm ? body : JSON.stringify(body),
    });
  } catch {
    throw new Error("No connection. Check your internet and try again.");
  }

  const data = await res.json().catch(() => ({}));
  if (res.ok) return data;

  const error = new Error(
    {
      401: "You have been logged out. Please log in again.",
      413: "That file is too large.",
      419: "This page has been open too long. Please refresh it and try again.",
      429: "Too many tries. Please wait a minute and try again.",
    }[res.status] || (res.status < 500 && data.message) || "Something went wrong. Please try again."
  );
  error.fields = Object.fromEntries(Object.entries(data.errors ?? {}).map(([name, messages]) => [name, messages[0]]));
  throw error;
}
