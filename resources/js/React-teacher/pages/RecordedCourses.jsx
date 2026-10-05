import React, { useEffect, useState } from "react";
import { Link } from "react-router-dom";
import { ArrowLeft, ChevronRight, Lock, Plus, PlayCircle } from "lucide-react";
import { Card, CardContent } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Skeleton } from "@/components/ui/skeleton";
import Modal from "../components/Modal";
import { apiRequest, inputClass } from "../lib/recordedCourses";

const emptyForm = { title: "", curriculum_subject_id: "", paper: "", description: "" };

export default function RecordedCourses() {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);

  const [showCreate, setShowCreate] = useState(false);
  const [form, setForm] = useState(emptyForm);
  const [thumbnail, setThumbnail] = useState(null);
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState(null);

  const load = () => {
    apiRequest("/api/teacher/recorded-courses")
      .then(setData)
      .catch((err) => setError(err.message));
  };

  useEffect(load, []);

  const openCreate = () => {
    setForm(emptyForm);
    setThumbnail(null);
    setFormError(null);
    setShowCreate(true);
  };

  const handleCreate = async (e) => {
    e.preventDefault();
    setSaving(true);
    setFormError(null);

    try {
      const body = new FormData();
      Object.entries(form).forEach(([key, value]) => body.append(key, value));
      if (thumbnail) body.append("thumbnail", thumbnail);

      await apiRequest("/api/teacher/recorded-courses", { method: "POST", body });

      setShowCreate(false);
      load();
    } catch (err) {
      setFormError(err.message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div>
      <Link to="/teacher/dashboard" className="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-teal-700 mb-4">
        <ArrowLeft className="h-4 w-4" /> Back to Dashboard
      </Link>

      <div className="flex flex-wrap items-start justify-between gap-3 mb-6">
        <div>
          <h1 className="text-2xl font-bold text-gray-800">Recorded Courses</h1>
          <p className="text-gray-500 mt-1">
            Courses assigned to you. Upload recorded lectures and add MCQs that pause the video.
          </p>
        </div>

        {data?.can_create_courses && (
          <button
            onClick={openCreate}
            className="inline-flex items-center gap-1.5 rounded-lg bg-teal-700 text-white text-sm font-medium px-3.5 py-2 hover:bg-teal-800 transition-colors"
          >
            <Plus className="h-4 w-4" /> New Course
          </button>
        )}
      </div>

      {error && (
        <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-4 py-3 mb-4">{error}</div>
      )}

      {data && !data.can_create_courses && (
        <div className="flex items-start gap-2 bg-amber-50 text-amber-800 border border-amber-200 rounded-lg px-4 py-3 mb-4 text-sm">
          <Lock className="h-4 w-4 mt-0.5 flex-shrink-0" />
          You don't have course creation rights yet. Ask the academy admin to enable them so you can create
          courses and upload lectures.
        </div>
      )}

      {!data && !error && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {[1, 2, 3].map((i) => (
            <Skeleton key={i} className="h-32 w-full rounded-xl" />
          ))}
        </div>
      )}

      {data && data.courses.length === 0 && (
        <Card>
          <CardContent className="py-10 text-center text-gray-500">
            No recorded courses yet.
            {data.can_create_courses && " Create one to start uploading lectures."}
          </CardContent>
        </Card>
      )}

      {data && data.courses.length > 0 && (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {data.courses.map((course) => (
            <Link key={course.id} to={`/teacher/recorded-courses/${course.id}`}>
              <Card className="hover:shadow-md hover:border-teal-600 transition-all cursor-pointer h-full">
                <CardContent className="p-5">
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex items-center gap-3 min-w-0">
                      <div className="h-10 w-10 rounded-lg bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0">
                        <PlayCircle className="h-5 w-5" />
                      </div>
                      <div className="min-w-0">
                        <div className="font-semibold text-gray-800 truncate">{course.title}</div>
                        <div className="text-sm text-gray-500 truncate">{course.curriculum_subject || "-"}</div>
                      </div>
                    </div>
                    <ChevronRight className="h-5 w-5 text-gray-400 flex-shrink-0" />
                  </div>

                  <div className="flex flex-wrap items-center gap-2 mt-4 text-xs text-gray-600">
                    <Badge variant={course.status === "published" ? "default" : "secondary"}>{course.status}</Badge>
                    <span>{course.board} {course.grade && `· ${course.grade}`}</span>
                    <span>{course.videos_count} lecture{course.videos_count === 1 ? "" : "s"}</span>
                    <span>Pay: <strong>{Number(course.teacher_pay_per_minute).toFixed(2)}</strong>/min</span>
                  </div>
                </CardContent>
              </Card>
            </Link>
          ))}
        </div>
      )}

      <Modal open={showCreate} title="New Recorded Course" onClose={() => setShowCreate(false)} busy={saving}>
        <form onSubmit={handleCreate} className="space-y-3">
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Title</label>
            <input
              type="text"
              required
              value={form.title}
              onChange={(e) => setForm({ ...form, title: e.target.value })}
              className={inputClass}
            />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Curriculum Subject</label>
            <select
              required
              value={form.curriculum_subject_id}
              onChange={(e) => setForm({ ...form, curriculum_subject_id: e.target.value })}
              className={inputClass}
            >
              <option value="" disabled>Select a subject</option>
              {data?.subjects.map((s) => (
                <option key={s.id} value={s.id}>
                  {s.board} {s.grade} - {s.name}
                </option>
              ))}
            </select>
            {data?.subjects.length === 0 && (
              <p className="text-xs text-amber-700 mt-1">No subjects are assigned to you yet - ask the admin to assign classes.</p>
            )}
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Paper <span className="text-gray-400">(optional)</span></label>
            <input
              type="text"
              value={form.paper}
              onChange={(e) => setForm({ ...form, paper: e.target.value })}
              placeholder="e.g. Paper 1"
              className={inputClass}
            />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Description</label>
            <textarea
              rows={3}
              value={form.description}
              onChange={(e) => setForm({ ...form, description: e.target.value })}
              className={inputClass}
            />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Thumbnail <span className="text-gray-400">(optional)</span></label>
            <input type="file" accept="image/*" onChange={(e) => setThumbnail(e.target.files[0] || null)} className="text-sm" />
          </div>

          <p className="text-xs text-gray-500">
            New courses are saved as drafts. The admin sets your pay-per-minute rate and publishes the course.
          </p>

          {formError && (
            <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-3 py-2 text-sm">{formError}</div>
          )}

          <div className="flex justify-end gap-2 pt-2">
            <button
              type="button"
              onClick={() => setShowCreate(false)}
              disabled={saving}
              className="rounded-lg border border-gray-200 px-3.5 py-2 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50"
            >
              Cancel
            </button>
            <button
              type="submit"
              disabled={saving}
              className="rounded-lg bg-teal-700 text-white text-sm font-medium px-3.5 py-2 hover:bg-teal-800 disabled:opacity-50"
            >
              {saving ? "Creating..." : "Create Course"}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}
