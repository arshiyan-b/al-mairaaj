import React, { useEffect, useState } from "react";
import { withCsrfHeaders } from "@/lib/csrf";
import Modal from "./Modal";
import { Field, Problem, button, input, quietButton } from "./ui";

const EMPTY = {
  title: "", description: "", meeting_provider: "jitsi", meeting_link: "", meeting_id: "", meeting_password: "",
  class_date: "", start_time: "", end_time: "", duration: "", status: "scheduled",
};

const minutes = (time) => time.split(":").reduce((h, m) => Number(h) * 60 + Number(m));

/** Adds a live class to `batch`, or edits `liveClass`. */
export default function ClassFormModal({ open, onClose, onSaved, batch, liveClass }) {
  const [form, setForm] = useState(EMPTY);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);

  useEffect(() => {
    if (!open) return;
    setError(null);
    setForm(
      liveClass
        ? {
            title: liveClass.title || "",
            description: liveClass.description || "",
            class_date: liveClass.class_date || "",
            start_time: (liveClass.start_time || "").slice(0, 5),
            end_time: (liveClass.end_time || "").slice(0, 5),
            duration: liveClass.duration || "",
            status: liveClass.status || "scheduled",
          }
        : EMPTY,
    );
    // Only when it opens, so a reload behind it doesn't undo what was typed.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [open]);

  const set = (key) => (e) => {
    const next = { ...form, [key]: e.target.value };
    if (next.start_time && next.end_time) {
      const length = minutes(next.end_time) - minutes(next.start_time);
      if (length > 0) next.duration = length;
    }
    setForm(next);
  };

  const save = async (e) => {
    e.preventDefault();
    setSaving(true);
    setError(null);
    try {
      const res = await fetch(liveClass ? `/api/teacher/live-class-update/${liveClass.id}` : "/api/teacher/live-class-store", {
        method: liveClass ? "PUT" : "POST",
        headers: withCsrfHeaders(),
        credentials: "same-origin",
        body: JSON.stringify(liveClass ? form : { ...form, batch_id: batch.id }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok) throw new Error(Object.values(data.errors ?? {})[0]?.[0] || data.message || "The class couldn't be saved. Please try again.");
      onSaved();
      onClose();
    } catch (err) {
      setError(err.message);
    } finally {
      setSaving(false);
    }
  };

  const text = (key, props = {}) => <input type="text" value={form[key] ?? ""} onChange={set(key)} className={input} {...props} />;

  return (
    <Modal open={open} title={liveClass ? "Edit class" : "Add a live class"} onClose={onClose} busy={saving}>
      <form onSubmit={save} className="space-y-4">
        <Field label="Title">{text("title", { required: true, maxLength: 255 })}</Field>
        <div className="grid gap-4 sm:grid-cols-3">
          <Field label="Date">{text("class_date", { type: "date", required: true })}</Field>
          <Field label="Starts">{text("start_time", { type: "time", required: true })}</Field>
          <Field label="Ends">{text("end_time", { type: "time", required: true })}</Field>
        </div>
        <Field label="What it covers (optional)">
          <textarea rows={2} value={form.description} onChange={set("description")} className={input} />
        </Field>
        {!liveClass && (
          <Field label="Where it is held">
            <select value={form.meeting_provider} onChange={set("meeting_provider")} className={input}>
              <option value="jitsi">Al Mairaaj meeting room</option>
              <option value="zoom">Zoom</option>
            </select>
          </Field>
        )}
        {!liveClass && form.meeting_provider === "zoom" && (
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Zoom link" className="sm:col-span-2">{text("meeting_link", { type: "url", required: true, placeholder: "https://zoom.us/j/..." })}</Field>
            <Field label="Meeting ID (optional)">{text("meeting_id")}</Field>
            <Field label="Password (optional)">{text("meeting_password")}</Field>
          </div>
        )}
        {liveClass && (
          <Field label="Status">
            <select value={form.status} onChange={set("status")} className={input}>
              <option value="scheduled">Scheduled</option>
              <option value="completed">Completed</option>
              <option value="canceled">Canceled</option>
            </select>
          </Field>
        )}
        <Problem>{error}</Problem>
        <div className="flex justify-end gap-2">
          <button type="button" onClick={onClose} disabled={saving} className={quietButton}>Cancel</button>
          <button type="submit" disabled={saving} className={button}>{saving ? "Saving..." : liveClass ? "Save changes" : "Add class"}</button>
        </div>
      </form>
    </Modal>
  );
}
