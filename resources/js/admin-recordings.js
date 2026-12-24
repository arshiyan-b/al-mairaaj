import { deleteRecording, formatSize, loadRecordings, timeLeft, uploadRecording } from "./shared/classRecordings";

const $ = (id) => document.getElementById(id);
const card = $("recordings");
const { classId, classTitle } = card.dataset;
const show = (element, visible) => element.classList.toggle("d-none", !visible);

let data;
let stop;

function message(text, type = "danger") {
  $("recMessage").textContent = text || "";
  $("recMessage").className = `alert alert-${type}`;
  show($("recMessage"), Boolean(text));
}

function make(tag, className, text) {
  const element = document.createElement(tag);
  element.className = className;
  if (text) element.textContent = text;
  return element;
}

function row(recording) {
  const item = make("li", "list-group-item");
  const line = make("div", "d-flex flex-wrap align-items-center gap-2");
  const about = make("div", "me-auto text-break");
  about.append(
    make("div", "fw-semibold", recording.title),
    make("div", "small text-muted", `${formatSize(recording.file_size)}, uploaded ${recording.uploaded_at}${recording.uploaded_by ? ` by ${recording.uploaded_by}` : ""}`),
  );

  const play = make("button", "btn btn-sm btn-secondary", "Play");
  const remove = make("button", "btn btn-sm btn-outline-danger", "Delete");
  play.type = remove.type = "button";

  play.addEventListener("click", () => {
    const open = item.querySelector("video");
    play.textContent = open ? "Play" : "Close";
    if (open) return open.remove();
    const video = make("video", "w-100 rounded mt-3 bg-black");
    Object.assign(video, { src: recording.stream_url, controls: true, autoplay: true, playsInline: true });
    video.style.aspectRatio = "16 / 9";
    item.append(video);
  });

  remove.addEventListener("click", async () => {
    if (!confirm(`Delete "${recording.title}"? Students will no longer be able to watch it. This can't be undone.`)) return;
    message("");
    try {
      await deleteRecording(recording.id);
      refresh();
    } catch (error) {
      message(error.message);
    }
  });

  line.append(about, play, remove);
  item.append(line);
  return item;
}

async function refresh() {
  try {
    data = await loadRecordings(classId);
  } catch (error) {
    $("recNote").textContent = "";
    return message(error.message);
  }

  $("recList").replaceChildren(...data.recordings.map(row));
  show($("recList"), data.recordings.length > 0);

  const canceled = data.canceled ? "This class was canceled, so it has no recording." : "";
  $("recNote").textContent = canceled || "The recording can be uploaded once the class has ended. If it finished early, set its status to Completed.";
  show($("recNote"), !data.can_upload);
  show($("recForm"), data.can_upload);
  $("recHint").textContent = `MP4, MOV or WebM, up to ${formatSize(data.max_bytes)}. Students enrolled in this class can watch it as soon as it's uploaded.`;
}

$("recFile").addEventListener("change", (e) => {
  message("");
  const file = e.target.files[0];
  if (file && file.size > data.max_bytes) {
    message(`This video is ${formatSize(file.size)}. The limit is ${formatSize(data.max_bytes)}.`);
    e.target.value = "";
  } else if (file) {
    $("recTitle").value = data.recordings.length ? `${classTitle} (part ${data.recordings.length + 1})` : classTitle;
  }
});

$("recStop").addEventListener("click", () => stop.abort());

const warnBeforeLeaving = (e) => e.preventDefault();

$("recForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const file = $("recFile").files[0];
  const bar = $("recProgress").querySelector(".progress-bar");
  let startedAt, startedFrom;

  stop = new AbortController();
  message("");
  show($("recForm"), false);
  show($("recProgress"), true);
  $("recName").textContent = `Uploading ${file.name}`;
  $("recStatus").textContent = "Starting...";
  bar.style.width = "0%";
  window.addEventListener("beforeunload", warnBeforeLeaving);

  try {
    await uploadRecording(classId, file, $("recTitle").value, {
      signal: stop.signal,
      onProgress(progress) {
        startedAt ??= Date.now();
        startedFrom ??= progress.sent;
        const percent = Math.floor((progress.sent / progress.total) * 100);
        bar.style.width = `${percent}%`;
        bar.parentElement.setAttribute("aria-valuenow", percent);
        $("recStatus").textContent = progress.retrying
          ? "Connection lost. Trying again..."
          : `${percent}%, ${formatSize(progress.sent)} of ${formatSize(progress.total)}. ${timeLeft(progress, startedAt, startedFrom)} Keep this page open.`;
      },
    });
    message("Recording uploaded. Students enrolled in this class can watch it now.", "success");
  } catch (error) {
    if (stop.signal.aborted) message("Upload stopped. Choose the same file again to continue from where it stopped.", "secondary");
    else message(error.message);
  } finally {
    window.removeEventListener("beforeunload", warnBeforeLeaving);
    $("recForm").reset();
    // The admin pages lock submit buttons once pressed; this form can be used again.
    Object.assign($("recForm").querySelector("button"), { disabled: false, textContent: "Upload" });
    show($("recProgress"), false);
    refresh();
  }
});

refresh();
