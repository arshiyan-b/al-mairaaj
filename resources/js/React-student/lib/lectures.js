import { getCsrfToken } from "@/lib/csrf";

export class ApiError extends Error {
  constructor(message, status) {
    super(message);
    this.status = status;
  }
}

export async function lectureApi(url, { method = "GET", body, keepalive = false } = {}) {
  const token = getCsrfToken();

  const res = await fetch(url, {
    method,
    keepalive,
    credentials: "same-origin",
    headers: {
      Accept: "application/json",
      ...(body ? { "Content-Type": "application/json" } : {}),
      ...(token ? { "X-XSRF-TOKEN": token } : {}),
    },
    body: body ? JSON.stringify(body) : undefined,
  });

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
    throw new ApiError(first || data?.message || `Request failed (${res.status})`, res.status);
  }

  return data;
}

export function formatDuration(totalSeconds) {
  if (!totalSeconds) return "--:--";
  const s = Math.max(0, Math.floor(totalSeconds));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const pad = (n) => String(n).padStart(2, "0");
  return h ? `${h}:${pad(m)}:${pad(s % 60)}` : `${m}:${pad(s % 60)}`;
}

export function formatMoney(value) {
  return `Rs ${Number(value || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}
