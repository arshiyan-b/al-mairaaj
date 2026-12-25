import { useEffect, useState } from "react";

// Classes run on Pakistan time, whatever the student's own clock is set to.
const ZONE = "Asia/Karachi";
const JOIN_OPENS_BEFORE = 30 * 60000;
const ENROLL_CLOSES_AFTER = 10 * 60000;

const format = (options) => {
  const f = new Intl.DateTimeFormat("en-GB", { timeZone: ZONE, ...options });
  return (value) => (value ? f.format(new Date(value)) : "");
};
const time = format({ hour: "numeric", minute: "2-digit", hour12: true });
export const formatTime = (value) => time(value).toUpperCase();
export const formatDay = format({ day: "numeric" });
export const formatMonth = format({ month: "short" });
export const formatWeekday = format({ weekday: "long" });
export const formatDate = format({ weekday: "short", day: "numeric", month: "short" });
const dayKey = format({ year: "numeric", month: "2-digit", day: "2-digit" });

/** Someone in another country needs to be told whose time this is. */
export const isOutsidePakistan = new Date().getTimezoneOffset() !== -300;

export function relativeDay(value, now) {
  if (dayKey(value) === dayKey(now)) return "Today";
  if (dayKey(value) === dayKey(now + 86400000)) return "Tomorrow";
  return formatDate(value);
}

/** "2 days 4 hours", "3 hours 10 minutes", "12 minutes" */
export function countdown(ms) {
  const minutes = Math.max(1, Math.ceil(ms / 60000));
  const parts = [
    [Math.floor(minutes / 1440), "day"],
    [Math.floor((minutes % 1440) / 60), "hour"],
    [minutes % 60, "minute"],
  ].filter(([n]) => n > 0);
  return parts.slice(0, 2).map(([n, unit]) => `${n} ${unit}${n === 1 ? "" : "s"}`).join(" ");
}

export function classState(c, now) {
  const status = c.status?.toLowerCase();
  const start = new Date(c.starts_at).getTime();
  const end = new Date(c.ends_at).getTime();
  const canceled = status === "canceled" || status === "cancelled";
  const ended = !canceled && (status === "completed" || now > end);
  const running = !canceled && !ended;

  return {
    start,
    canceled,
    ended,
    past: ended || now > end,
    live: running && (status === "live" || now >= start),
    canJoin: running && (status === "live" || now >= start - JOIN_OPENS_BEFORE),
    joinOpensAt: start - JOIN_OPENS_BEFORE,
    canEnroll: running && now < start + ENROLL_CLOSES_AFTER,
  };
}

/** The current time, updated often enough for Join buttons to appear on time. */
export function useNow(every = 20000) {
  const [now, setNow] = useState(() => Date.now());
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), every);
    return () => clearInterval(timer);
  }, [every]);
  return now;
}
