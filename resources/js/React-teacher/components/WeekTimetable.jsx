import React from "react";
import { Link } from "react-router-dom";
import { Video } from "lucide-react";
import { formatTime } from "@/lib/classTime";

const pakistanDay = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Karachi" });
const name = new Intl.DateTimeFormat("en-GB", { timeZone: "UTC", weekday: "long" });
const shortName = new Intl.DateTimeFormat("en-GB", { timeZone: "UTC", weekday: "short" });
const date = new Intl.DateTimeFormat("en-GB", { timeZone: "UTC", day: "numeric", month: "short" });

/** "2027-01-04" and a number of days later, as a date in the same form. */
export const addDays = (day, count) => new Date(Date.parse(`${day}T00:00:00Z`) + count * 86400000).toISOString().slice(0, 10);

/** The week as a timetable: seven columns on a wide screen, a list of days on a small one. */
export default function WeekTimetable({ start, items, now }) {
  const today = pakistanDay.format(now);
  const days = Array.from({ length: 7 }, (_, i) => addDays(start, i));

  return (
    <ol className="grid overflow-hidden rounded-xl border border-gray-200 bg-white lg:grid-cols-7">
      {days.map((day) => {
        const at = new Date(`${day}T00:00:00Z`);
        const list = items.filter((item) => pakistanDay.format(new Date(item.starts_at)) === day);
        const isToday = day === today;

        return (
          <li
            key={day}
            className={`flex gap-4 border-gray-200 px-4 py-3 not-first:border-t lg:block lg:min-h-52 lg:px-2 lg:pb-3 lg:not-first:border-l lg:not-first:border-t-0 ${isToday ? "bg-(--mist)" : ""} ${list.length ? "" : "max-lg:py-2"}`}
          >
            <p className="w-16 flex-shrink-0 lg:mb-3 lg:w-auto lg:px-1" aria-current={isToday ? "date" : undefined}>
              <span className="sr-only">{name.format(at)}</span>
              <span aria-hidden="true" className={`block text-sm ${isToday ? "font-semibold text-teal-800" : "text-gray-600"}`}>{isToday ? "Today" : shortName.format(at)}</span>
              <span className={`block text-sm ${isToday ? "font-medium text-gray-900" : "text-gray-500"}`}>{date.format(at)}</span>
            </p>
            {list.length > 0 ? (
              <ul className="min-w-0 flex-1 space-y-2">
                {list.map((item) => <Slot key={`${item.kind}-${item.id}`} item={item} now={now} />)}
              </ul>
            ) : (
              <p className="text-sm text-gray-500 lg:sr-only">Nothing planned</p>
            )}
          </li>
        );
      })}
    </ol>
  );
}

function Slot({ item, now }) {
  const canceled = item.status === "canceled";
  const over = item.status === "completed" || now > Date.parse(item.ends_at);
  const on = !canceled && !over && now >= Date.parse(item.starts_at);
  const look = canceled
    ? "border border-gray-200 text-gray-500"
    : on
      ? "bg-(--marigold) text-(--ink)"
      : over
        ? "bg-gray-100 text-gray-700"
        : item.kind === "meeting"
          ? "border border-teal-700 bg-white text-teal-900"
          : "bg-teal-700 text-white";

  return (
    <li>
      <Link
        to={item.kind === "meeting" ? "/teacher/meetings" : `/teacher/live-class/${item.id}`}
        className={`block rounded-lg px-3 py-2 text-sm underline-offset-2 hover:underline ${look}`}
      >
        <span className="block tabular-nums">{on ? "On now" : formatTime(item.starts_at)}</span>
        <span className={`mt-0.5 block break-words font-medium leading-snug ${canceled ? "line-through" : ""}`}>{item.title}</span>
        <span className="mt-0.5 flex items-start gap-1 break-words text-xs leading-snug">
          {item.kind === "meeting" && <Video className="mt-px h-3.5 w-3.5 flex-shrink-0" />}
          {canceled ? "Canceled" : item.kind === "meeting" ? "Academy meeting" : item.batch}
        </span>
      </Link>
    </li>
  );
}
