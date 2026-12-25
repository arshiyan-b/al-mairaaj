import React, { useEffect, useState } from "react";
import { Link, useParams, useNavigate, useSearchParams } from "react-router-dom";
import BatchChat from "../components/BatchChat";
import ClassList from "../components/ClassList";
import { chatRequest } from "@/lib/chat";
import { Card, CardContent } from "@/components/ui/card";
import { Button } from "@/components/ui/button";
import { Badge } from "@/components/ui/badge";
import { Avatar, AvatarFallback } from "@/components/ui/avatar";
import { Separator } from "@/components/ui/separator";
import { Skeleton } from "@/components/ui/skeleton";
import { motion, AnimatePresence } from "framer-motion";
import {
  ArrowLeft,
  Users,
  CalendarDays,
  Clock,
  BookOpen,
  GraduationCap,
  Video,
  X,
  Loader2,
  MessageCircle,
  PlayCircle,
} from "lucide-react";

// Used for the "enrolled student can Join" cutoff (Join button becomes active
// this many minutes before the class starts).
const JOIN_CUTOFF_MINUTES = 30;

// Used for the "enrollment closed" cutoff. Enrollment now stays OPEN until
// this many minutes AFTER the class start time, then closes.
const ENROLLMENT_CLOSE_AFTER_START_MINUTES = 10;

function formatClassTime(raw) {
  if (!raw) return "";
  const [hourStr, minute] = raw.split(":");
  let hour = parseInt(hourStr, 10);
  const ampm = hour >= 12 ? "PM" : "AM";
  hour = hour % 12 || 12;
  return `${hour}:${minute} ${ampm}`;
}

const LiveClassesBatch = () => {
  const { id } = useParams();
  const navigate = useNavigate();

  // ?tab=messages, so other pages can link straight to the chat.
  const [params, setParams] = useSearchParams();
  const [unread, setUnread] = useState(0);

  const [batch, setBatch] = useState(null);
  const [liveClasses, setLiveClasses] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const [enrollingId, setEnrollingId] = useState(null);
  const [joiningId, setJoiningId] = useState(null);
  const [modalClass, setModalClass] = useState(null); // holds { ...class, reason: "early" | "ended" }

  useEffect(() => {
    setLoading(true);
    setError(null);
    fetch(`/api/student/live-class-batch/${id}`, { headers: { Accept: "application/json" } })
      .then((res) => {
        if (!res.ok) throw new Error(`Batch not found (${res.status})`);
        return res.json();
      })
      .then((data) => {
        setBatch(data.batch);
        setLiveClasses(data.live_classes || []);
      })
      .catch((err) => setError(err.message))
      .finally(() => setLoading(false));
  }, [id]);

  // The chat keeps this up to date itself once it is open.
  const isEnrolled = Boolean(batch?.is_enrolled);
  const showMessages = isEnrolled && params.get("tab") === "messages";
  useEffect(() => {
    if (!isEnrolled || showMessages) return;
    chatRequest("/conversations")
      .then(({ batches }) => {
        const mine = batches.find((b) => b.batch_id === batch.id);
        setUnread((mine?.group?.unread || 0) + (mine?.private?.unread || 0));
      })
      .catch(() => {});
  }, [isEnrolled, showMessages, batch?.id]);

  const getMinutesUntilStart = (classDate, startTime) => {
    const target = new Date(`${classDate}T${startTime}`);
    return (target.getTime() - Date.now()) / 60000;
  };

  // Positive once the class has started; e.g. 12 means the class started
  // 12 minutes ago.
  const getMinutesSinceStart = (classDate, startTime) => {
    const target = new Date(`${classDate}T${startTime}`);
    return (Date.now() - target.getTime()) / 60000;
  };

  const isClassEnded = (classDate, endTime) => {
    const end = new Date(`${classDate}T${endTime}`);
    return Date.now() > end.getTime();
  };

  const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || "";

  const handleEnroll = (classId) => {
    if (enrollingId) return; // guard against double submits
    setEnrollingId(classId);

    const form = document.createElement("form");
    form.method = "POST";
    form.action = `/live-class-enroll/${classId}`;

    const token = document.createElement("input");
    token.type = "hidden";
    token.name = "_token";
    token.value = csrfToken;

    form.appendChild(token);
    document.body.appendChild(form);
    form.submit();
  };

  const [batchEnrolling, setBatchEnrolling] = useState(false);

  const handleBatchEnroll = () => {
    if (batchEnrolling) return; // guard against double submits
    setBatchEnrolling(true);

    const form = document.createElement("form");
    form.method = "POST";
    form.action = `/live-class-batch-enroll/${id}`;

    const token = document.createElement("input");
    token.type = "hidden";
    token.name = "_token";
    token.value = csrfToken;

    form.appendChild(token);
    document.body.appendChild(form);
    form.submit();
  };

  const handleJoin = async (liveClassId) => {
    if (joiningId) return;

    setJoiningId(liveClassId);

    try {
      const response = await fetch("/meeting/join", {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-CSRF-TOKEN": csrfToken,
        },
        body: JSON.stringify({
          live_class_id: liveClassId,
        }),
      });

      const data = await response.json();

      if (!response.ok) {
        throw new Error(
          data.message || "Unable to join the meeting."
        );
      }

      window.open(
        data.meeting_url,
        "_blank",
        "noopener,noreferrer"
      );
    } catch (error) {
      console.error("Meeting join error:", error);

      alert(
        error.message || "Unable to join the meeting."
      );
    } finally {
      setJoiningId(null);
    }
  };

  if (loading) return <BatchSkeleton />;

  if (error || !batch) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[#F7F6F2] dark:bg-[#0F1120]">
        <p className="text-sm text-gray-500">{error || "Batch not found."}</p>
      </div>
    );
  }

  // An inactive teacher takes no new enrollments; what a student already has stays open.
  const teacherActive = Boolean(batch.teacher) && batch.teacher.is_active !== false;

  return (
    <div className="min-h-screen bg-[#F7F6F2] px-4 py-6 dark:bg-[#0F1120] md:px-8 md:py-10">
      <div className="mx-auto max-w-3xl">
        <button
          onClick={() => navigate(-1)}
          className="mb-6 flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700"
        >
          <ArrowLeft className="h-4 w-4" /> Back
        </button>

        {/* Batch summary card */}
        <motion.div initial={{ opacity: 0, y: 16 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.4 }}>
          <Card className="rounded-xl shadow-sm">
            <CardContent className="p-6 md:p-8">
              <div className="flex items-start justify-between">
                <Avatar className="h-12 w-12">
                  <AvatarFallback className="bg-indigo-100 text-lg text-indigo-600">
                    {batch.title?.charAt(0) ?? "B"}
                  </AvatarFallback>
                </Avatar>
                <div className="flex items-center gap-3">
                  <Badge className="bg-emerald-50 capitalize text-emerald-600 hover:bg-emerald-50">
                    {batch.status}
                  </Badge>

                  {!batch.is_enrolled && (
                    <Button
                      size="sm"
                      disabled={batchEnrolling}
                      onClick={handleBatchEnroll}
                      className="bg-indigo-600 text-white hover:bg-indigo-700"
                    >
                      {batchEnrolling ? (
                        <>
                          <Loader2 className="mr-2 h-3.5 w-3.5 animate-spin" /> Enrolling...
                        </>
                      ) : (
                        "Enroll Now"
                      )}
                    </Button>
                  )}
                </div>
              </div>

              <h1 className="mt-4 text-2xl font-semibold text-gray-800">
                {batch.title}
              </h1>
              {batch.description && <p className="mt-2 text-sm text-gray-500">{batch.description}</p>}

              <Separator className="my-5" />

              <div className="grid grid-cols-2 gap-5 text-sm md:grid-cols-3">

                <div className="col-span-2 md:col-span-3">
                  <p className="flex items-center gap-1 text-xs text-gray-400">
                    <BookOpen className="h-3.5 w-3.5" /> For classes
                  </p>
                  <ClassList item={batch} className="mt-1 space-y-0.5 font-medium text-gray-700" />
                </div>

                <div>
                  <p className="flex items-center gap-1 text-xs text-gray-400">
                    <GraduationCap className="h-3.5 w-3.5" /> Teacher
                  </p>

                  {teacherActive ? (
                    <Link
                      to={`/teacher/${batch.teacher.id}`}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="mt-1 inline-block font-medium text-blue-600 hover:text-blue-800 hover:underline"
                    >
                      {batch.teacher.name}
                    </Link>
                  ) : (
                    <p className="mt-1 font-medium text-gray-700">{batch.teacher?.name ?? "—"}</p>
                  )}
                </div>

                <div>
                  <p className="flex items-center gap-1 text-xs text-gray-400">
                    <CalendarDays className="h-3.5 w-3.5" /> Duration
                  </p>
                  <p className="mt-1 font-mono text-xs font-medium text-gray-700">
                    {batch.formatted_start_date} – {batch.formatted_end_date}
                  </p>
                </div>

                <div>
                  <p className="flex items-center gap-1 text-xs text-gray-400">
                    <Users className="h-3.5 w-3.5" /> Total Classes
                  </p>
                  <p className="mt-1 font-medium text-gray-700">{batch.total_classes ?? "—"}</p>
                </div>

              </div>

            </CardContent>
          </Card>
        </motion.div>

        {isEnrolled && (
          <div className="mt-8 flex gap-1 border-b border-gray-200" role="tablist" aria-label="Batch sections">
            {[
              { key: "classes", label: "Classes", icon: CalendarDays },
              { key: "messages", label: "Messages", icon: MessageCircle },
            ].map(({ key, label, icon: Icon }) => {
              const selected = showMessages === (key === "messages");
              return (
                <button
                  key={key}
                  type="button"
                  role="tab"
                  aria-selected={selected}
                  onClick={() => setParams(key === "messages" ? { tab: key } : {}, { replace: true })}
                  className={`-mb-px flex items-center gap-2 border-b-2 px-4 py-2.5 text-sm font-medium ${
                    selected ? "border-teal-700 text-teal-800" : "border-transparent text-gray-500 hover:text-gray-800"
                  }`}
                >
                  <Icon className="h-4 w-4" /> {label}
                  {key === "messages" && unread > 0 && (
                    <span className="rounded-full bg-red-600 px-1.5 text-[11px] font-bold text-white">
                      {unread > 99 ? "99+" : unread}
                      <span className="sr-only"> unread</span>
                    </span>
                  )}
                </button>
              );
            })}
          </div>
        )}

        {showMessages ? (
          <div className="mt-6">
            <BatchChat batchId={batch.id} onUnread={setUnread} />
          </div>
        ) : (
        <motion.div
          initial={{ opacity: 0, y: 16 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.4, delay: 0.1 }}
          className="mt-8"
        >
          <h2 className="mb-4 text-lg font-semibold text-gray-800">
            Class Schedule
          </h2>

          {liveClasses.length === 0 ? (
            <div className="rounded-xl border border-dashed border-gray-200 bg-white/60 px-6 py-10 text-center">
              <CalendarDays className="mx-auto h-8 w-8 text-gray-300" />
              <p className="mt-3 text-sm font-medium text-gray-600">No classes scheduled yet</p>
              <p className="mt-1 text-xs text-gray-400">Sessions will appear here once they're added.</p>
            </div>
          ) : (
            <div className="space-y-3">
              {liveClasses.map((c) => {
                const isLive = c.status?.toLowerCase() === "live";

                // Controls when the "Join" button becomes active for an
                // already-enrolled student (opens JOIN_CUTOFF_MINUTES before start).
                const minutesUntilStart = getMinutesUntilStart(c.class_date, c.start_time);
                const withinJoinCutoff = minutesUntilStart <= JOIN_CUTOFF_MINUTES;

                // Controls when enrollment closes: it now stays open until
                // ENROLLMENT_CLOSE_AFTER_START_MINUTES after the class has
                // started, instead of closing 30 minutes before start.
                const minutesSinceStart = getMinutesSinceStart(c.class_date, c.start_time);
                const enrollmentClosed = minutesSinceStart >= ENROLLMENT_CLOSE_AFTER_START_MINUTES;

                const ended = isClassEnded(c.class_date, c.end_time);
                const isEnrolling = enrollingId === c.id;
                const showEnrollButton = teacherActive && !c.is_enrolled && !enrollmentClosed;

                return (
                  <Card key={c.id} className={`rounded-xl shadow-sm ${isLive ? "border-l-4 border-amber-500" : ""}`}>
                    <CardContent className="flex flex-wrap items-center justify-between gap-4 p-5">
                      <div>
                        <h4 className="text-sm font-semibold text-gray-800">{c.title}</h4>

                        {c.description && (
                          <p className="mt-1 text-xs text-gray-500">{c.description}</p>
                        )}

                        <div className="mt-2 flex items-center gap-3 text-xs text-gray-500">
                          <span className="flex items-center gap-1">
                            <CalendarDays className="h-3.5 w-3.5" />
                            {c.formatted_class_date ?? c.class_date}
                          </span>

                          <span className="flex items-center gap-1 font-mono">
                            <Clock className="h-3.5 w-3.5" />
                            {formatClassTime(c.start_time)} – {formatClassTime(c.end_time)}
                          </span>
                        </div>

                        {showEnrollButton && (
                          <div className="mt-2 font-semibold text-s text-purple-600">
                            Rs. {Number(c.price).toFixed(0)}
                          </div>
                        )}
                      </div>

                      <div className="flex items-center gap-3">
                        <Badge
                          className={
                            c.status?.toLowerCase() === "live"
                              ? "bg-amber-500 text-white hover:bg-amber-500"
                              : c.status?.toLowerCase() === "completed"
                              ? "bg-emerald-50 text-emerald-600 hover:bg-emerald-50"
                              : "bg-slate-100 text-slate-700 hover:bg-slate-100"
                          }
                        >
                          {c.status}
                        </Badge>

                        {/* Enroll/Join buttons for individual classes are only shown once
                            the student is enrolled in the batch itself. */}
                        {c.is_enrolled && c.recordings_count > 0 ? (
                          <Button size="sm" onClick={() => navigate(`/live-class/${c.id}/recording`)}>
                            <PlayCircle className="mr-2 h-3.5 w-3.5" /> Watch recording
                          </Button>
                        ) : batch.is_enrolled && (
                          c.is_enrolled ? (
                            ended ? (
                              // Enrolled but class has already ended
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setModalClass({ ...c, reason: "ended" })}
                              >
                                <Video className="mr-2 h-3.5 w-3.5" /> Join
                              </Button>
                            ) : withinJoinCutoff ? (
                              // Enrolled + within 30 min of start (or already started) -> active Join link
                              <Button size="sm" onClick={() => handleJoin(c.id)}>
                                <Video className="mr-2 h-3.5 w-3.5" /> Join
                              </Button>
                            ) : (
                              // Enrolled but more than 30 min out -> disabled-looking Join that opens an info modal
                              <Button
                                size="sm"
                                variant="outline"
                                onClick={() => setModalClass({ ...c, reason: "early" })}
                              >
                                <Video className="mr-2 h-3.5 w-3.5" /> Join
                              </Button>
                            )
                          ) : enrollmentClosed || !teacherActive ? (
                            // Not enrolled + more than 10 min past start -> can no longer enroll
                            <Button size="sm" variant="outline" disabled>
                              Enrollment Closed
                            </Button>
                          ) : (
                            // Not enrolled + still within 10 min of start (or before it) -> can enroll
                            <Button
                              size="sm"
                              disabled={isEnrolling}
                              onClick={() => handleEnroll(c.id)}
                            >
                              {isEnrolling ? (
                                <>
                                  <Loader2 className="mr-2 h-3.5 w-3.5 animate-spin" /> Enrolling...
                                </>
                              ) : (
                                "Enroll"
                              )}
                            </Button>
                          )
                        )}
                      </div>
                    </CardContent>
                  </Card>
                );
              })}
            </div>
          )}
        </motion.div>
        )}
      </div>

      {/* Small modal shown when an enrolled student clicks Join too early or after the class has ended */}
      <AnimatePresence>
        {modalClass && (
          <motion.div
            className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 px-4"
            initial={{ opacity: 0 }}
            animate={{ opacity: 1 }}
            exit={{ opacity: 0 }}
            onClick={() => setModalClass(null)}
          >
            <motion.div
              className="w-full max-w-sm rounded-xl bg-white p-6 shadow-lg dark:bg-[#171a2e]"
              initial={{ opacity: 0, scale: 0.95, y: 8 }}
              animate={{ opacity: 1, scale: 1, y: 0 }}
              exit={{ opacity: 0, scale: 0.95, y: 8 }}
              onClick={(e) => e.stopPropagation()}
            >
              <div className="flex items-start justify-between">
                <h3 className="text-sm font-semibold text-gray-800">
                  {modalClass.reason === "ended" ? "This class has ended" : "Meeting Link not available yet"}
                </h3>
                <button
                  onClick={() => setModalClass(null)}
                  className="text-gray-400 hover:text-gray-600"
                >
                  <X className="h-4 w-4" />
                </button>
              </div>
              <p className="mt-2 text-sm text-gray-500">
                {modalClass.reason === "ended" ? (
                  <>
                    This session took place on {modalClass.formatted_class_date ?? modalClass.class_date} and is
                    no longer available to join. If your teacher uploads the recording, you can watch it here.
                  </>
                ) : (
                  <>
                    The Join button activates {JOIN_CUTOFF_MINUTES} minutes before the class starts,
                    at {formatClassTime(modalClass.start_time)} on{" "}
                    {modalClass.formatted_class_date ?? modalClass.class_date}.
                  </>
                )}
              </p>
              <Button size="sm" className="mt-4 w-full" onClick={() => setModalClass(null)}>
                Got it
              </Button>
            </motion.div>
          </motion.div>
        )}
      </AnimatePresence>
    </div>
  );
};

function BatchSkeleton() {
  return (
    <div className="min-h-screen bg-[#F7F6F2] px-4 py-6 dark:bg-[#0F1120] md:px-8 md:py-10">
      <div className="mx-auto max-w-3xl space-y-6">
        <Skeleton className="h-6 w-16" />
        <Skeleton className="h-64 rounded-xl" />
        <Skeleton className="h-40 rounded-xl" />
      </div>
    </div>
  );
}

export default LiveClassesBatch;