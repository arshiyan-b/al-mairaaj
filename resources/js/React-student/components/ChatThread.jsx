import React, { useCallback, useEffect, useLayoutEffect, useRef, useState } from "react";
import { ArrowLeft, Globe, Loader2, Lock, Send, Trash2 } from "lucide-react";
import { CHAT_READ_EVENT, chatRequest, formatChatDay, usePolling } from "@/lib/chat";

const MAX_LENGTH = 2000;

// One open conversation. Give it `key={conversationId}` so switching chats
// starts fresh.
export default function ChatThread({ conversationId, title, isPublic, note, onBack, onActivity }) {
  const [messages, setMessages] = useState(null);
  const [hasMore, setHasMore] = useState(false);
  const [loadingOlder, setLoadingOlder] = useState(false);
  const [draft, setDraft] = useState("");
  const [sending, setSending] = useState(false);
  const [error, setError] = useState(null);
  const [canSend, setCanSend] = useState(true);

  const listRef = useRef(null);
  const stickToBottom = useRef(true);
  const keepOffset = useRef(null);
  const loadedOlder = useRef(false);
  const changes = useRef(0); // bumped on send/delete, so a poll already in flight can't undo it

  const load = useCallback(async () => {
    const version = changes.current;
    try {
      const page = await chatRequest(`/conversations/${conversationId}/messages`);
      if (version !== changes.current) return;

      const firstId = page.messages[0]?.id ?? Infinity;
      setMessages((prev) =>
        page.has_more ? [...(prev || []).filter((m) => m.id < firstId), ...page.messages] : page.messages
      );
      if (!loadedOlder.current) setHasMore(page.has_more);
      setCanSend(page.can_send);
      setError(null);
    } catch (err) {
      setError(err.message);
    }
  }, [conversationId]);

  usePolling(load, 4000);

  // Refresh the sidebar (unread counts, previews) when something new arrives.
  const lastId = messages?.length ? messages[messages.length - 1].id : null;
  useEffect(() => {
    if (!messages) return;
    onActivity?.();
    window.dispatchEvent(new Event(CHAT_READ_EVENT));
  }, [lastId, messages === null]); // eslint-disable-line react-hooks/exhaustive-deps

  useLayoutEffect(() => {
    const list = listRef.current;
    if (!list) return;
    if (keepOffset.current !== null) {
      list.scrollTop = list.scrollHeight - keepOffset.current;
      keepOffset.current = null;
    } else if (stickToBottom.current) {
      list.scrollTop = list.scrollHeight;
    }
  }, [messages]);

  const handleScroll = () => {
    const list = listRef.current;
    stickToBottom.current = list.scrollHeight - list.scrollTop - list.clientHeight < 80;
  };

  const loadOlder = async () => {
    if (loadingOlder || !messages?.length) return;
    setLoadingOlder(true);
    try {
      const page = await chatRequest(`/conversations/${conversationId}/messages?before=${messages[0].id}`);
      const list = listRef.current;
      keepOffset.current = list.scrollHeight - list.scrollTop;
      loadedOlder.current = true;
      setHasMore(page.has_more);
      setMessages((prev) => [...page.messages, ...prev]);
    } catch (err) {
      setError(err.message);
    } finally {
      setLoadingOlder(false);
    }
  };

  const send = async (e) => {
    e?.preventDefault();
    const body = draft.trim();
    if (!body || sending) return;

    setSending(true);
    setError(null);
    try {
      const { message } = await chatRequest(`/conversations/${conversationId}/messages`, {
        method: "POST",
        body: { body },
      });
      changes.current += 1;
      stickToBottom.current = true;
      setMessages((prev) => [...(prev || []).filter((m) => m.id !== message.id), message]);
      setDraft("");
    } catch (err) {
      setError(err.message);
    } finally {
      setSending(false);
    }
  };

  const remove = async (message) => {
    if (!window.confirm("Delete this message for everyone?")) return;
    try {
      await chatRequest(`/messages/${message.id}`, { method: "DELETE" });
      changes.current += 1;
      setMessages((prev) => prev.filter((m) => m.id !== message.id));
      onActivity?.();
    } catch (err) {
      setError(err.message);
    }
  };

  return (
    <section className="flex h-full min-w-0 flex-1 flex-col bg-white" aria-label={`Chat: ${title}`}>
      <header className="flex items-center gap-3 border-b border-gray-200 px-4 py-3">
        {onBack && (
          <button
            type="button"
            onClick={onBack}
            className="rounded-lg p-2 text-gray-600 hover:bg-gray-100 md:hidden"
            aria-label="Back to conversations"
          >
            <ArrowLeft className="h-5 w-5" />
          </button>
        )}
        <div className="min-w-0">
          <h2 className="truncate font-semibold text-gray-900">{title}</h2>
          <p className="flex items-center gap-1.5 text-xs text-gray-500">
            {isPublic ? <Globe className="h-3.5 w-3.5 shrink-0" /> : <Lock className="h-3.5 w-3.5 shrink-0" />}
            <span>{note}</span>
          </p>
        </div>
      </header>

      <div ref={listRef} onScroll={handleScroll} className="flex-1 overflow-y-auto bg-gray-50 px-4 py-4">
        {messages === null && !error && (
          <div className="flex justify-center py-10 text-gray-400">
            <Loader2 className="h-6 w-6 animate-spin" aria-label="Loading messages" />
          </div>
        )}

        {hasMore && (
          <div className="mb-4 text-center">
            <button
              type="button"
              onClick={loadOlder}
              disabled={loadingOlder}
              className="rounded-full border border-gray-300 bg-white px-4 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-100 disabled:opacity-60"
            >
              {loadingOlder ? "Loading..." : "Load earlier messages"}
            </button>
          </div>
        )}

        {messages?.length === 0 && (
          <p className="py-10 text-center text-sm text-gray-500">
            No messages yet. {isPublic ? "Start the discussion below." : "Say hello below."}
          </p>
        )}

        {messages?.map((message, index) => {
          const day = formatChatDay(message.sent_at);
          const newDay = index === 0 || formatChatDay(messages[index - 1].sent_at) !== day;

          return (
            <React.Fragment key={message.id}>
              {newDay && <div className="my-3 text-center text-xs font-medium text-gray-500">{day}</div>}
              <div className={`group mb-2 flex items-end gap-1 ${message.is_mine ? "justify-end" : "justify-start"}`}>
                {message.is_mine && message.can_delete && (
                  <DeleteButton onClick={() => remove(message)} />
                )}
                <div
                  className={`max-w-[80%] rounded-2xl px-3.5 py-2 text-sm sm:max-w-[70%] ${
                    message.is_mine
                      ? "rounded-br-sm bg-teal-700 text-white"
                      : "rounded-bl-sm border border-gray-200 bg-white text-gray-900"
                  }`}
                >
                  {isPublic && !message.is_mine && (
                    <p className="mb-0.5 flex items-center gap-1.5 text-xs font-semibold text-teal-800">
                      {message.sender}
                      {message.is_teacher && (
                        <span className="rounded bg-teal-100 px-1.5 py-px text-[10px] text-teal-800">Teacher</span>
                      )}
                    </p>
                  )}
                  <p className="whitespace-pre-wrap break-words">{message.body}</p>
                  <p className={`mt-0.5 text-right text-[11px] ${message.is_mine ? "text-teal-100" : "text-gray-500"}`}>
                    {new Date(message.sent_at).toLocaleTimeString([], { hour: "numeric", minute: "2-digit" })}
                  </p>
                </div>
                {!message.is_mine && message.can_delete && <DeleteButton onClick={() => remove(message)} />}
              </div>
            </React.Fragment>
          );
        })}
      </div>

      {error && (
        <p role="alert" className="border-t border-red-200 bg-red-50 px-4 py-2 text-sm text-red-700">
          {error}
        </p>
      )}

      {!canSend && (
        <p className="border-t border-gray-200 bg-gray-50 px-4 py-3 text-center text-sm text-gray-600">
          This chat can only be read now.
        </p>
      )}

      {canSend && <form onSubmit={send} className="flex items-end gap-2 border-t border-gray-200 p-3">
        <textarea
          value={draft}
          onChange={(e) => setDraft(e.target.value)}
          onKeyDown={(e) => {
            if (e.key === "Enter" && !e.shiftKey && !e.nativeEvent.isComposing) send(e);
          }}
          rows={Math.min(5, draft.split("\n").length)}
          maxLength={MAX_LENGTH}
          placeholder="Type a message..."
          aria-label="Message"
          className="min-w-0 flex-1 resize-none rounded-xl border border-gray-300 px-3.5 py-2.5 text-sm outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-200"
        />
        <button
          type="submit"
          disabled={!draft.trim() || sending}
          className="flex h-[42px] w-[42px] shrink-0 items-center justify-center rounded-xl bg-teal-700 text-white hover:bg-teal-800 disabled:cursor-not-allowed disabled:opacity-50"
          aria-label="Send message"
        >
          {sending ? <Loader2 className="h-5 w-5 animate-spin" /> : <Send className="h-5 w-5" />}
        </button>
      </form>}
    </section>
  );
}

function DeleteButton({ onClick }) {
  return (
    <button
      type="button"
      onClick={onClick}
      className="rounded p-1.5 text-gray-400 hover:bg-gray-200 hover:text-red-600 focus:opacity-100 md:opacity-0 md:group-hover:opacity-100"
      aria-label="Delete message"
    >
      <Trash2 className="h-4 w-4" />
    </button>
  );
}
