import React from "react";
import { Video } from "lucide-react";
import { Badge } from "@/components/ui/badge";
import { Card, CardContent } from "@/components/ui/card";
import { countdown, formatTime, isOutsidePakistan, relativeDay } from "@/lib/classTime";

// One meeting with the academy. `now` comes from useNow(), so Join appears on time.
export default function MeetingCard({ meeting, now }) {
  const opens = new Date(meeting.opens_at).getTime();
  const canceled = meeting.status === "canceled";
  const over = now > new Date(meeting.closes_at).getTime();

  return (
    <Card>
      <CardContent className="flex flex-col gap-4 p-5 sm:flex-row sm:items-center sm:justify-between">
        <div className="min-w-0">
          <h3 className="break-words font-semibold text-gray-800">{meeting.title}</h3>
          <p className="mt-0.5 text-sm text-gray-600">
            {relativeDay(meeting.starts_at, now)}, {formatTime(meeting.starts_at)} to {formatTime(meeting.ends_at)}
            {isOutsidePakistan && " (Pakistan time)"}
          </p>
          {meeting.description && <p className="mt-2 whitespace-pre-line break-words text-sm text-gray-600">{meeting.description}</p>}
        </div>
        <div className="flex-shrink-0 text-sm text-gray-600">
          {canceled ? (
            <Badge variant="destructive">Canceled</Badge>
          ) : over ? (
            "Ended"
          ) : now >= opens ? (
            <a
              href={`/teacher/meetings/${meeting.id}/join`}
              target="_blank"
              rel="noopener noreferrer"
              className="inline-flex items-center justify-center gap-1.5 rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-semibold text-white transition-colors hover:bg-teal-800"
            >
              <Video className="h-4 w-4" /> Join meeting
            </a>
          ) : (
            `Opens in ${countdown(opens - now)}`
          )}
        </div>
      </CardContent>
    </Card>
  );
}
