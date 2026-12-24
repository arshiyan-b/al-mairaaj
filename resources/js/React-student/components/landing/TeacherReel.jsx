import React, { useEffect, useRef } from "react";
import { motion, useInView, useReducedMotion } from "framer-motion";

// Each clip draws in the teacher's name and subject, then holds on the
// finished card. It only downloads once it is about to be seen.
function TeacherCard({ teacher, index }) {
  const video = useRef(null);
  const card = useRef(null);
  const near = useInView(card, { once: true, margin: "300px" });
  const inView = useInView(card, { once: true, amount: 0.45 });
  const reduced = useReducedMotion();

  const play = () => {
    if (reduced || !video.current) return;
    video.current.currentTime = 0;
    video.current.play().catch(() => {}); // Blocked (e.g. battery saver): the finished card stays up.
  };

  useEffect(() => {
    if (!inView) return undefined;
    const timer = setTimeout(play, index * 180);
    return () => clearTimeout(timer);
  }, [inView]); // eslint-disable-line react-hooks/exhaustive-deps

  return (
    <motion.li
      ref={card}
      className="w-[74%] shrink-0 snap-center sm:w-[42%] lg:w-auto"
      whileHover={reduced ? undefined : { y: -10 }}
      transition={{ type: "spring", stiffness: 300, damping: 22 }}
      onPointerEnter={(e) => e.pointerType === "mouse" && video.current?.ended && play()}
    >
      <video
        ref={video}
        src={near && !reduced ? teacher.clip : undefined}
        poster={near ? teacher.poster : undefined}
        width="720"
        height="900"
        muted
        playsInline
        preload="auto"
        role="img"
        aria-label={`${teacher.name}, ${teacher.subject}`}
        className="aspect-[4/5] h-auto w-full rounded-2xl border border-(--line) bg-(--mist) object-cover"
      />
    </motion.li>
  );
}

export default function TeacherReel({ teachers }) {
  return (
    <ul
      className="reel -mx-5 mt-10 flex gap-4 overflow-x-auto px-5 pb-4 pt-3 sm:-mx-8 sm:gap-6 sm:px-8 lg:mx-0 lg:grid lg:grid-cols-4 lg:overflow-visible lg:px-0"
      tabIndex={0}
      aria-label="Our teachers"
    >
      {teachers.map((teacher, index) => (
        <TeacherCard key={teacher.name} teacher={teacher} index={index} />
      ))}
    </ul>
  );
}
