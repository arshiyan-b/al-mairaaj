import React, { useState } from "react";
import { Link } from "react-router-dom";
import { ChevronLeft, ChevronRight, FolderUp, UploadCloud, Video } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { countdown, formatDate, formatTime, isOutsidePakistan, relativeDay, useNow } from "@/lib/classTime";
import WeekTimetable, { addDays } from "../components/WeekTimetable";
import { PageHead, Problem, SectionTitle, smallButton } from "../components/ui";
import { useLoad } from "../lib/load";

const MEETING_OPENS = 30 * 60000;

export default function Dashboard() {
  const [week, setWeek] = useState("");
  const { data, error } = useLoad(`/api/teacher/overview${week ? `?week=${week}` : ""}`, "Your week");
  const now = useNow();
  const shown = data?.week.start;

  return (
    <div>
      <PageHead title="My week" />
      <Problem>{error}</Problem>

      {!data && !error && (
        <div role="status" aria-label="Loading your week">
          <Skeleton className="h-32 w-full rounded-xl" />
          <Skeleton className="mt-8 h-64 w-full rounded-xl" />
        </div>
      )}

      {data && (
        <>
          <NextUp item={data.next} now={now} />

          <section className="mt-8" aria-labelledby="timetable">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
              <h2 id="timetable" className="text-lg font-semibold text-gray-900">
                {formatDate(`${shown}T07:00:00Z`)} to {formatDate(`${addDays(shown, 6)}T07:00:00Z`)}
              </h2>
              <div className="flex gap-2">
                <button type="button" onClick={() => setWeek(addDays(shown, -7))} aria-label="Week before" className={`${smallButton} px-2!`}><ChevronLeft className="h-5 w-5" /></button>
                <button type="button" onClick={() => setWeek("")} disabled={!week} className={smallButton}>This week</button>
                <button type="button" onClick={() => setWeek(addDays(shown, 7))} aria-label="Week after" className={`${smallButton} px-2!`}><ChevronRight className="h-5 w-5" /></button>
              </div>
            </div>
            <WeekTimetable start={shown} items={data.week.items} now={now} />
            {isOutsidePakistan && <p className="mt-2 text-sm text-gray-600">All times are Pakistan time.</p>}
          </section>

          {data.missing_recordings.length > 0 && (
            <section className="mt-10">
              <SectionTitle title="Recordings to add" text="These classes have ended, and their students can't watch them again yet." />
              <ul className="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
                {data.missing_recordings.map((c) => (
                  <li key={c.id} className="flex flex-wrap items-center justify-between gap-3 border-l-4 border-(--marigold) px-4 py-3.5 first:rounded-t-xl last:rounded-b-xl sm:px-5">
                    <div className="min-w-0">
                      <p className="break-words font-medium text-gray-900">{c.title}</p>
                      <p className="break-words text-sm text-gray-600">{formatDate(c.starts_at)}, {c.batch}</p>
                    </div>
                    <Link to={`/teacher/live-class/${c.id}#recording`} className={smallButton}><UploadCloud className="h-4 w-4" /> Add recording</Link>
                  </li>
                ))}
              </ul>
            </section>
          )}
        </>
      )}
    </div>
  );
}

/** What the teacher most likely came for: the class or meeting that is on, or the next one. */
function NextUp({ item, now }) {
  if (!item) {
    return (
      <div className="rounded-xl bg-(--deep) px-6 py-7 text-white">
        <p className="text-xl font-semibold">No classes coming up</p>
        <p className="mt-1 text-white/80">Open a batch to add its next live class.</p>
        <Link to="/teacher/batches" className="mt-4 inline-flex rounded-lg bg-white px-4 py-2.5 text-sm font-medium text-(--deep) hover:bg-(--mist) focus-visible:outline-white!">Open my batches</Link>
      </div>
    );
  }

  const start = Date.parse(item.starts_at);
  const on = now >= start;
  const meeting = item.kind === "meeting";
  // The bar at the top of every page already shows a meeting that is on.
  if (meeting && now >= start && now < new Date(item.ends_at).getTime()) return null;
  const canJoin = !meeting || now >= start - MEETING_OPENS;

  return (
    <div className="flex flex-wrap items-end justify-between gap-x-8 gap-y-5 rounded-xl bg-(--deep) px-6 py-7 text-white">
      <div className="min-w-0 flex-1 basis-72">
        <p className={on ? "inline-block rounded-md bg-(--marigold) px-2 py-0.5 text-sm font-medium text-(--ink)" : "text-(--marigold)"}>
          {on ? "On now" : `Next, in ${countdown(start - now)}`}
        </p>
        <h2 className="mt-2 break-words text-2xl font-semibold md:text-3xl">{item.title}</h2>
        <p className="mt-1.5 break-words text-white/85">
          {relativeDay(item.starts_at, now)}, {formatTime(item.starts_at)} to {formatTime(item.ends_at)}. {meeting ? "Meeting with the academy" : item.batch}
        </p>
      </div>
      <div className="flex flex-wrap gap-2">
        {!meeting && (
          <Link to={`/teacher/live-class/${item.id}#materials`} className="inline-flex items-center gap-2 rounded-lg border border-white/40 px-4 py-2.5 text-sm font-medium hover:bg-white/10 focus-visible:outline-white!">
            <FolderUp className="h-4 w-4" /> Add materials
          </Link>
        )}
        {canJoin ? (
          <a
            href={meeting ? `/teacher/meetings/${item.id}/join` : `/teacher/jitsi/${item.id}/join`}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-2 rounded-lg bg-white px-5 py-2.5 text-sm font-medium text-(--deep) hover:bg-(--mist) focus-visible:outline-white!"
          >
            <Video className="h-4 w-4" /> {meeting ? "Join meeting" : "Join class"}
          </a>
        ) : (
          <p className="py-2.5 text-sm text-white/80">You can join 30 minutes before.</p>
        )}
      </div>
    </div>
  );
}
