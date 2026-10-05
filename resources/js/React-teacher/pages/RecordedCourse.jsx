import React, { useEffect, useRef, useState } from "react";
import { Link, useParams } from "react-router-dom";
import { ArrowLeft, ChevronDown, ChevronUp, HardDrive, ListChecks, Lock, Plus, Trash2, Upload, Video } from "lucide-react";
import { Card, CardContent } from "@/components/ui/card";
import { Badge } from "@/components/ui/badge";
import { Skeleton } from "@/components/ui/skeleton";
import Modal from "../components/Modal";
import {
  apiRequest,
  formatBytes,
  formatDuration,
  inputClass,
  parseTimestamp,
  uploadWithProgress,
} from "../lib/recordedCourses";

const emptyVideoForm = {
  title: "",
  description: "",
  video_provider: "local",
  video_id: "",
  duration_seconds: "",
  sort_order: "",
  status: "published",
};

const emptyQuestionForm = {
  trigger_at: "00:00",
  question_type: "mcq",
  question_text: "",
  option_a: "",
  option_b: "",
  option_c: "",
  option_d: "",
  correct_option: "a",
  explanation: "",
};

const primaryBtn =
  "inline-flex items-center gap-1.5 rounded-lg bg-teal-700 text-white text-sm font-medium px-3.5 py-2 hover:bg-teal-800 transition-colors disabled:opacity-50";
const secondaryBtn =
  "rounded-lg border border-gray-200 px-3.5 py-2 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50";

export default function RecordedCourse() {
  const { id } = useParams();

  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [expanded, setExpanded] = useState(null);
  const [playerTimes, setPlayerTimes] = useState({});

  // upload
  const [showUpload, setShowUpload] = useState(false);
  const [videoForm, setVideoForm] = useState(emptyVideoForm);
  const [videoFile, setVideoFile] = useState(null);
  const [uploading, setUploading] = useState(false);
  const [progress, setProgress] = useState(0);
  const [uploadError, setUploadError] = useState(null);
  const fileInputRef = useRef(null);

  // questions
  const [questionVideo, setQuestionVideo] = useState(null);
  const [questionForm, setQuestionForm] = useState(emptyQuestionForm);
  const [savingQuestion, setSavingQuestion] = useState(false);
  const [questionError, setQuestionError] = useState(null);

  const load = () => {
    apiRequest(`/api/teacher/recorded-courses/${id}`)
      .then(setData)
      .catch((err) => setError(err.message));
  };

  useEffect(load, [id]);

  const course = data?.course;
  const canManage = data?.can_manage;

  // ---- upload ----

  const openUpload = () => {
    setVideoForm({ ...emptyVideoForm, sort_order: String(course?.videos.length ?? 0) });
    setVideoFile(null);
    setProgress(0);
    setUploadError(null);
    setShowUpload(true);
  };

  const pickFile = (file) => {
    setVideoFile(file);
    if (!file) return;

    if (!videoForm.title) {
      setVideoForm((f) => ({ ...f, title: file.name.replace(/\.[^.]+$/, "") }));
    }

    // Read the real length from the file so per-minute pay is accurate.
    const probe = document.createElement("video");
    probe.preload = "metadata";
    probe.onloadedmetadata = () => {
      URL.revokeObjectURL(probe.src);
      if (isFinite(probe.duration)) {
        setVideoForm((f) => ({ ...f, duration_seconds: String(Math.round(probe.duration)) }));
      }
    };
    probe.src = URL.createObjectURL(file);
  };

  const handleUpload = async (e) => {
    e.preventDefault();
    setUploadError(null);

    const isLocal = videoForm.video_provider === "local";
    if (isLocal && !videoFile) {
      setUploadError("Choose a lecture file to upload.");
      return;
    }
    if (isLocal && data.max_upload_mb && videoFile.size > data.max_upload_mb * 1048576) {
      setUploadError(`The file is larger than ${data.max_upload_mb / 1024} GB.`);
      return;
    }

    const body = new FormData();
    Object.entries(videoForm).forEach(([key, value]) => {
      if (key === "video_id" && isLocal) return;
      if (value !== "") body.append(key, value);
    });
    if (isLocal) body.append("video_file", videoFile);

    setUploading(true);
    setProgress(0);

    try {
      await uploadWithProgress(`/api/teacher/recorded-courses/${id}/videos`, body, setProgress);
      setShowUpload(false);
      load();
    } catch (err) {
      setUploadError(err.message);
    } finally {
      setUploading(false);
    }
  };

  const deleteVideo = async (video) => {
    if (!window.confirm(`Delete "${video.title}" and all of its questions? This cannot be undone.`)) return;

    try {
      await apiRequest(`/api/teacher/recorded-courses/videos/${video.id}`, { method: "DELETE" });
      load();
    } catch (err) {
      window.alert(err.message);
    }
  };

  // ---- questions ----

  const openQuestion = (video) => {
    const at = playerTimes[video.id];
    setQuestionForm({ ...emptyQuestionForm, trigger_at: formatDuration(at ?? 0) });
    setQuestionError(null);
    setQuestionVideo(video);
  };

  const updateQuestion = (key, value) => setQuestionForm((f) => ({ ...f, [key]: value }));

  const handleQuestion = async (e) => {
    e.preventDefault();
    setSavingQuestion(true);
    setQuestionError(null);

    const isTrueFalse = questionForm.question_type === "true_false";
    const { trigger_at, ...rest } = questionForm;
    const payload = {
      ...rest,
      trigger_at_seconds: parseTimestamp(trigger_at),
      option_a: isTrueFalse ? "True" : rest.option_a,
      option_b: isTrueFalse ? "False" : rest.option_b,
      option_c: isTrueFalse ? null : rest.option_c || null,
      option_d: isTrueFalse ? null : rest.option_d || null,
    };

    try {
      await apiRequest(`/api/teacher/recorded-courses/videos/${questionVideo.id}/questions`, {
        method: "POST",
        body: payload,
      });
      setQuestionVideo(null);
      load();
    } catch (err) {
      setQuestionError(err.message);
    } finally {
      setSavingQuestion(false);
    }
  };

  const deleteQuestion = async (question) => {
    if (!window.confirm("Delete this question?")) return;

    try {
      await apiRequest(`/api/teacher/recorded-courses/questions/${question.id}`, { method: "DELETE" });
      load();
    } catch (err) {
      window.alert(err.message);
    }
  };

  return (
    <div>
      <Link to="/teacher/recorded-courses" className="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-teal-700 mb-4">
        <ArrowLeft className="h-4 w-4" /> Back to Recorded Courses
      </Link>

      {error && (
        <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-4 py-3 mb-4">{error}</div>
      )}

      {!data && !error && (
        <div className="space-y-4">
          <Skeleton className="h-28 w-full rounded-xl" />
          <Skeleton className="h-20 w-full rounded-xl" />
          <Skeleton className="h-20 w-full rounded-xl" />
        </div>
      )}

      {course && (
        <>
          <Card className="mb-6">
            <CardContent className="p-5">
              <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                  <h1 className="text-xl font-bold text-gray-800">{course.title}</h1>
                  <p className="text-gray-500 text-sm mt-1">
                    {course.curriculum_subject} {course.paper && `· ${course.paper}`}
                  </p>
                  {course.description && <p className="text-gray-500 mt-2 text-sm">{course.description}</p>}
                </div>
                <Badge variant={course.status === "published" ? "default" : "secondary"}>{course.status}</Badge>
              </div>

              <div className="flex flex-wrap gap-x-6 gap-y-2 mt-4 text-sm text-gray-600">
                <span>{course.board} {course.grade && `· ${course.grade}`}</span>
                <span>
                  Your pay: <strong>{Number(course.teacher_pay_per_minute).toFixed(2)}</strong> per minute watched
                </span>
              </div>
            </CardContent>
          </Card>

          <div className="flex items-center justify-between mb-3">
            <h2 className="text-lg font-semibold text-gray-800">Lectures</h2>
            {canManage && (
              <button onClick={openUpload} className={primaryBtn}>
                <Upload className="h-4 w-4" /> Upload Lecture
              </button>
            )}
          </div>

          {!canManage && (
            <div className="flex items-start gap-2 bg-amber-50 text-amber-800 border border-amber-200 rounded-lg px-4 py-3 mb-4 text-sm">
              <Lock className="h-4 w-4 mt-0.5 flex-shrink-0" />
              You can view this course, but uploading lectures and questions needs course rights from the admin.
            </div>
          )}

          {course.videos.length === 0 && (
            <Card>
              <CardContent className="py-10 text-center text-gray-500">No lectures have been uploaded yet.</CardContent>
            </Card>
          )}

          <div className="space-y-3">
            {course.videos.map((video) => {
              const isOpen = expanded === video.id;

              return (
                <Card key={video.id}>
                  <CardContent className="p-4">
                    <div className="flex items-center justify-between gap-4">
                      <button
                        className="flex items-center gap-3 min-w-0 text-left flex-1"
                        onClick={() => setExpanded(isOpen ? null : video.id)}
                      >
                        <div className="h-10 w-10 rounded-lg bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0">
                          {video.video_provider === "local" ? <HardDrive className="h-5 w-5" /> : <Video className="h-5 w-5" />}
                        </div>
                        <div className="min-w-0">
                          <div className="font-semibold text-gray-800 truncate">{video.title}</div>
                          <div className="text-sm text-gray-500 truncate">
                            {video.provider_label} &middot; {formatDuration(video.duration_seconds)}
                            {video.file_size ? ` · ${formatBytes(video.file_size)}` : ""}
                            {` · ${video.questions.length} question${video.questions.length === 1 ? "" : "s"}`}
                          </div>
                        </div>
                      </button>

                      <div className="flex items-center gap-2 flex-shrink-0">
                        <Badge variant={video.status === "published" ? "default" : "secondary"}>{video.status}</Badge>
                        {canManage && (
                          <button onClick={() => deleteVideo(video)} className="p-1.5 text-gray-400 hover:text-red-600" title="Delete lecture">
                            <Trash2 className="h-4 w-4" />
                          </button>
                        )}
                        <button onClick={() => setExpanded(isOpen ? null : video.id)} className="p-1.5 text-gray-400 hover:text-gray-600">
                          {isOpen ? <ChevronUp className="h-5 w-5" /> : <ChevronDown className="h-5 w-5" />}
                        </button>
                      </div>
                    </div>

                    {isOpen && (
                      <div className="mt-4 border-t pt-4 space-y-4">
                        <LecturePreview
                          video={video}
                          onTime={(t) => setPlayerTimes((prev) => ({ ...prev, [video.id]: t }))}
                        />

                        <div className="flex items-center justify-between">
                          <h3 className="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                            <ListChecks className="h-4 w-4" /> Pause Questions
                          </h3>
                          {canManage && (
                            <button onClick={() => openQuestion(video)} className="inline-flex items-center gap-1 text-sm font-medium text-teal-700 hover:text-teal-800">
                              <Plus className="h-4 w-4" /> Add MCQ
                              {playerTimes[video.id] != null && ` at ${formatDuration(playerTimes[video.id])}`}
                            </button>
                          )}
                        </div>

                        {video.questions.length === 0 && (
                          <p className="text-sm text-gray-500">
                            No questions yet. The video pauses at each question's time and the student must answer to continue.
                          </p>
                        )}

                        {video.questions.map((q) => (
                          <div key={q.id} className="rounded-lg border border-gray-100 bg-gray-50 p-3 text-sm">
                            <div className="flex items-start justify-between gap-3">
                              <div>
                                <span className="font-mono text-xs bg-white border rounded px-1.5 py-0.5 mr-2">
                                  {formatDuration(q.trigger_at_seconds)}
                                </span>
                                <span className="text-gray-800">{q.question_text}</span>
                              </div>
                              {canManage && (
                                <button onClick={() => deleteQuestion(q)} className="text-gray-400 hover:text-red-600" title="Delete question">
                                  <Trash2 className="h-4 w-4" />
                                </button>
                              )}
                            </div>
                            <ul className="mt-2 grid grid-cols-1 sm:grid-cols-2 gap-1">
                              {["a", "b", "c", "d"]
                                .filter((k) => q[`option_${k}`])
                                .map((k) => (
                                  <li key={k} className={k === q.correct_option ? "text-teal-700 font-medium" : "text-gray-600"}>
                                    {k.toUpperCase()}. {q[`option_${k}`]} {k === q.correct_option && "✓"}
                                  </li>
                                ))}
                            </ul>
                          </div>
                        ))}
                      </div>
                    )}
                  </CardContent>
                </Card>
              );
            })}
          </div>
        </>
      )}

      {/* Upload lecture */}
      <Modal open={showUpload} title="Upload Lecture" onClose={() => setShowUpload(false)} busy={uploading}>
        <form onSubmit={handleUpload} className="space-y-3">
          <div>
            <label className="block text-sm font-medium text-gray-700 mb-2">Where should this lecture be uploaded?</label>
            <div className="space-y-2">
              {Object.entries(data?.providers ?? {}).map(([value, label]) => (
                <label
                  key={value}
                  className={`flex items-start gap-2 rounded-lg border px-3 py-2 cursor-pointer text-sm ${
                    videoForm.video_provider === value ? "border-teal-600 bg-teal-50" : "border-gray-200"
                  }`}
                >
                  <input
                    type="radio"
                    name="video_provider"
                    value={value}
                    checked={videoForm.video_provider === value}
                    onChange={() => setVideoForm({ ...videoForm, video_provider: value })}
                    className="mt-0.5"
                    disabled={uploading}
                  />
                  <span>
                    <span className="font-medium text-gray-800">{label}</span>
                    {value === "local" && (
                      <span className="block text-xs text-gray-500">
                        Stored in the academy server's private folder and streamed only to signed-in users.
                      </span>
                    )}
                  </span>
                </label>
              ))}
            </div>
          </div>

          {videoForm.video_provider === "local" ? (
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                Lecture File <span className="text-gray-400">(MP4 / WebM / MOV, up to {(data?.max_upload_mb ?? 0) / 1024} GB)</span>
              </label>
              <input
                ref={fileInputRef}
                type="file"
                accept="video/mp4,video/webm,video/quicktime"
                onChange={(e) => pickFile(e.target.files[0] || null)}
                disabled={uploading}
                className="text-sm"
              />
              {videoFile && <p className="text-xs text-gray-500 mt-1">{videoFile.name} &middot; {formatBytes(videoFile.size)}</p>}
            </div>
          ) : (
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">
                {videoForm.video_provider === "youtube" ? "YouTube Video ID" : "Vimeo Video ID"}
              </label>
              <input
                type="text"
                required
                value={videoForm.video_id}
                onChange={(e) => setVideoForm({ ...videoForm, video_id: e.target.value })}
                placeholder={videoForm.video_provider === "youtube" ? "e.g. dQw4w9WgXcQ" : "e.g. 1016625668"}
                className={inputClass}
              />
            </div>
          )}

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Title</label>
            <input
              type="text"
              required
              value={videoForm.title}
              onChange={(e) => setVideoForm({ ...videoForm, title: e.target.value })}
              className={inputClass}
              disabled={uploading}
            />
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Description</label>
            <textarea
              rows={2}
              value={videoForm.description}
              onChange={(e) => setVideoForm({ ...videoForm, description: e.target.value })}
              className={inputClass}
              disabled={uploading}
            />
          </div>

          <div className="grid grid-cols-3 gap-3">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Duration (sec)</label>
              <input
                type="number"
                min="0"
                value={videoForm.duration_seconds}
                onChange={(e) => setVideoForm({ ...videoForm, duration_seconds: e.target.value })}
                className={inputClass}
                disabled={uploading}
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Order</label>
              <input
                type="number"
                min="0"
                value={videoForm.sort_order}
                onChange={(e) => setVideoForm({ ...videoForm, sort_order: e.target.value })}
                className={inputClass}
                disabled={uploading}
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Status</label>
              <select
                value={videoForm.status}
                onChange={(e) => setVideoForm({ ...videoForm, status: e.target.value })}
                className={inputClass}
                disabled={uploading}
              >
                <option value="published">Published</option>
                <option value="draft">Draft</option>
              </select>
            </div>
          </div>

          {uploading && (
            <div>
              <div className="flex justify-between text-xs text-gray-600 mb-1">
                <span>{progress < 100 ? "Uploading..." : "Saving on the server..."}</span>
                <span>{progress}%</span>
              </div>
              <div className="h-2 w-full rounded-full bg-gray-100 overflow-hidden">
                <div className="h-full bg-teal-600 transition-all" style={{ width: `${progress}%` }} />
              </div>
              <p className="text-xs text-gray-500 mt-1">Keep this page open until the upload finishes.</p>
            </div>
          )}

          {uploadError && (
            <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-3 py-2 text-sm">{uploadError}</div>
          )}

          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setShowUpload(false)} disabled={uploading} className={secondaryBtn}>
              Cancel
            </button>
            <button type="submit" disabled={uploading} className={primaryBtn}>
              <Upload className="h-4 w-4" /> {uploading ? "Uploading..." : "Upload"}
            </button>
          </div>
        </form>
      </Modal>

      {/* Add question */}
      <Modal
        open={!!questionVideo}
        title={`Add Pause Question${questionVideo ? ` - ${questionVideo.title}` : ""}`}
        onClose={() => setQuestionVideo(null)}
        busy={savingQuestion}
        maxWidth="max-w-xl"
      >
        <form onSubmit={handleQuestion} className="space-y-3">
          <div className="grid grid-cols-2 gap-3">
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Pause At (mm:ss)</label>
              <input
                type="text"
                required
                pattern="^\d{1,2}(:\d{1,2}){1,2}$"
                value={questionForm.trigger_at}
                onChange={(e) => updateQuestion("trigger_at", e.target.value)}
                className={inputClass}
              />
            </div>
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Type</label>
              <select
                value={questionForm.question_type}
                onChange={(e) => {
                  updateQuestion("question_type", e.target.value);
                  if (e.target.value === "true_false" && !["a", "b"].includes(questionForm.correct_option)) {
                    updateQuestion("correct_option", "a");
                  }
                }}
                className={inputClass}
              >
                <option value="mcq">Multiple Choice</option>
                <option value="true_false">True / False</option>
              </select>
            </div>
          </div>

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Question</label>
            <textarea
              rows={2}
              required
              value={questionForm.question_text}
              onChange={(e) => updateQuestion("question_text", e.target.value)}
              className={inputClass}
            />
          </div>

          {questionForm.question_type === "mcq" ? (
            <div>
              <label className="block text-sm font-medium text-gray-700 mb-1">Options <span className="text-gray-400">(select the correct one)</span></label>
              <div className="space-y-2">
                {["a", "b", "c", "d"].map((k) => (
                  <div key={k} className="flex items-center gap-2">
                    <input
                      type="radio"
                      name="correct_option"
                      checked={questionForm.correct_option === k}
                      onChange={() => updateQuestion("correct_option", k)}
                    />
                    <span className="w-4 text-sm font-medium text-gray-600">{k.toUpperCase()}</span>
                    <input
                      type="text"
                      required={k !== "d"}
                      value={questionForm[`option_${k}`]}
                      onChange={(e) => updateQuestion(`option_${k}`, e.target.value)}
                      placeholder={k === "d" ? "Optional" : ""}
                      className={inputClass}
                    />
                  </div>
                ))}
              </div>
            </div>
          ) : (
            <div className="flex gap-6 text-sm">
              {[["a", "True"], ["b", "False"]].map(([k, label]) => (
                <label key={k} className="flex items-center gap-2">
                  <input
                    type="radio"
                    name="correct_option_tf"
                    checked={questionForm.correct_option === k}
                    onChange={() => updateQuestion("correct_option", k)}
                  />
                  {label} is correct
                </label>
              ))}
            </div>
          )}

          <div>
            <label className="block text-sm font-medium text-gray-700 mb-1">Explanation <span className="text-gray-400">(shown after answering)</span></label>
            <textarea
              rows={2}
              value={questionForm.explanation}
              onChange={(e) => updateQuestion("explanation", e.target.value)}
              className={inputClass}
            />
          </div>

          {questionError && (
            <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-3 py-2 text-sm">{questionError}</div>
          )}

          <div className="flex justify-end gap-2 pt-2">
            <button type="button" onClick={() => setQuestionVideo(null)} disabled={savingQuestion} className={secondaryBtn}>
              Cancel
            </button>
            <button type="submit" disabled={savingQuestion} className={primaryBtn}>
              {savingQuestion ? "Saving..." : "Add Question"}
            </button>
          </div>
        </form>
      </Modal>
    </div>
  );
}

function LecturePreview({ video, onTime }) {
  if (video.stream_url) {
    return (
      <div>
        <video
          src={video.stream_url}
          controls
          controlsList="nodownload"
          preload="metadata"
          onContextMenu={(e) => e.preventDefault()}
          onTimeUpdate={(e) => onTime(Math.floor(e.currentTarget.currentTime))}
          className="w-full max-h-[420px] rounded-lg bg-black"
        />
        <p className="text-xs text-gray-500 mt-1">Pause the video where you want a question, then click "Add MCQ".</p>
      </div>
    );
  }

  const src =
    video.video_provider === "youtube"
      ? `https://www.youtube.com/embed/${video.video_id}`
      : video.video_provider === "vimeo"
        ? `https://player.vimeo.com/video/${video.video_id}`
        : null;

  if (!src) return null;

  return (
    <div className="aspect-video w-full overflow-hidden rounded-lg bg-black">
      <iframe src={src} title={video.title} className="h-full w-full" allow="autoplay; fullscreen; picture-in-picture" allowFullScreen />
    </div>
  );
}
