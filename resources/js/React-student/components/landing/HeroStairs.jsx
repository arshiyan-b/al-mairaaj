import React, { useEffect, useRef, useState } from "react";
import { motion, useInView, useReducedMotion } from "framer-motion";

// Stacks of books, each one taller than the last, that a graduation cap climbs.
const BOOK_W = 122;
const BOOK_H = 44;
const FLOOR = 440;
const COLORS = ["#0f766e", "#0b3b3a", "#8cc7bf", "#17948a"];
const SPINES = ["#bfe3de", "#5fa9a1", "#0b3b3a", "#d5eeea"];

const stacks = [1, 2, 3, 4].map((step, i) => ({
  x: 18 + i * (BOOK_W + 10),
  top: FLOOR - (step + 1) * BOOK_H,
  books: Array.from({ length: step + 1 }, (_, b) => ({
    y: FLOOR - (b + 1) * BOOK_H,
    // Books are never stacked perfectly straight.
    nudge: ((b * 7 + i * 5) % 3) * 5 - 5,
    tone: (b + i) % COLORS.length,
    delay: 0.15 + i * 0.14 + b * 0.07,
  })),
}));

const capX = stacks.map((s) => s.x + BOOK_W / 2);
const capY = stacks.map((s) => s.top - 24);

// One hop per stack: up and over, down onto the books, then a short rest.
const hops = { x: [capX[0]], y: [capY[0]], times: [0] };
for (let i = 1; i < stacks.length; i++) {
  hops.x.push((capX[i - 1] + capX[i]) / 2, capX[i], capX[i]);
  hops.y.push(capY[i] - 46, capY[i], capY[i]);
  hops.times.push((i - 0.65) / 3, (i - 0.3) / 3, i / 3);
}

// The first time, the cap drops in from above once the books have landed.
const dropIn = {
  x: [capX[0], ...hops.x],
  y: [-60, ...hops.y],
  times: [0, ...hops.times.map((t) => 0.16 + t * 0.84)],
};

// What gets taught on the way up.
const symbols = [
  { d: "M-30 0 q7.5 -26 15 0 t15 0 t15 0 t15 0", x: capX[0], y: 232 }, // a wave
  { d: "M0 -24 L21 -12 V12 L0 24 L-21 12 V-12 Z M0 -15 L13 -7.5 M13 7.5 L0 15 M-13 7.5 V-7.5", x: capX[1] - 8, y: 158 }, // benzene
  { d: "M-24 20 H24 L-24 -22 Z M-24 10 H-14 V20", x: capX[2] - 20, y: 84 }, // right triangle
];

export default function HeroStairs() {
  const ref = useRef(null);
  const inView = useInView(ref, { once: true, amount: 0.3 });
  const reduced = useReducedMotion();
  const [climb, setClimb] = useState(0); // bumped to climb again

  useEffect(() => {
    if (inView) setClimb(1);
  }, [inView]);

  const first = climb <= 1;
  const start = first ? 1.2 : 0.1;
  const path = first ? dropIn : hops;

  return (
    <button
      ref={ref}
      type="button"
      onClick={() => setClimb((n) => n + 1)}
      className="block w-full cursor-pointer rounded-3xl"
      aria-label="A graduation cap climbing a staircase of books. Press to watch it climb again."
    >
      <svg viewBox="0 0 560 456" className="h-auto w-full" aria-hidden="true">
        <line x1="2" x2="558" y1={FLOOR + 2} y2={FLOOR + 2} stroke="#12302f" strokeWidth="4" strokeLinecap="round" />

        {stacks.map((stack, i) =>
          stack.books.map((book, b) => (
            <motion.g
              key={`${i}-${b}`}
              initial={reduced ? false : { y: -520 }}
              animate={inView ? { y: 0 } : undefined}
              transition={{ type: "spring", stiffness: 120, damping: 15, delay: book.delay }}
            >
              <rect x={stack.x + book.nudge} y={book.y + 1} width={BOOK_W} height={BOOK_H - 2} rx="6" fill={COLORS[book.tone]} />
              <rect x={stack.x + book.nudge + 14} y={book.y + 1} width="7" height={BOOK_H - 2} fill={SPINES[book.tone]} />
              <rect x={stack.x + book.nudge + BOOK_W - 21} y={book.y + 1} width="7" height={BOOK_H - 2} fill={SPINES[book.tone]} />
              <rect x={stack.x + book.nudge + 38} y={book.y + 19} width="46" height="5" rx="2.5" fill={SPINES[book.tone]} />
            </motion.g>
          ))
        )}

        {/* Remounted on each climb, so the drawing starts over. */}
        <g key={climb} fill="none" strokeLinecap="round" strokeLinejoin="round">
          {symbols.map((symbol, i) => (
            <g key={i} transform={`translate(${symbol.x} ${symbol.y})`}>
              <motion.path
                d={symbol.d}
                stroke="#0f766e"
                strokeWidth="4"
                initial={reduced ? false : { pathLength: 0, opacity: 0 }}
                animate={climb ? { pathLength: 1, opacity: 1 } : undefined}
                transition={{ duration: 0.7, delay: start + 0.4 + i * 0.9, opacity: { duration: 0.01, delay: start + 0.4 + i * 0.9 } }}
              />
            </g>
          ))}

          <motion.g
            initial={reduced ? { x: capX[3], y: capY[3] } : { x: capX[0], y: first ? -60 : capY[0] }}
            animate={climb && !reduced ? { x: path.x, y: path.y } : undefined}
            transition={{ duration: first ? 3.2 : 2.7, delay: start, times: path.times, ease: "easeInOut" }}
          >
            <path d="M-24 -2 V12 Q0 26 24 12 V-2" fill="#c98a1b" />
            <path d="M0 -24 L46 -4 L0 16 L-46 -4 Z" fill="#f2b441" />
            <path d="M0 -4 L34 4 V20" stroke="#12302f" strokeWidth="3" />
            <circle cx="34" cy="22" r="4" fill="#12302f" />
          </motion.g>
        </g>
      </svg>
    </button>
  );
}
