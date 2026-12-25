import React, { useCallback, useEffect, useState } from "react";
import { Lock, Users } from "lucide-react";
import ChatThread from "./ChatThread";
import { chatRequest, usePolling } from "@/lib/chat";

// A batch's messages: the group chat with everyone in it, and the student's
// private chat with its teacher.
export default function BatchChat({ batchId, onUnread }) {
  const [type, setType] = useState("public");
  const [batch, setBatch] = useState(null);
  const [conversation, setConversation] = useState(null);
  const [error, setError] = useState(null);

  const loadList = useCallback(async () => {
    try {
      const { batches } = await chatRequest("/conversations");
      const mine = batches.find((b) => b.batch_id === batchId);
      setBatch(mine);
      onUnread?.((mine?.group?.unread || 0) + (mine?.private?.unread || 0));
    } catch {
      // The open chat reports its own errors; tabs just keep their last counts.
    }
  }, [batchId, onUnread]);

  usePolling(loadList, 15000);

  useEffect(() => {
    let cancelled = false;
    setConversation(null);
    setError(null);
    chatRequest("/conversations", { method: "POST", body: { batch_id: batchId, type } })
      .then((data) => !cancelled && setConversation(data.conversation_id))
      .catch((err) => !cancelled && setError(err.message));
    return () => {
      cancelled = true;
    };
  }, [batchId, type]);

  const teacher = batch?.teacher || "your teacher";
  const tabs = [
    { value: "public", label: "Batch group", icon: Users, unread: batch?.group?.unread },
    { value: "private", label: "Teacher only", icon: Lock, unread: batch?.private?.unread },
  ];

  return (
    <div className="flex h-[min(38rem,calc(100dvh-9rem))] min-h-[24rem] flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
      <div className="grid grid-cols-2 gap-1 border-b border-gray-200 bg-gray-100 p-1.5" role="tablist" aria-label="Who to message">
        {tabs.map(({ value, label, icon: Icon, unread }) => (
          <button
            key={value}
            type="button"
            role="tab"
            aria-selected={type === value}
            onClick={() => setType(value)}
            className={`flex items-center justify-center gap-1.5 rounded-lg py-2 text-sm font-medium ${
              type === value ? "bg-white text-teal-800 shadow-sm" : "text-gray-600 hover:text-gray-900"
            }`}
          >
            <Icon className="h-4 w-4" /> {label}
            {unread > 0 && type !== value && (
              <span className="rounded-full bg-red-600 px-1.5 text-[11px] font-bold text-white">
                {unread > 99 ? "99+" : unread}
                <span className="sr-only"> unread</span>
              </span>
            )}
          </button>
        ))}
      </div>

      <div className="min-h-0 flex-1">
        {conversation ? (
          <ChatThread
            key={conversation}
            conversationId={conversation}
            title={type === "public" ? batch?.title || "Batch group" : teacher}
            isPublic={type === "public"}
            note={type === "public" ? `Everyone in this batch and ${teacher} can see this` : `Only you and ${teacher} can see this`}
            onActivity={loadList}
          />
        ) : (
          <p className={`p-6 text-center text-sm ${error ? "text-red-700" : "text-gray-500"}`} role={error ? "alert" : undefined}>
            {error || "Opening chat..."}
          </p>
        )}
      </div>
    </div>
  );
}
