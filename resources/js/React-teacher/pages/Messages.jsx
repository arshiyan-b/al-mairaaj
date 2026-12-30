import React, { useCallback, useEffect, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { MessageCircle, Users } from "lucide-react";
import ChatListItem from "@/components/ChatListItem";
import ChatThread from "@/components/ChatThread";
import { chatRequest, usePolling } from "@/lib/chat";

// Chats grouped by batch. /teacher/messages?batch=5 opens that batch's group.
export default function Messages() {
  const [params] = useSearchParams();
  const batchParam = Number(params.get("batch")) || null;

  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [selectedId, setSelectedId] = useState(null);

  const loadList = useCallback(async () => {
    try {
      setData(await chatRequest("/conversations"));
      setError(null);
    } catch (err) {
      setError(err.message);
    }
  }, []);

  usePolling(loadList, 15000);

  const linkedChat = batchParam && data?.batches.find((b) => b.batch_id === batchParam)?.group?.conversation_id;
  useEffect(() => {
    if (linkedChat) setSelectedId(linkedChat);
  }, [linkedChat]);

  const batch = data?.batches.find(
    (b) => b.group?.conversation_id === selectedId || b.private.some((c) => c.conversation_id === selectedId),
  );
  const isGroup = !!batch && batch.group?.conversation_id === selectedId;
  const student = [...(batch?.private || []), ...(data?.older || [])].find((c) => c.conversation_id === selectedId);

  const studentRow = (c) => (
    <ChatListItem
      key={c.conversation_id}
      name={c.name}
      hint="No messages"
      chat={c}
      active={c.conversation_id === selectedId}
      onClick={() => setSelectedId(c.conversation_id)}
    />
  );

  return (
    <div>
      <h1 className="mb-1 text-2xl font-semibold text-gray-900 md:text-3xl">Messages</h1>
      <p className="mb-4 text-gray-500">Each batch has a group chat, and private chats with its students.</p>

      <div className="flex h-[calc(100vh-13rem)] min-h-[26rem] overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <aside
          className={`w-full flex-col overflow-y-auto border-r border-gray-200 md:flex md:w-80 md:shrink-0 ${
            selectedId ? "hidden" : "flex"
          }`}
        >
          {error && <p role="alert" className="p-4 text-sm text-red-700">{error}</p>}
          {!data && !error && <p className="p-4 text-sm text-gray-500">Loading conversations...</p>}
          {data?.batches.length === 0 && (
            <p className="p-4 text-sm text-gray-500">Chats appear here once you're assigned to a batch.</p>
          )}
          {data?.batches.map((b) => (
            <section key={b.batch_id}>
              <h2 className="break-words bg-gray-50 px-4 py-2 text-xs font-semibold text-gray-600">{b.title}</h2>
              <ChatListItem
                name="Batch group"
                icon={Users}
                hint="Everyone in this batch can see it"
                chat={b.group}
                active={b.group?.conversation_id === selectedId}
                onClick={() => setSelectedId(b.group.conversation_id)}
              />
              {b.private.map(studentRow)}
            </section>
          ))}
          {data?.older.length > 0 && (
            <section>
              <h2 className="bg-gray-50 px-4 py-2 text-xs font-semibold text-gray-600">Older chats (read only)</h2>
              {data.older.map(studentRow)}
            </section>
          )}
        </aside>

        {selectedId ? (
          <ChatThread
            key={selectedId}
            conversationId={selectedId}
            title={isGroup ? batch.title : student?.name || "Student"}
            isPublic={isGroup}
            note={
              isGroup
                ? "Everyone in this batch can see this. You can delete any message"
                : `Only you and this student can see this${batch ? `. ${batch.title}` : ""}`
            }
            onBack={() => setSelectedId(null)}
            onActivity={loadList}
          />
        ) : (
          <div className="hidden flex-1 flex-col items-center justify-center gap-3 bg-gray-50 p-8 text-center text-gray-500 md:flex">
            <MessageCircle className="h-10 w-10 text-gray-300" />
            <p className="text-sm">Choose a conversation to open it.</p>
          </div>
        )}
      </div>
    </div>
  );
}
