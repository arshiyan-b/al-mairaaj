import React from "react";
import { formatDay, formatMonth, formatTime, formatWeekday } from "@/lib/classTime";

// One class in a schedule: its date on the left, what the student can do on the right.
export default function ClassRow({ item, state, note, children }) {
  return (
    <li className="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-4 sm:px-5">
      <div
        className={`w-14 flex-shrink-0 rounded-lg py-2 text-center ${
          state.live ? "bg-amber-100 text-amber-900" : state.past || state.canceled ? "bg-gray-100 text-gray-500" : "bg-teal-50 text-teal-900"
        }`}
      >
        <span className="block text-xl font-semibold leading-none tabular-nums">{formatDay(item.starts_at)}</span>
        <span className="mt-1 block text-xs">{formatMonth(item.starts_at)}</span>
      </div>

      <div className="min-w-0 flex-1 basis-40">
        <h3 className={`break-words font-medium ${state.canceled ? "text-gray-500 line-through" : "text-gray-900"}`}>{item.title}</h3>
        <p className="mt-0.5 text-sm text-gray-600">
          {formatWeekday(item.starts_at)}, {formatTime(item.starts_at)} to {formatTime(item.ends_at)}
        </p>
        {note && <p className="mt-0.5 break-words text-sm text-gray-500">{note}</p>}
      </div>

      <div className="ml-[4.5rem] flex min-w-0 flex-wrap items-center gap-2 text-sm sm:ml-0">
        {state.canceled ? <span className="text-gray-500">Canceled</span> : children}
      </div>
    </li>
  );
}
