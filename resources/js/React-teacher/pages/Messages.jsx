import React, { useCallback, useState } from "react";
import { Globe, MessageCircle } from "lucide-react";
import ChatListItem from "@/components/ChatListItem";
import ChatThread from "@/components/ChatThread";
import { chatRequest, usePolling } from "@/lib/chat";

export default function Messages() {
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

  const isPublic = !!data && selectedId === data.public.conversation_id;
  const student = data?.private.find((c) => c.conversation_id === selectedId);

  return (
    <div>
      <h1 className="mb-1 text-2xl font-bold text-gray-800">Messages</h1>
      <p className="mb-4 text-gray-500">Reply to students privately, or post in your public room.</p>

      <div className="flex h-[calc(100vh-13rem)] min-h-[26rem] overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <aside
          className={`w-full flex-col overflow-y-auto border-r border-gray-200 md:flex md:w-80 md:shrink-0 ${
            selectedId ? "hidden" : "flex"
          }`}
        >
          {error && <p role="alert" className="p-4 text-sm text-red-700">{error}</p>}
          {!data && !error && <p className="p-4 text-sm text-gray-500">Loading conversations...</p>}
          {data && (
            <>
              <ChatListItem
                name="Public room"
                icon={Globe}
                hint="Visible to every student"
                chat={data.public}
                active={isPublic}
                onClick={() => setSelectedId(data.public.conversation_id)}
              />
              <h2 className="bg-gray-50 px-4 py-2 text-xs font-semibold text-gray-600">Private chats</h2>
              {data.private.length === 0 && (
                <p className="p-4 text-sm text-gray-500">When a student messages you privately, it will show up here.</p>
              )}
              {data.private.map((c) => (
                <ChatListItem
                  key={c.conversation_id}
                  name={c.name}
                  hint="No messages"
                  chat={c}
                  active={c.conversation_id === selectedId}
                  onClick={() => setSelectedId(c.conversation_id)}
                />
              ))}
            </>
          )}
        </aside>

        {selectedId ? (
          <ChatThread
            key={selectedId}
            conversationId={selectedId}
            title={isPublic ? "Public room" : student?.name || "Student"}
            isPublic={isPublic}
            note={isPublic ? "Every student can see this. You can delete any message" : "Private. Only you and this student"}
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
