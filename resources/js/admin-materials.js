import { ACCEPTED_TEXT, deleteMaterial, formatSize, kindOf, loadMaterials, timeLeft, toItems, uploadItems } from "./shared/batchMaterials";

const $ = (id) => document.getElementById(id);
const { owner, kind } = $("materials").dataset; // e.g. "batches/4" and "batch"
const show = (element, visible) => element.classList.toggle("d-none", !visible);

let data;
let items = []; // files chosen for upload, each with its own `row`
let stop = null; // set while uploading

function make(tag, className = "", text = "") {
  const element = document.createElement(tag);
  element.className = className;
  if (text) element.textContent = text;
  return element;
}

function message(text, type = "danger") {
  $("matMessage").textContent = text || "";
  $("matMessage").className = `alert alert-${type}`;
  show($("matMessage"), Boolean(text));
}

// ---- What is already uploaded

function materialRow(material) {
  const row = make("li", "list-group-item");
  const line = make("div", "d-flex flex-wrap align-items-center gap-2");
  const about = make("div", "me-auto text-break");
  about.append(
    make("div", "fw-semibold", material.title),
    make("div", "small text-muted", `${kindOf(material)}, ${formatSize(material.file_size)}. Added ${material.uploaded_at}${material.uploaded_by ? ` by ${material.uploaded_by}` : ""}`),
  );

  let view;
  if (material.type === "video") {
    view = make("button", "btn btn-sm btn-secondary", "Play");
    view.type = "button";
    view.addEventListener("click", () => {
      const open = row.querySelector("video");
      view.textContent = open ? "Play" : "Close";
      if (open) return open.remove();
      const video = make("video", "w-100 rounded mt-3 bg-black");
      Object.assign(video, { src: material.url, controls: true, autoplay: true, playsInline: true });
      video.style.aspectRatio = "16 / 9";
      row.append(video);
    });
  } else {
    view = make("a", "btn btn-sm btn-secondary", material.viewable ? "Open" : "Download");
    view.href = material.url;
    if (material.viewable) Object.assign(view, { target: "_blank", rel: "noopener" });
  }

  const remove = make("button", "btn btn-sm btn-outline-danger", "Delete");
  remove.type = "button";
  remove.addEventListener("click", async () => {
    if (!confirm(`Delete "${material.title}"? Students will no longer see it. This can't be undone.`)) return;
    message("");
    try {
      await deleteMaterial(material.id);
      refresh();
    } catch (error) {
      message(error.message);
    }
  });

  line.append(about, view, remove);
  row.append(line);
  return row;
}

async function refresh() {
  try {
    data = await loadMaterials(owner);
  } catch (error) {
    $("matNote").textContent = "";
    return message(error.message);
  }
  $("matList").replaceChildren(...data.materials.map(materialRow));
  show($("matList"), data.materials.length > 0);
  $("matNote").textContent = `Nothing uploaded yet. Files you add here are seen by every student in this ${kind}.`;
  show($("matNote"), data.materials.length === 0);
  $("matFiles").accept = data.accept;
  $("matHint").textContent = ACCEPTED_TEXT(data);
  show($("matForm"), true);
}

// ---- Files chosen for upload

function itemRow(item) {
  const row = make("li", "list-group-item");
  const line = make("div", "d-flex align-items-end gap-2");
  const main = make("div", "flex-grow-1");

  if (item.status === "refused") {
    main.append(make("div", "fw-semibold text-break", item.file.name));
  } else {
    const label = make("label", "form-label", "Title students will see");
    const input = make("input", "form-control");
    Object.assign(input, { value: item.title, maxLength: 255, required: true, id: `matTitle${item.key}` });
    label.htmlFor = input.id;
    input.addEventListener("input", () => (item.title = input.value));
    main.append(label, input);
  }

  const remove = make("button", "btn btn-secondary", "Remove");
  remove.type = "button";
  remove.setAttribute("aria-label", `Remove ${item.file.name}`);
  remove.addEventListener("click", () => {
    items = items.filter((i) => i !== item);
    drawForm();
  });

  const bar = make("div", "progress mt-2 d-none");
  bar.append(make("div", "progress-bar"));
  line.append(main, remove);
  row.append(line, bar, make("div", "small text-muted text-break mt-1 info"), make("div", "small text-danger why"));
  return row;
}

function drawItem(item) {
  const { row, file, progress } = item;
  const active = item.status === "uploading";
  const percent = progress ? Math.floor((progress.sent / progress.total) * 100) : 0;

  row.querySelectorAll("input, button").forEach((control) => (control.disabled = Boolean(stop)));
  show(row.querySelector(".progress"), active);
  row.querySelector(".progress-bar").style.width = `${percent}%`;
  row.querySelector(".why").textContent = item.error || "";

  let info = item.status === "refused" ? "" : `${file.name}, ${formatSize(file.size)}`;
  if (stop && item.status === "waiting") info += ". Waiting";
  if (active) {
    info = progress.retrying
      ? "Connection lost. Trying again..."
      : `${percent}%, ${formatSize(progress.sent)} of ${formatSize(progress.total)}. ${timeLeft(progress, progress.startedAt, progress.startedFrom)}`;
  }
  row.querySelector(".info").textContent = info;
}

function drawForm() {
  const ready = items.filter((i) => i.status === "waiting" || i.status === "failed").length;
  items.forEach((item) => (item.row ??= itemRow(item)));
  $("matQueue").replaceChildren(...items.map((i) => i.row));
  items.forEach(drawItem);

  show($("matQueue"), items.length > 0);
  show($("matPick"), !stop);
  show($("matStop"), Boolean(stop));
  show($("matWait"), Boolean(stop));
  show($("matUpload"), !stop && ready > 0);
  // The admin pages lock submit buttons once pressed; this form can be used again.
  Object.assign($("matUpload"), { disabled: false, textContent: `Upload ${ready === 1 ? "1 file" : `${ready} files`}` });
}

$("matFiles").addEventListener("change", (e) => {
  message("");
  items.push(...toItems(e.target.files, data));
  e.target.value = "";
  drawForm();
});

$("matStop").addEventListener("click", () => stop.abort());

const warnBeforeLeaving = (e) => e.preventDefault();

$("matForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  message("");
  stop = new AbortController();
  const { signal } = stop;
  let done = 0;
  drawForm();
  window.addEventListener("beforeunload", warnBeforeLeaving);

  await uploadItems(owner, items, {
    signal,
    onChange(key, values) {
      const item = Object.assign(items.find((i) => i.key === key), values);
      if (item.status !== "done") return drawItem(item);
      done += 1;
      items = items.filter((i) => i !== item);
      drawForm();
      refresh();
    },
  });

  window.removeEventListener("beforeunload", warnBeforeLeaving);
  stop = null;
  drawForm();
  if (signal.aborted) message("Upload stopped. Press upload to continue from where it stopped.", "secondary");
  else if (done) message(`${done === 1 ? "1 file" : `${done} files`} uploaded. Students in this ${kind} can see ${done === 1 ? "it" : "them"} now.`, "success");
});

refresh();
