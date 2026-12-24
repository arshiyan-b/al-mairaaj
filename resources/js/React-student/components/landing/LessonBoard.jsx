import React, { useEffect, useRef, useState } from "react";
import { AnimatePresence, motion, useInView, useReducedMotion } from "framer-motion";

// A whiteboard that keeps sketching from lessons we teach.
const lessons = [
  {
    caption: "Physics: one wavelength",
    base: ["M30 100 H370"],
    draw: ["M40 100 q40 -110 80 0 t80 0 t80 0 t80 0", "M80 172 H240", "M80 164 V180 M240 164 V180"],
    text: { x: 160, y: 204, value: "λ" },
  },
  {
    caption: "Chemistry: phenol",
    base: [],
    draw: [
      "M190 35 L255 72 V148 L190 185 L125 148 V72 Z",
      "M190 56 L237 83 M237 137 L190 164 M143 137 V83",
      "M255 72 L300 46",
    ],
    text: { x: 324, y: 48, value: "OH" },
  },
  {
    caption: "Mathematics: a tangent to a curve",
    base: ["M60 20 V200 H360"],
    // The curve is a quadratic Bezier; at its midpoint (207.5, 176.25) the
    // slope is that of the chord between its ends, which gives the tangent.
    draw: ["M85 45 Q207.5 310 330 40", "M110 178.2 L330 173.75"],
    text: { x: 316, y: 158, value: "dy/dx" },
  },
];

export default function LessonBoard() {
  const ref = useRef(null);
  const inView = useInView(ref, { amount: 0.4 });
  const reduced = useReducedMotion();
  const [index, setIndex] = useState(0);
  const lesson = lessons[index];

  useEffect(() => {
    if (!inView || reduced) return undefined;
    const timer = setInterval(() => setIndex((i) => (i + 1) % lessons.length), 4500);
    return () => clearInterval(timer);
  }, [inView, reduced]);

  return (
    <div ref={ref} className="overflow-hidden rounded-2xl bg-white p-4 text-(--ink)" aria-hidden="true">
      <AnimatePresence mode="wait">
        <motion.div
          key={index}
          initial={reduced ? false : { opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0 }}
          transition={{ duration: 0.25 }}
        >
          <svg viewBox="0 0 400 220" className="h-auto w-full" fill="none" strokeLinecap="round" strokeLinejoin="round">
            {lesson.base.map((d) => (
              <path key={d} d={d} stroke="#cfe0dd" strokeWidth="3" />
            ))}
            {lesson.draw.map((d, i) => (
              <motion.path
                key={d}
                d={d}
                stroke={i === 1 ? "#d99a22" : "#0f766e"}
                strokeWidth="4.5"
                initial={reduced ? false : { pathLength: 0, opacity: 0 }}
                animate={inView || reduced ? { pathLength: 1, opacity: 1 } : undefined}
                transition={{
                  duration: i === 0 ? 1.3 : 0.6,
                  delay: i === 0 ? 0.1 : 1 + i * 0.4,
                  ease: "easeInOut",
                  opacity: { duration: 0.01, delay: i === 0 ? 0.1 : 1 + i * 0.4 },
                }}
              />
            ))}
            <motion.text
              x={lesson.text.x}
              y={lesson.text.y}
              textAnchor="middle"
              fontSize="22"
              fontWeight="500"
              fill="#12302f"
              initial={reduced ? false : { opacity: 0 }}
              animate={inView || reduced ? { opacity: 1 } : undefined}
              transition={{ delay: 2.2, duration: 0.4 }}
            >
              {lesson.text.value}
            </motion.text>
          </svg>
          <p className="mt-2 text-center text-sm text-(--muted)">{lesson.caption}</p>
        </motion.div>
      </AnimatePresence>
    </div>
  );
}
