import React from "react";
import { Video } from "lucide-react";
import { useNow } from "@/lib/classTime";
import { useMeetings } from "../lib/meetings";

/** A bar on every page while a meeting with the academy is on, so an unplanned one isn't missed. */
export default function MeetingNow() {
  const { data } = useMeetings();
  const now = useNow();
  const meeting = data?.upcoming.find(
    (m) => m.status !== "canceled" && now >= new Date(m.starts_at).getTime() && now < new Date(m.ends_at).getTime(),
  );

  return (
    <div role="status">
      {meeting && (
        <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-(--marigold) px-5 py-3 text-(--ink)">
          <p className="min-w-0 break-words">
            A meeting with the academy is on now: <span className="font-semibold">{meeting.title}</span>
          </p>
          <a
            href={`/teacher/meetings/${meeting.id}/join`}
            target="_blank"
            rel="noopener noreferrer"
            className="inline-flex items-center gap-2 rounded-lg bg-(--deep) px-4 py-2 text-sm font-semibold text-white hover:bg-(--ink)"
          >
            <Video className="h-4 w-4" /> Join meeting
          </a>
        </div>
      )}
    </div>
  );
}
