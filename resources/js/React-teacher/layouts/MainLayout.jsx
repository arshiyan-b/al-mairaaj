import React, { useEffect, useState } from "react";
import { Link, NavLink, Outlet, useLocation } from "react-router-dom";
import { CalendarDays, FlaskConical, Layers, LogOut, Menu, MessageCircle, PlayCircle, UserRound, Video, Wallet, X } from "lucide-react";
import { useUnreadMessages } from "@/lib/chat";
import MeetingNow from "../components/MeetingNow";
import logo from "@/assets/logo.png";

const LINKS = [
  { to: "/teacher/dashboard", label: "My week", icon: CalendarDays },
  { to: "/teacher/batches", label: "My batches", icon: Layers, also: ["/teacher/live-class-batch/", "/teacher/live-class/"] },
  { to: "/teacher/messages", label: "Messages", icon: MessageCircle },
  { to: "/teacher/meetings", label: "Meetings", icon: Video },
  { to: "/teacher/recorded-courses", label: "Recorded courses", icon: PlayCircle },
  { to: "/teacher/simulators", label: "Simulators", icon: FlaskConical },
  { to: "/teacher/wallet", label: "Wallet", icon: Wallet },
];

function logOut() {
  const form = document.createElement("form");
  form.method = "POST";
  form.action = window.logoutRoute || "/logout";
  const token = document.createElement("input");
  token.type = "hidden";
  token.name = "_token";
  token.value = window.csrfToken || "";
  form.appendChild(token);
  document.body.appendChild(form);
  form.submit();
}

export default function MainLayout({ user }) {
  const [open, setOpen] = useState(false);
  const { pathname } = useLocation();
  const unread = useUnreadMessages();

  useEffect(() => setOpen(false), [pathname]);
  useEffect(() => {
    if (!open) return;
    const close = (e) => e.key === "Escape" && setOpen(false);
    window.addEventListener("keydown", close);
    return () => window.removeEventListener("keydown", close);
  }, [open]);

  const item = "flex items-center gap-3 rounded-lg px-3 py-2.5 text-[0.95rem] focus-visible:outline-white!";

  return (
    <div className="min-h-screen lg:pl-64">
      <a href="#main" className="sr-only z-50 rounded-lg bg-white px-4 py-2 focus:not-sr-only focus:fixed focus:left-3 focus:top-3">Skip to the page</a>

      <header className="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-gray-200 bg-white px-4 lg:hidden">
        <Link to="/teacher/dashboard"><img src={logo} alt="Al Mairaaj" className="h-auto w-40" /></Link>
        <button type="button" onClick={() => setOpen(true)} aria-expanded={open} aria-controls="menu" className="relative rounded-lg p-2 text-gray-800">
          <Menu className="h-6 w-6" />
          <span className="sr-only">Open menu{unread > 0 && `, ${unread} unread messages`}</span>
          {unread > 0 && <span className="absolute right-1 top-1 h-2.5 w-2.5 rounded-full bg-(--marigold)" />}
        </button>
      </header>

      {open && <div className="fixed inset-0 z-40 bg-(--ink)/50 lg:hidden" onClick={() => setOpen(false)} />}

      <aside
        id="menu"
        className={`fixed inset-y-0 left-0 z-50 w-64 flex-col overflow-y-auto bg-(--deep) p-4 text-white lg:flex ${open ? "flex" : "hidden"}`}
      >
        <div className="flex items-center justify-between gap-2">
          <Link to="/teacher/dashboard" className="block rounded-lg bg-white px-3 py-2.5"><img src={logo} alt="Al Mairaaj" className="h-auto w-36" /></Link>
          <button type="button" onClick={() => setOpen(false)} aria-label="Close menu" className="rounded-lg p-2 lg:hidden"><X className="h-5 w-5" /></button>
        </div>

        <nav aria-label="Teacher portal" className="mt-6 flex-1 space-y-1">
          {LINKS.map(({ to, label, icon: Icon, also = [] }) => (
            <NavLink
              key={to}
              to={to}
              className={({ isActive }) =>
                `${item} ${isActive || also.some((path) => pathname.startsWith(path)) ? "bg-white font-medium text-(--deep)" : "text-white/85 hover:bg-white/10 hover:text-white"}`
              }
            >
              <Icon className="h-5 w-5 flex-shrink-0" />
              <span className="flex-1">{label}</span>
              {to === "/teacher/messages" && unread > 0 && (
                <span className="rounded-full bg-(--marigold) px-2 text-xs font-semibold leading-5 text-(--ink)">
                  {unread > 99 ? "99+" : unread}<span className="sr-only"> unread</span>
                </span>
              )}
            </NavLink>
          ))}
        </nav>

        <div className="mt-6 space-y-1 border-t border-white/15 pt-4">
          <NavLink to="/teacher/profile" className={({ isActive }) => `${item} ${isActive ? "bg-white font-medium text-(--deep)" : "text-white/85 hover:bg-white/10 hover:text-white"}`}>
            <UserRound className="h-5 w-5 flex-shrink-0" />
            <span className="min-w-0 break-words">{user?.name || "My profile"}</span>
          </NavLink>
          <button type="button" onClick={logOut} className={`${item} w-full text-left text-white/85 hover:bg-white/10 hover:text-white`}>
            <LogOut className="h-5 w-5" /> Log out
          </button>
        </div>
      </aside>

      <main id="main" className="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-10 lg:py-10">
        {pathname !== "/teacher/meetings" && <MeetingNow />}
        <Outlet />
      </main>
    </div>
  );
}
