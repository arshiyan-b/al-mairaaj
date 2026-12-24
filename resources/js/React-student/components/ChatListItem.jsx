import React from "react";
import { formatChatTime } from "@/lib/chat";

export default function ChatListItem({ name, pictureUrl, icon: Icon, hint, chat, active, onClick }) {
  const preview = chat?.last_message
    ? `${chat.last_message_mine ? "You: " : ""}${chat.last_message}`
    : hint;

  return (
    <button
      type="button"
      onClick={onClick}
      aria-current={active ? "true" : undefined}
      className={`flex w-full items-center gap-3 border-b border-gray-100 px-4 py-3 text-left transition-colors ${
        active ? "bg-teal-50" : "hover:bg-gray-50"
      }`}
    >
      {pictureUrl ? (
        <img src={pictureUrl} alt="" className="h-11 w-11 shrink-0 rounded-full object-cover" />
      ) : (
        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-teal-700 font-semibold text-white">
          {Icon ? <Icon className="h-5 w-5" /> : (name || "?").charAt(0).toUpperCase()}
        </span>
      )}
      <span className="min-w-0 flex-1">
        <span className="flex items-baseline justify-between gap-2">
          <span className="truncate text-sm font-semibold text-gray-900">{name}</span>
          <span className="shrink-0 text-xs text-gray-500">{formatChatTime(chat?.last_message_at)}</span>
        </span>
        <span className="flex items-center justify-between gap-2">
          <span className={`truncate text-xs ${chat?.unread ? "font-semibold text-gray-900" : "text-gray-500"}`}>
            {preview}
          </span>
          {chat?.unread > 0 && (
            <span className="shrink-0 rounded-full bg-red-600 px-1.5 py-0.5 text-[11px] font-bold leading-none text-white">
              {chat.unread > 99 ? "99+" : chat.unread}
              <span className="sr-only"> unread</span>
            </span>
          )}
        </span>
      </span>
    </button>
  );
}
