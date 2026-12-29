import React, { useCallback, useEffect, useRef, useState } from "react";
import { FileText, Play, Trash2, UploadCloud, Video, X } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { ACCEPTED_TEXT, deleteMaterial, formatSize, kindOf, loadMaterials, timeLeft, toItems, uploadItems } from "../../shared/batchMaterials";

const small = "inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50";

// Videos and documents for the students of one batch or one live class.
// `owner` is "batches/4" or "live-classes/9"; `kind` is "batch" or "class".
export default function BatchMaterials({ owner, kind = "batch", onCount }) {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState(null);
  const [items, setItems] = useState([]); // files chosen for upload
  const [uploading, setUploading] = useState(false);
  const [dragging, setDragging] = useState(false);
  const [playing, setPlaying] = useState(null);
  const abortRef = useRef(null);

  const load = useCallback(
    () =>
      loadMaterials(owner)
        .then((result) => {
          setData(result);
          onCount?.(result.materials.length);
        })
        .catch((err) => setError(err.message)),
    [owner, onCount],
  );

  useEffect(() => {
    load();
  }, [load]);
  useEffect(() => () => abortRef.current?.abort(), []);

  // Leaving the page stops the upload, so ask first.
  useEffect(() => {
    if (!uploading) return;
    const warn = (e) => e.preventDefault();
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [uploading]);

  const change = (key, values) => setItems((list) => list.map((i) => (i.key === key ? { ...i, ...values } : i)));
  const drop = (key) => setItems((list) => list.filter((i) => i.key !== key));

  const choose = (files) => {
    setError(null);
    setNotice(null);
    // Read now: the file input is emptied before React runs the update below.
    const chosen = toItems(files, data);
    if (chosen.length) setItems((list) => [...list, ...chosen]);
  };

  const upload = async (e) => {
    e.preventDefault();
    setError(null);
    setNotice(null);
    setUploading(true);
    abortRef.current = new AbortController();
    const { signal } = abortRef.current;
    let done = 0;

    await uploadItems(owner, items, {
      signal,
      onChange: (key, values) => {
        if (values.status === "done") {
          done += 1;
          drop(key);
          load();
        } else {
          change(key, values);
        }
      },
    });

    setUploading(false);
    if (signal.aborted) setNotice("Upload stopped. Press upload to continue from where it stopped.");
    else if (done) setNotice(`${done === 1 ? "1 file" : `${done} files`} uploaded. Students in this ${kind} can see ${done === 1 ? "it" : "them"} now.`);
  };

  const remove = async (material) => {
    if (!window.confirm(`Delete "${material.title}"? Students will no longer see it. This can't be undone.`)) return;
    setError(null);
    setNotice(null);
    try {
      await deleteMaterial(material.id);
      load();
    } catch (err) {
      setError(err.message);
    }
  };

  const ready = items.filter((i) => i.status === "waiting" || i.status === "failed").length;

  return (
    <div>
      {error && <p role="alert" className="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}
      {notice && <p role="status" className="mb-3 rounded-lg border border-teal-200 bg-teal-50 px-3 py-2 text-sm text-teal-800">{notice}</p>}

      {!data && !error && <Skeleton className="h-40 w-full rounded-xl" />}

      {data && (
        <form onSubmit={upload} className="rounded-xl border border-gray-200 bg-white p-4 sm:p-5">
          {!uploading && (
            <label
              onDragOver={(e) => { e.preventDefault(); setDragging(true); }}
              onDragLeave={() => setDragging(false)}
              onDrop={(e) => { e.preventDefault(); setDragging(false); choose(e.dataTransfer.files); }}
              className={`flex cursor-pointer flex-col items-center rounded-lg border border-dashed px-4 py-6 text-center focus-within:ring-2 focus-within:ring-teal-600 hover:border-teal-600 hover:bg-teal-50/40 ${
                dragging ? "border-teal-600 bg-teal-50" : "border-gray-300"
              }`}
            >
              <UploadCloud className="h-7 w-7 text-teal-700" />
              <span className="mt-2 font-medium text-gray-800">{items.length ? "Add more files" : "Choose videos or documents"}</span>
              <span className="mt-1 max-w-md text-sm text-gray-500">{ACCEPTED_TEXT(data)}</span>
              <input type="file" multiple accept={data.accept} className="sr-only" onChange={(e) => { choose(e.target.files); e.target.value = ""; }} />
            </label>
          )}

          {items.length > 0 && (
            <ul className={`divide-y divide-gray-200 ${uploading ? "" : "mt-4"}`}>
              {items.map((item) => (
                <UploadItem key={item.key} item={item} locked={uploading} onTitle={(title) => change(item.key, { title })} onRemove={() => drop(item.key)} />
              ))}
            </ul>
          )}

          {uploading ? (
            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
              <p className="text-sm text-gray-600">Keep this page open until it finishes.</p>
              <button type="button" onClick={() => abortRef.current.abort()} className={small}>Stop</button>
            </div>
          ) : (
            ready > 0 && (
              <button type="submit" className="mt-3 w-full rounded-lg bg-teal-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-teal-800 sm:w-auto">
                Upload {ready === 1 ? "1 file" : `${ready} files`}
              </button>
            )
          )}
        </form>
      )}

      {data?.materials.length === 0 && <p className="mt-6 text-center text-gray-500">Nothing uploaded yet. Files you add here are seen by every student in this {kind}.</p>}

      {data?.materials.length > 0 && (
        <ul className="mt-5 divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
          {data.materials.map((m) => (
            <li key={m.id} className="px-4 py-3.5 sm:px-5">
              <div className="flex flex-wrap items-center gap-3">
                <span className="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-700">
                  {m.type === "video" ? <Video className="h-5 w-5" /> : <FileText className="h-5 w-5" />}
                </span>
                <div className="min-w-0 flex-1 basis-44">
                  <p className="break-words font-medium text-gray-900">{m.title}</p>
                  <p className="text-sm text-gray-500">
                    {kindOf(m)}, {formatSize(m.file_size)}. Added {m.uploaded_at}{m.uploaded_by && ` by ${m.uploaded_by}`}
                  </p>
                </div>
                <div className="ml-[3.25rem] flex gap-2 sm:ml-0">
                  {m.type === "video" ? (
                    <button type="button" onClick={() => setPlaying(playing === m.id ? null : m.id)} className={small}>
                      {playing === m.id ? <X className="h-4 w-4" /> : <Play className="h-4 w-4" />} {playing === m.id ? "Close" : "Play"}
                    </button>
                  ) : (
                    <a href={m.url} target={m.viewable ? "_blank" : undefined} rel="noopener" className={small}>{m.viewable ? "Open" : "Download"}</a>
                  )}
                  <button type="button" onClick={() => remove(m)} aria-label={`Delete ${m.title}`} className="rounded-lg border border-gray-300 p-2 text-red-600 hover:bg-red-50">
                    <Trash2 className="h-4 w-4" />
                  </button>
                </div>
              </div>
              {playing === m.id && <video src={m.url} controls autoPlay playsInline className="mt-3 aspect-video w-full rounded-lg bg-black" />}
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

function UploadItem({ item, locked, onTitle, onRemove }) {
  const { file, status, error, progress } = item;
  const percent = progress ? Math.floor((progress.sent / progress.total) * 100) : 0;

  return (
    <li className="py-3">
      <div className="flex items-end gap-2">
        <div className="min-w-0 flex-1">
          {status === "refused" ? (
            <p className="break-words font-medium text-gray-800">{file.name}</p>
          ) : (
            <label className="block text-sm font-medium text-gray-700">
              Title students will see
              <input
                type="text"
                required
                maxLength={255}
                value={item.title}
                disabled={locked}
                onChange={(e) => onTitle(e.target.value)}
                className="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-normal text-gray-900 outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-200 disabled:border-transparent disabled:bg-transparent disabled:px-0"
              />
            </label>
          )}
        </div>
        {!locked && (
          <button type="button" onClick={onRemove} aria-label={`Remove ${file.name}`} className="rounded-lg border border-gray-300 p-2.5 text-gray-600 hover:bg-gray-50">
            <X className="h-4 w-4" />
          </button>
        )}
      </div>

      {status !== "refused" && <p className="mt-1 break-all text-xs text-gray-500">{file.name}, {formatSize(file.size)}{locked && status === "waiting" && ". Waiting"}</p>}
      {error && <p role="alert" className="mt-1 text-sm text-red-700">{error}</p>}

      {status === "uploading" && (
        <>
          <div role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} aria-label={`Uploading ${item.title}`} className="mt-2 h-2 overflow-hidden rounded-full bg-gray-200">
            <div className="h-full rounded-full bg-teal-700 transition-[width] duration-300" style={{ width: `${percent}%` }} />
          </div>
          <p className="mt-1.5 text-xs text-gray-600">
            {progress.retrying
              ? "Connection lost. Trying again..."
              : `${percent}%, ${formatSize(progress.sent)} of ${formatSize(progress.total)}. ${timeLeft(progress, progress.startedAt, progress.startedFrom)}`}
          </p>
        </>
      )}
    </li>
  );
}
