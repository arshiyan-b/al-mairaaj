import React from "react";

// The staircase drawing shared by the landing, login and register pages:
// stacks of books, each one taller than the last, that a graduation cap climbs.
const BOOK_W = 122;
const BOOK_H = 44;
export const FLOOR = 440;
const COLORS = ["#0f766e", "#0b3b3a", "#8cc7bf", "#17948a"];
const SPINES = ["#bfe3de", "#5fa9a1", "#0b3b3a", "#d5eeea"];

export const stacks = [1, 2, 3, 4].map((step, i) => ({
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

export const capX = stacks.map((s) => s.x + BOOK_W / 2);
export const capY = stacks.map((s) => s.top - 24);

export function Book({ stack, book }) {
  const x = stack.x + book.nudge;

  return (
    <>
      <rect x={x} y={book.y + 1} width={BOOK_W} height={BOOK_H - 2} rx="6" fill={COLORS[book.tone]} />
      <rect x={x + 14} y={book.y + 1} width="7" height={BOOK_H - 2} fill={SPINES[book.tone]} />
      <rect x={x + BOOK_W - 21} y={book.y + 1} width="7" height={BOOK_H - 2} fill={SPINES[book.tone]} />
      <rect x={x + 38} y={book.y + 19} width="46" height="5" rx="2.5" fill={SPINES[book.tone]} />
    </>
  );
}

// Drawn around its own middle; position it with a transform.
export function Cap() {
  return (
    <>
      <path d="M-24 -2 V12 Q0 26 24 12 V-2" fill="#c98a1b" />
      <path d="M0 -24 L46 -4 L0 16 L-46 -4 Z" fill="#f2b441" />
      <path d="M0 -4 L34 4 V20" fill="none" stroke="#12302f" strokeWidth="3" strokeLinecap="round" strokeLinejoin="round" />
      <circle cx="34" cy="22" r="4" fill="#12302f" />
    </>
  );
}
