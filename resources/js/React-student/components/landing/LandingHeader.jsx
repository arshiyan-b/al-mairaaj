import React, { useEffect, useState } from "react";
import { AnimatePresence, motion, useScroll } from "framer-motion";
import { Menu, X } from "lucide-react";
import logoTextImg from "../../assets/logo_text.svg";

const links = [
  { label: "Why Al Mairaaj", id: "why-al-mairaaj" },
  { label: "Learning model", id: "learning-model" },
  { label: "Teachers", id: "teachers" },
  { label: "About", id: "about" },
];

export default function LandingHeader() {
  const [open, setOpen] = useState(false);
  const { scrollYProgress } = useScroll();

  useEffect(() => {
    if (!open) return undefined;
    const close = (e) => e.key === "Escape" && setOpen(false);
    const wide = window.matchMedia("(min-width: 1024px)");
    const closeWide = () => setOpen(false);
    document.addEventListener("keydown", close);
    wide.addEventListener("change", closeWide);
    document.body.style.overflow = "hidden";

    return () => {
      document.removeEventListener("keydown", close);
      wide.removeEventListener("change", closeWide);
      document.body.style.overflow = "";
    };
  }, [open]);

  const goTo = (id) => {
    setOpen(false);
    const calm = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    // The open menu locks scrolling, so let it close first.
    setTimeout(() => document.getElementById(id)?.scrollIntoView({ behavior: calm ? "auto" : "smooth" }), 50);
  };

  return (
    <header className="fixed inset-x-0 top-0 z-50 border-b border-(--line) bg-white">
      <nav className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-5 sm:px-8" aria-label="Main">
        <a href="/" className="shrink-0">
          <img src={logoTextImg} alt="Al Mairaaj" className="h-auto w-32 sm:w-40" />
        </a>

        <ul className="hidden items-center gap-8 lg:flex">
          {links.map((link) => (
            <li key={link.id}>
              <button type="button" onClick={() => goTo(link.id)} className="cursor-pointer py-2 text-[0.95rem] text-(--ink) hover:text-(--teal)">
                {link.label}
              </button>
            </li>
          ))}
        </ul>

        <div className="flex items-center gap-1 sm:gap-3">
          <a href="/login" className="hidden px-3 py-2.5 text-[0.95rem] font-medium hover:text-(--teal) sm:block">
            Log in
          </a>
          <a href="/register" className="rounded-xl bg-(--teal) px-4 py-2.5 text-[0.95rem] font-medium text-white hover:bg-(--deep)">
            Sign up
          </a>
          <button
            type="button"
            onClick={() => setOpen((o) => !o)}
            className="-mr-2 grid h-11 w-11 cursor-pointer place-items-center rounded-xl lg:hidden"
            aria-expanded={open}
            aria-controls="landing-menu"
            aria-label={open ? "Close menu" : "Open menu"}
          >
            {open ? <X className="h-6 w-6" /> : <Menu className="h-6 w-6" />}
          </button>
        </div>
      </nav>

      {/* How far down the page you are */}
      <motion.div className="absolute inset-x-0 -bottom-[3px] h-[3px] origin-left bg-(--marigold)" style={{ scaleX: scrollYProgress }} />

      <AnimatePresence>
        {open && (
          <motion.div
            id="landing-menu"
            className="absolute inset-x-0 top-full h-[calc(100dvh-4rem)] overflow-y-auto bg-white px-5 pt-4 sm:px-8 lg:hidden"
            initial={{ opacity: 0, y: -12 }}
            animate={{ opacity: 1, y: 0 }}
            exit={{ opacity: 0, y: -12 }}
            transition={{ duration: 0.2 }}
          >
            <ul>
              {links.map((link, i) => (
                <motion.li
                  key={link.id}
                  className="border-b border-(--line)"
                  initial={{ opacity: 0, x: -16 }}
                  animate={{ opacity: 1, x: 0 }}
                  transition={{ delay: 0.05 + i * 0.05 }}
                >
                  <button type="button" onClick={() => goTo(link.id)} className="w-full cursor-pointer py-4 text-left text-xl font-medium">
                    {link.label}
                  </button>
                </motion.li>
              ))}
            </ul>
            <a href="/login" className="mt-6 block rounded-xl border-2 border-(--teal) py-3 text-center font-medium text-(--teal) sm:hidden">
              Log in
            </a>
          </motion.div>
        )}
      </AnimatePresence>
    </header>
  );
}
