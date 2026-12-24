// Used by the teacher portal and the admin side.
// A recording is sent in small pieces, so a dropped connection only costs the
// piece in flight and choosing the same file again later picks up where it stopped.

const RETRY_WAITS = [1, 2, 4, 8, 15, 30, 30]; // seconds
const SMALLEST_PIECE = 128 * 1024;

const wait = (seconds) => new Promise((done) => setTimeout(done, seconds * 1000));

function csrfToken() {
  const cookie = document.cookie.split("; ").find((row) => row.startsWith("XSRF-TOKEN="));
  return cookie ? decodeURIComponent(cookie.slice("XSRF-TOKEN=".length)) : "";
}

async function request(url, options = {}) {
  const res = await fetch(url, {
    ...options,
    credentials: "same-origin",
    headers: { Accept: "application/json", "X-XSRF-TOKEN": csrfToken(), ...options.headers },
  });
  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    const message = data.errors ? Object.values(data.errors)[0][0] : data.message;
    throw Object.assign(new Error(message || `Something went wrong (${res.status}).`), { status: res.status });
  }
  return data;
}

export const loadRecordings = (classId) => request(`/api/live-classes/${classId}/recordings`);
export const deleteRecording = (id) => request(`/api/class-recordings/${id}`, { method: "DELETE" });

/**
 * onProgress receives { sent, total, retrying }. Pass an AbortSignal to stop;
 * the part already sent is kept for next time.
 */
export async function uploadRecording(classId, file, title, { onProgress = () => {}, signal } = {}) {
  const upload = await request(`/api/live-classes/${classId}/recordings`, {
    method: "POST",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify({ title, filename: file.name, size: file.size }),
    signal,
  });

  let sent = upload.received;
  let piece = upload.chunk_bytes;
  let failures = 0;
  onProgress({ sent, total: file.size });

  for (;;) {
    try {
      const result = await request(`/api/class-recordings/${upload.id}/chunk`, {
        method: "POST",
        headers: { "Content-Type": "application/octet-stream", "X-Upload-Offset": String(sent) },
        body: file.slice(sent, sent + piece),
        signal,
      });
      sent = result.received;
      failures = 0;
      onProgress({ sent, total: file.size });
      if (result.done) return;
    } catch (error) {
      if (signal?.aborted) throw error;

      if (error.status === 413 && piece > SMALLEST_PIECE) {
        piece = Math.max(SMALLEST_PIECE, Math.floor(piece / 2)); // the web server wants smaller pieces
        continue;
      }
      if (error.status === 401) throw new Error("You were logged out. Log in and choose the same file to continue the upload.");
      if (error.status === 419) await fetch("/csrf-token", { credentials: "same-origin" }).catch(() => {});
      else if (error.status && error.status < 500 && error.status !== 429) throw error;

      if (failures >= RETRY_WAITS.length) {
        throw new Error("The connection was lost. Choose the same file again to continue from where it stopped.");
      }
      onProgress({ sent, total: file.size, retrying: true });
      await wait(RETRY_WAITS[failures++]);
    }
  }
}

export function formatSize(bytes) {
  const mb = bytes / 1048576;
  if (mb >= 1024) return `${Number((mb / 1024).toFixed(1))} GB`;
  return mb >= 10 ? `${Math.round(mb)} MB` : `${mb.toFixed(1)} MB`;
}

/** "about 12 min left", from how fast this upload has gone so far. */
export function timeLeft({ sent, total }, startedAt, startedFrom) {
  const seconds = (Date.now() - startedAt) / 1000;
  const speed = (sent - startedFrom) / seconds;
  if (seconds < 4 || !(speed > 0)) return "";
  const left = (total - sent) / speed;
  if (left < 60) return "less than a minute left";
  const minutes = Math.round(left / 60);
  return minutes < 60 ? `about ${minutes} min left` : `about ${Math.floor(minutes / 60)} h ${minutes % 60} min left`;
}
