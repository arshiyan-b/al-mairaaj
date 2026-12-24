import React, { useRef } from "react";
import { motion, useScroll, useSpring, useTransform } from "framer-motion";

// Each step sits higher than the last on wide screens, and the marigold line
// climbs them as you scroll. On phones the same line runs down the side.
const RISE = ["lg:mt-48", "lg:mt-32", "lg:mt-16", "lg:mt-0"];

function Step({ step, index, total, progress }) {
  const from = index / total;
  const to = (index + 1) / total;
  const fill = useTransform(progress, [from, to], [0, 1]);
  const riser = useTransform(progress, [from - 0.04, from], [0, 1]);
  const badge = useTransform(progress, [from, from + 0.08], ["#1d5654", "#f2b441"]);
  const icon = useTransform(progress, [from, from + 0.08], ["#ffffff", "#0b3b3a"]);

  return (
    <li className={`relative pb-10 pl-16 last:pb-0 lg:pb-0 lg:pl-0 ${RISE[index]}`}>
      <span className="absolute bottom-0 left-[21px] top-0 w-[6px] bg-[#1d5654] lg:inset-x-0 lg:bottom-auto lg:h-[6px] lg:w-auto">
        <motion.span className="absolute inset-0 origin-top bg-(--marigold) lg:hidden" style={{ scaleY: fill }} />
        <motion.span className="absolute inset-0 hidden origin-left bg-(--marigold) lg:block" style={{ scaleX: fill }} />
      </span>
      {/* The riser that joins this step to the lower one before it. */}
      {index > 0 && (
        <span className="absolute left-0 top-0 hidden h-[70px] w-[6px] bg-[#1d5654] lg:block">
          <motion.span className="absolute inset-0 origin-bottom bg-(--marigold)" style={{ scaleY: riser }} />
        </span>
      )}

      <motion.span
        className="absolute left-0 top-0 grid h-12 w-12 place-items-center rounded-full lg:relative lg:ml-6 lg:mt-10"
        style={{ backgroundColor: badge, color: icon }}
      >
        <step.icon className="h-5 w-5" aria-hidden="true" />
      </motion.span>
      <div className="pt-2.5 lg:px-6 lg:pt-5">
        <h3 className="text-xl font-semibold text-white">
          {index + 1}. {step.title}
        </h3>
        <p className="mt-2 max-w-md text-[0.95rem] text-[#b9d6d2]">{step.desc}</p>
      </div>
    </li>
  );
}

export default function LearningSteps({ steps }) {
  const ref = useRef(null);
  const { scrollYProgress } = useScroll({ target: ref, offset: ["start 75%", "end 60%"] });
  const progress = useSpring(scrollYProgress, { stiffness: 120, damping: 28 });

  return (
    <ol ref={ref} className="relative mt-12 grid lg:mt-4 lg:grid-cols-4">
      {steps.map((step, index) => (
        <Step key={step.title} step={step} index={index} total={steps.length} progress={progress} />
      ))}
    </ol>
  );
}
