import React, { useEffect } from "react";
import { MotionConfig, motion } from "framer-motion";
import "@fontsource-variable/lexend";
import "../landing/landing.css";
import ClimbScene from "../landing/ClimbScene";
import logo from "../../assets/logo_text.svg";

// Shared frame of the login and register pages. Wide screens get the
// staircase beside the form; small ones keep it in the sticky header, so
// progress stays in sight while filling in a long form.
export default function AuthLayout({ pageTitle, aside, note, scene, children }) {
  useEffect(() => {
    // Moving between these pages doesn't reload, so the tab title is ours to update.
    document.title = `${pageTitle} | Al Mairaaj`;
  }, [pageTitle]);

  return (
    <MotionConfig reducedMotion="user">
      <div className="landing min-h-dvh lg:grid lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
        <header className="sticky top-0 z-30 flex h-[4.5rem] items-center justify-between border-b border-(--line) bg-(--mist) px-5 sm:px-8 lg:hidden">
          <a href="/">
            <img src={logo} alt="Al Mairaaj home" className="h-auto w-32 sm:w-40" />
          </a>
          <ClimbScene {...scene} className="h-14 w-auto" />
        </header>

        <aside className="sticky top-0 hidden h-dvh flex-col justify-between gap-8 overflow-hidden bg-(--mist) p-10 lg:flex xl:p-14">
          <a href="/" className="self-start">
            <img src={logo} alt="Al Mairaaj home" className="h-auto w-44" />
          </a>
          <ClimbScene {...scene} className="mx-auto min-h-0 w-full max-w-xl flex-1" />
          <div>
            <p className="max-w-md text-3xl font-semibold leading-tight tracking-tight xl:text-4xl">{aside}</p>
            <p className="mt-3 min-h-[1.6em] text-(--muted)" aria-live="polite">{note}</p>
          </div>
        </aside>

        <main className="flex items-center justify-center px-5 py-8 sm:px-8 sm:py-12">
          <motion.div
            className="w-full max-w-xl"
            initial={{ opacity: 0, y: 24 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.45, ease: "easeOut" }}
          >
            {children}
          </motion.div>
        </main>
      </div>
    </MotionConfig>
  );
}
