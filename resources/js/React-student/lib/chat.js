import { useCallback, useEffect, useState } from "react";
import { withCsrfHeaders } from "./csrf";

export const CHAT_READ_EVENT = "chat:read";

export async function chatRequest(path, { method = "GET", body } = {}) {
  const res = await fetch(`/api/chat${path}`, {
    method,
    headers: method === "GET" ? { Accept: "application/json" } : withCsrfHeaders(),
    credentials: "same-origin",
    body: body ? JSON.stringify(body) : undefined,
  });

  const data = await res.json().catch(() => ({}));

  if (!res.ok) {
    if (res.status === 429) throw new Error("You're sending messages too quickly. Please wait a moment.");
    if (res.status === 401 || res.status === 419) throw new Error("Your session has expired. Please refresh the page.");
    throw new Error(data.message || "Something went wrong. Please try again.");
  }

  return data;
}

// Runs `callback` now and then every `ms`, skipping hidden tabs so an idle
// tab doesn't keep hitting the server.
export function usePolling(callback, ms) {
  useEffect(() => {
    callback();
    const tick = () => {
      if (!document.hidden) callback();
    };
    const timer = setInterval(tick, ms);
    document.addEventListener("visibilitychange", tick);

    return () => {
      clearInterval(timer);
      document.removeEventListener("visibilitychange", tick);
    };
  }, [callback, ms]);
}

export function useUnreadMessages() {
  const [unread, setUnread] = useState(0);

  const load = useCallback(() => {
    chatRequest("/unread")
      .then((data) => setUnread(data.unread || 0))
      .catch(() => {}); // The badge is a nicety; the chat page reports real errors.
  }, []);

  usePolling(load, 30000);

  // Drop the badge as soon as a chat is read, not at the next poll.
  useEffect(() => {
    window.addEventListener(CHAT_READ_EVENT, load);
    return () => window.removeEventListener(CHAT_READ_EVENT, load);
  }, [load]);

  return unread;
}

export function formatChatTime(iso) {
  if (!iso) return "";
  const date = new Date(iso);
  const sameDay = date.toDateString() === new Date().toDateString();

  return sameDay
    ? date.toLocaleTimeString([], { hour: "numeric", minute: "2-digit" })
    : date.toLocaleDateString([], { day: "numeric", month: "short" });
}

export function formatChatDay(iso) {
  const date = new Date(iso);
  const today = new Date();
  const yesterday = new Date();
  yesterday.setDate(today.getDate() - 1);

  if (date.toDateString() === today.toDateString()) return "Today";
  if (date.toDateString() === yesterday.toDateString()) return "Yesterday";
  return date.toLocaleDateString([], { day: "numeric", month: "long", year: "numeric" });
}
