import React, { useEffect, useRef } from "react";
import { AnimatePresence, motion, useAnimationControls } from "framer-motion";
import { Book, Cap, FLOOR, capX, capY, stacks } from "./stairs";

// The staircase as a progress marker: the cap stands on step `level` (0 is
// the ground). With `build`, each stack only appears once it is reached.
// Bump `stumble` to make the cap wobble, e.g. after a wrong password.
export default function ClimbScene({ level, build = false, stumble = 0, className = "" }) {
  const controls = useAnimationControls();
  const wobble = useAnimationControls();
  const at = useRef(null);

  useEffect(() => {
    const step = Math.max(level - 1, 0);
    const x = capX[step];
    const y = level === 0 ? FLOOR - 24 : capY[step];
    const from = at.current;
    at.current = { x, y };

    if (!from) {
      controls.start({ x, y: [-60, y], transition: { duration: 0.6, delay: 0.3, ease: "easeIn" } });
    } else if (from.x !== x || from.y !== y) {
      controls.start({
        x,
        y: [from.y, Math.min(from.y, y) - 60, y],
        transition: { duration: 0.6, ease: "easeInOut" },
      });
    }
  }, [level, controls]);

  useEffect(() => {
    if (stumble) wobble.start({ rotate: [0, -16, 13, -9, 5, 0], transition: { duration: 0.6 } });
  }, [stumble, wobble]);

  return (
    <svg viewBox="0 0 560 456" className={className} aria-hidden="true">
      <line x1="2" x2="558" y1={FLOOR + 2} y2={FLOOR + 2} stroke="#12302f" strokeWidth="4" strokeLinecap="round" />

      {stacks.map((stack, i) => {
        const height = FLOOR - stack.top;

        return (
          <g key={i}>
            {build && (
              <rect
                x={stack.x}
                y={stack.top + 2}
                width="122"
                height={height - 4}
                rx="8"
                fill="none"
                stroke="#a9c9c4"
                strokeWidth="3"
                strokeDasharray="9 9"
              />
            )}
            <AnimatePresence>
              {(!build || level > i) &&
                stack.books.map((book, b) => (
                  <motion.g
                    key={b}
                    initial={{ y: build ? 50 : -500, opacity: 0 }}
                    animate={{ y: 0, opacity: 1 }}
                    exit={{ y: 50, opacity: 0, transition: { duration: 0.15 } }}
                    transition={{ type: "spring", stiffness: 170, damping: 18, delay: build ? b * 0.05 : book.delay * 0.5 }}
                  >
                    <Book stack={stack} book={book} />
                  </motion.g>
                ))}
            </AnimatePresence>
          </g>
        );
      })}

      <motion.g initial={{ x: capX[0], y: -60 }} animate={controls}>
        <motion.g animate={wobble}>
          <Cap />
        </motion.g>
      </motion.g>
    </svg>
  );
}
