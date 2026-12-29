// Used by the teacher portal, the admin side and the student portal.
import { formatSize, request, uploadFile } from "./uploads";

export { formatSize, timeLeft } from "./uploads";

// `owner` is what the files are shared with: "batches/4" or "live-classes/9".
export const loadMaterials = (owner) => request(`/api/${owner}/materials`);
export const deleteMaterial = (id) => request(`/api/batch-materials/${id}`, { method: "DELETE" });

const extensionOf = (name) => (name.includes(".") ? name.split(".").pop().toLowerCase() : "");

/** "PDF", "Word document": what a file is, in words. */
export function kindOf({ type, extension }) {
  if (type === "video") return "Video";
  if (/^docx?$/.test(extension)) return "Word document";
  if (/^pptx?$/.test(extension)) return "PowerPoint";
  if (/^xlsx?$/.test(extension)) return "Excel sheet";
  return extension === "pdf" ? "PDF" : "Picture";
}

/** Why a chosen file can't be uploaded, or null. `limits` is what loadMaterials returned. */
function problemWith(file, limits) {
  const extension = extensionOf(file.name);
  if (!limits.accept.split(",").includes(`.${extension}`)) return "This type of file isn't supported.";
  if (file.size === 0) return "This file is empty.";
  const max = limits.max_bytes[limits.video_extensions.includes(extension) ? "video" : "document"];
  return file.size > max ? `This file is ${formatSize(file.size)}. The limit is ${formatSize(max)}.` : null;
}

let nextKey = 1;

/** Turn chosen files into upload items, titled after their file name. */
export const toItems = (files, limits) =>
  [...files].map((file) => {
    const error = problemWith(file, limits);
    return {
      key: nextKey++,
      file,
      title: file.name.replace(/\.[^.]+$/, "").replace(/_+/g, " ").trim() || file.name,
      status: error ? "refused" : "waiting", // then uploading, failed, or done
      error,
    };
  });

/** Upload the waiting items one after another. A failed one doesn't stop the rest. */
export async function uploadItems(owner, items, { signal, onChange }) {
  for (const item of items.filter((i) => i.status === "waiting" || i.status === "failed")) {
    if (signal.aborted) return;
    const begun = {};
    onChange(item.key, { status: "uploading", error: null, progress: { sent: 0, total: item.file.size } });

    try {
      await uploadFile(
        { startUrl: `/api/${owner}/materials`, pieceUrl: (id) => `/api/batch-materials/${id}/chunk` },
        item.file,
        item.title.trim() || item.file.name,
        {
          signal,
          onProgress(progress) {
            begun.at ??= Date.now();
            begun.from ??= progress.sent;
            onChange(item.key, { progress: { ...progress, startedAt: begun.at, startedFrom: begun.from } });
          },
        },
      );
      onChange(item.key, { status: "done" });
    } catch (error) {
      onChange(item.key, signal.aborted ? { status: "waiting" } : { status: "failed", error: error.message });
    }
  }
}

export const ACCEPTED_TEXT = (limits) =>
  `Videos (MP4, MOV, WebM) up to ${formatSize(limits.max_bytes.video)}. PDF, Word, PowerPoint, Excel, JPG or PNG up to ${formatSize(limits.max_bytes.document)}.`;
