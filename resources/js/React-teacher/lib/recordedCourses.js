import { getCsrfToken } from "@/lib/csrf";

export const inputClass =
  "w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600";

function firstError(data, fallback) {
  const first = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
  return first || data?.message || fallback;
}

// JSON or FormData request against the teacher API, throwing the first
// validation message on failure.
export async function apiRequest(url, { method = "GET", body } = {}) {
  const token = getCsrfToken();
  const isForm = body instanceof FormData;

  const res = await fetch(url, {
    method,
    headers: {
      Accept: "application/json",
      ...(body && !isForm ? { "Content-Type": "application/json" } : {}),
      ...(token ? { "X-XSRF-TOKEN": token } : {}),
    },
    credentials: "same-origin",
    body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
  });

  const data = await res.json().catch(() => ({}));

  if (!res.ok) throw new Error(firstError(data, `Request failed (${res.status})`));

  return data;
}

// Lecture files can be very large - XHR (unlike fetch) reports upload progress.
export function uploadWithProgress(url, formData, onProgress) {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest();
    xhr.open("POST", url);
    xhr.withCredentials = true;
    xhr.setRequestHeader("Accept", "application/json");

    const token = getCsrfToken();
    if (token) xhr.setRequestHeader("X-XSRF-TOKEN", token);

    xhr.upload.onprogress = (e) => {
      if (e.lengthComputable) onProgress(Math.round((e.loaded / e.total) * 100));
    };

    xhr.onload = () => {
      let data = {};
      try {
        data = JSON.parse(xhr.responseText);
      } catch {
        // non-JSON response (e.g. PHP's post_max_size rejection)
      }

      if (xhr.status >= 200 && xhr.status < 300) {
        resolve(data);
      } else if (xhr.status === 413) {
        reject(new Error("The file is larger than the server allows."));
      } else {
        reject(new Error(firstError(data, `Upload failed (${xhr.status})`)));
      }
    };

    xhr.onerror = () => reject(new Error("Network error while uploading. Please try again."));

    xhr.send(formData);
  });
}

export function formatDuration(totalSeconds) {
  if (totalSeconds == null || totalSeconds === "") return "-";
  const s = Math.max(0, Math.floor(totalSeconds));
  const h = Math.floor(s / 3600);
  const m = Math.floor((s % 3600) / 60);
  const sec = s % 60;
  const pad = (n) => String(n).padStart(2, "0");
  return h ? `${h}:${pad(m)}:${pad(sec)}` : `${pad(m)}:${pad(sec)}`;
}

export function parseTimestamp(value) {
  const parts = String(value).split(":").map((p) => parseInt(p, 10) || 0);
  return parts.reduce((total, part) => total * 60 + part, 0);
}

export function formatBytes(bytes) {
  if (!bytes) return "";
  const mb = bytes / 1048576;
  return mb >= 1024 ? `${(mb / 1024).toFixed(2)} GB` : `${mb.toFixed(1)} MB`;
}
