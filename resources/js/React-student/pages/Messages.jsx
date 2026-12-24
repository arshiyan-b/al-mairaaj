import React, { useCallback, useEffect, useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";
import { Globe, Lock, MessageCircle, Search } from "lucide-react";
import ChatListItem from "../components/ChatListItem";
import ChatThread from "../components/ChatThread";
import { chatRequest, usePolling } from "../lib/chat";

const TABS = [
  { type: "private", label: "Private", icon: Lock, blurb: "Only you and the teacher can see these messages." },
  { type: "public", label: "Public", icon: Globe, blurb: "Every student can read and join these discussions." },
];

// The open chat lives in the URL (?teacher=5&type=private), so other pages
// can link straight to one and the browser's back button works.
export default function Messages() {
  const [params, setParams] = useSearchParams();
  const type = params.get("type") === "public" ? "public" : "private";
  const teacherId = Number(params.get("teacher")) || null;

  const [teachers, setTeachers] = useState(null);
  const [error, setError] = useState(null);
  const [search, setSearch] = useState("");
  const [conversation, setConversation] = useState(null);

  const loadList = useCallback(async () => {
    try {
      const data = await chatRequest("/conversations");
      setTeachers(data.teachers);
      setError(null);
    } catch (err) {
      setError(err.message);
    }
  }, []);

  usePolling(loadList, 15000);

  useEffect(() => {
    setConversation(null);
    if (!teacherId) return undefined;

    let cancelled = false;
    chatRequest("/conversations", { method: "POST", body: { teacher_id: teacherId, type } })
      .then((data) => !cancelled && setConversation(data.conversation_id))
      .catch((err) => !cancelled && setError(err.message));

    return () => {
      cancelled = true;
    };
  }, [teacherId, type]);

  const visible = useMemo(() => {
    const term = search.trim().toLowerCase();
    return (teachers || [])
      .filter((t) => !term || [t.name, ...t.subjects].some((text) => text.toLowerCase().includes(term)))
      .sort((a, b) => (b[type]?.last_message_at || "").localeCompare(a[type]?.last_message_at || ""));
  }, [teachers, search, type]);

  const teacher = teachers?.find((t) => t.teacher_id === teacherId);
  const tab = TABS.find((t) => t.type === type);
  const unreadIn = (kind) => (teachers || []).reduce((sum, t) => sum + (t[kind]?.unread || 0), 0);

  return (
    <div className="w-[min(78rem,calc(100vw-3rem))]">
      <h1 className="mb-1 text-2xl font-bold text-gray-900">Messages</h1>
      <p className="mb-4 text-sm text-gray-600">Ask your teachers a question, in private or with everyone.</p>

      <div className="flex h-[calc(100vh-15rem)] min-h-[26rem] overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm">
        <aside
          className={`w-full flex-col border-r border-gray-200 md:flex md:w-80 md:shrink-0 ${teacherId ? "hidden" : "flex"}`}
        >
          <div className="space-y-3 border-b border-gray-200 p-3">
            <div className="grid grid-cols-2 gap-1 rounded-xl bg-gray-100 p-1" role="tablist" aria-label="Chat type">
              {TABS.map(({ type: value, label, icon: Icon }) => (
                <button
                  key={value}
                  type="button"
                  role="tab"
                  aria-selected={type === value}
                  onClick={() => setParams({ type: value })}
                  className={`flex items-center justify-center gap-1.5 rounded-lg py-2 text-sm font-medium ${
                    type === value ? "bg-white text-teal-800 shadow-sm" : "text-gray-600 hover:text-gray-900"
                  }`}
                >
                  <Icon className="h-4 w-4" /> {label}
                  {unreadIn(value) > 0 && <span className="h-2 w-2 rounded-full bg-red-600" aria-label="unread" />}
                </button>
              ))}
            </div>
            <p className="text-xs text-gray-600">{tab.blurb}</p>
            <div className="relative">
              <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
              <input
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search teacher or subject"
                aria-label="Search teacher or subject"
                className="w-full rounded-lg border border-gray-300 py-2 pl-9 pr-3 text-sm outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-200"
              />
            </div>
          </div>

          <div className="flex-1 overflow-y-auto">
            {error && <p role="alert" className="p-4 text-sm text-red-700">{error}</p>}
            {!teachers && !error && <p className="p-4 text-sm text-gray-500">Loading teachers...</p>}
            {teachers && visible.length === 0 && (
              <p className="p-4 text-sm text-gray-500">
                {search ? "No teacher matches your search." : "No teachers are available to chat yet."}
              </p>
            )}
            {visible.map((t) => (
              <ChatListItem
                key={t.teacher_id}
                name={t.name}
                pictureUrl={t.picture_url}
                hint={t.subjects.join(", ") || "Start a conversation"}
                chat={t[type]}
                active={t.teacher_id === teacherId}
                onClick={() => setParams({ type, teacher: String(t.teacher_id) })}
              />
            ))}
          </div>
        </aside>

        {teacherId && conversation ? (
          <ChatThread
            key={conversation}
            conversationId={conversation}
            title={teacher?.name || "Teacher"}
            isPublic={type === "public"}
            note={type === "public" ? "Public room. Every student can see this" : "Private. Only you and the teacher"}
            onBack={() => setParams({ type })}
            onActivity={loadList}
          />
        ) : (
          <div
            className={`flex-1 flex-col items-center justify-center gap-3 bg-gray-50 p-8 text-center text-gray-500 md:flex ${
              teacherId ? "flex" : "hidden"
            }`}
          >
            <MessageCircle className="h-10 w-10 text-gray-300" />
            <p className="text-sm">{teacherId ? (error || "Opening chat...") : "Choose a teacher to start chatting."}</p>
          </div>
        )}
      </div>
    </div>
  );
}
