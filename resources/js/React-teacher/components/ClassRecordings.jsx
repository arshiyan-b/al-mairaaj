import React, { useCallback, useEffect, useRef, useState } from "react";
import { Play, Trash2, UploadCloud, Video, X } from "lucide-react";
import { Card, CardContent } from "@/components/ui/card";
import { deleteRecording, formatSize, loadRecordings, timeLeft, uploadRecording } from "../../shared/classRecordings";

// Upload and manage the recordings of one live class.
export default function ClassRecordings({ classId, classTitle, classStatus }) {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [notice, setNotice] = useState(null);
  const [file, setFile] = useState(null);
  const [title, setTitle] = useState("");
  const [progress, setProgress] = useState(null);
  const [playing, setPlaying] = useState(null);
  const inputRef = useRef(null);
  const abortRef = useRef(null);
  const startRef = useRef({});

  const load = useCallback(
    () => loadRecordings(classId).then(setData).catch((err) => setError(err.message)),
    [classId],
  );

  // Reload when the class is edited too: marking it completed opens uploads.
  useEffect(() => {
    load();
  }, [load, classStatus]);

  useEffect(() => () => abortRef.current?.abort(), []);

  // Leaving the page stops the upload, so ask first.
  const uploading = progress !== null;
  useEffect(() => {
    if (!uploading) return;
    const warn = (e) => e.preventDefault();
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [uploading]);

  const clearFile = () => {
    setFile(null);
    if (inputRef.current) inputRef.current.value = "";
  };

  const choose = (chosen) => {
    setError(null);
    setNotice(null);
    if (!chosen) return clearFile();
    if (chosen.size > data.max_bytes) {
      clearFile();
      return setError(`This video is ${formatSize(chosen.size)}. The limit is ${formatSize(data.max_bytes)}.`);
    }
    setFile(chosen);
    setTitle(data.recordings.length ? `${classTitle} (part ${data.recordings.length + 1})` : classTitle);
  };

  const upload = async (e) => {
    e.preventDefault();
    setError(null);
    abortRef.current = new AbortController();
    startRef.current = {};
    setProgress({ sent: 0, total: file.size });

    try {
      await uploadRecording(classId, file, title, {
        signal: abortRef.current.signal,
        onProgress: (p) => {
          startRef.current.at ??= Date.now();
          startRef.current.from ??= p.sent;
          setProgress(p);
        },
      });
      clearFile();
      setNotice("Recording uploaded. Students enrolled in this class can watch it now.");
      load();
    } catch (err) {
      if (abortRef.current.signal.aborted) setNotice("Upload stopped. Choose the same file again to continue from where it stopped.");
      else setError(err.message);
      clearFile();
    } finally {
      setProgress(null);
    }
  };

  const remove = async (recording) => {
    if (!window.confirm(`Delete "${recording.title}"? Students will no longer be able to watch it. This can't be undone.`)) return;
    setError(null);
    setNotice(null);
    try {
      await deleteRecording(recording.id);
      if (playing === recording.id) setPlaying(null);
      load();
    } catch (err) {
      setError(err.message);
    }
  };

  const percent = progress ? Math.floor((progress.sent / progress.total) * 100) : 0;

  return (
    <Card className="mt-4">
      <CardContent className="p-5">
        <h2 className="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-3">Class Recording</h2>

        {error && <p role="alert" className="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700">{error}</p>}
        {notice && <p role="status" className="mb-3 rounded-lg border border-teal-200 bg-teal-50 px-3 py-2 text-sm text-teal-800">{notice}</p>}

        {data?.recordings.length > 0 && (
          <ul className="mb-4 divide-y divide-gray-100 rounded-lg border border-gray-200">
            {data.recordings.map((r) => (
              <li key={r.id} className="p-3">
                <div className="flex flex-wrap items-center gap-3">
                  <Video className="h-5 w-5 flex-shrink-0 text-teal-700" />
                  <div className="min-w-0 flex-1 basis-40">
                    <div className="break-words text-sm font-medium text-gray-800">{r.title}</div>
                    <div className="text-xs text-gray-500">
                      {formatSize(r.file_size)}, uploaded {r.uploaded_at}
                      {r.uploaded_by && ` by ${r.uploaded_by}`}
                    </div>
                  </div>
                  <div className="flex gap-2">
                    <button
                      type="button"
                      onClick={() => setPlaying(playing === r.id ? null : r.id)}
                      className="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50"
                    >
                      {playing === r.id ? <X className="h-4 w-4" /> : <Play className="h-4 w-4" />}
                      {playing === r.id ? "Close" : "Play"}
                    </button>
                    <button
                      type="button"
                      onClick={() => remove(r)}
                      aria-label={`Delete ${r.title}`}
                      className="rounded-lg border border-gray-200 p-2 text-red-600 hover:bg-red-50"
                    >
                      <Trash2 className="h-4 w-4" />
                    </button>
                  </div>
                </div>
                {playing === r.id && <video src={r.stream_url} controls autoPlay playsInline className="mt-3 aspect-video w-full rounded-lg bg-black" />}
              </li>
            ))}
          </ul>
        )}

        {data && !data.can_upload && (
          <p className="text-sm text-gray-500">
            {data.canceled
              ? "This class was canceled, so it has no recording."
              : "You can upload the recording here once the class has ended. If it finished early, set its status to Completed."}
          </p>
        )}

        {data?.can_upload && !progress && (
          <form onSubmit={upload}>
            <label className="flex cursor-pointer flex-col items-center rounded-lg border border-dashed border-gray-300 px-4 py-6 text-center transition-colors focus-within:ring-2 focus-within:ring-teal-600 hover:border-teal-600 hover:bg-teal-50/40">
              <UploadCloud className="h-7 w-7 text-teal-700" />
              <span className="mt-2 max-w-full break-words text-sm font-medium text-gray-800">
                {file ? file.name : data.recordings.length ? "Add another part" : "Choose the class recording"}
              </span>
              <span className="mt-0.5 text-xs text-gray-500">
                {file ? `${formatSize(file.size)}. Click to choose a different file` : `MP4, MOV or WebM, up to ${formatSize(data.max_bytes)}`}
              </span>
              <input
                ref={inputRef}
                type="file"
                accept="video/mp4,video/quicktime,video/webm,.mp4,.mov,.m4v,.webm"
                onChange={(e) => choose(e.target.files[0])}
                className="sr-only"
              />
            </label>

            {file && (
              <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                <label className="flex-1 text-sm font-medium text-gray-700">
                  Title students will see
                  <input
                    type="text"
                    required
                    maxLength={255}
                    value={title}
                    onChange={(e) => setTitle(e.target.value)}
                    className="mt-1 w-full rounded-lg border border-gray-200 px-3 py-2 text-sm font-normal focus:outline-none focus:ring-2 focus:ring-teal-600"
                  />
                </label>
                <button type="submit" className="rounded-lg bg-teal-700 px-5 py-2 text-sm font-semibold text-white transition-colors hover:bg-teal-800">
                  Upload recording
                </button>
              </div>
            )}
          </form>
        )}

        {progress && (
          <div className="rounded-lg border border-gray-200 p-4">
            <div className="flex items-center justify-between gap-3">
              <span className="min-w-0 break-words text-sm font-medium text-gray-800">Uploading {file?.name}</span>
              <button type="button" onClick={() => abortRef.current.abort()} className="flex-shrink-0 text-sm font-medium text-gray-500 hover:text-red-600">
                Stop
              </button>
            </div>
            <div role="progressbar" aria-valuenow={percent} aria-valuemin={0} aria-valuemax={100} aria-label="Upload progress" className="mt-3 h-2 overflow-hidden rounded-full bg-gray-100">
              <div className="h-full rounded-full bg-teal-700 transition-[width] duration-300" style={{ width: `${percent}%` }} />
            </div>
            <p className="mt-2 text-xs text-gray-500">
              {progress.retrying
                ? "Connection lost. Trying again..."
                : `${percent}%, ${formatSize(progress.sent)} of ${formatSize(progress.total)}. ${timeLeft(progress, startRef.current.at, startRef.current.from)}`}
            </p>
            <p className="mt-1 text-xs text-gray-500">Keep this page open until it finishes.</p>
          </div>
        )}
      </CardContent>
    </Card>
  );
}
