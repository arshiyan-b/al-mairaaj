import React from "react";
import { MotionConfig, motion } from "framer-motion";
import { BookOpen, Camera, Compass, FlaskConical, House, Settings2, Users } from "lucide-react";
import "@fontsource-variable/lexend";
import "../components/landing/landing.css";
import HeroStairs from "../components/landing/HeroStairs";
import LandingHeader from "../components/landing/LandingHeader";
import LearningSteps from "../components/landing/LearningSteps";
import LessonBoard from "../components/landing/LessonBoard";
import TeacherReel from "../components/landing/TeacherReel";
import logoTextImg from "../assets/logo_text.svg";

import kanwerClip from "../assets/teachers/kanwer-noomani.mp4";
import kanwerPoster from "../assets/teachers/kanwer-noomani.webp";
import ammarClip from "../assets/teachers/ammar-sami.mp4";
import ammarPoster from "../assets/teachers/ammar-sami.webp";
import umerClip from "../assets/teachers/umer-hanif.mp4";
import umerPoster from "../assets/teachers/umer-hanif.webp";
import muntahaClip from "../assets/teachers/muntaha-tariq.mp4";
import muntahaPoster from "../assets/teachers/muntaha-tariq.webp";

const comingSoon = [
  { icon: Users, title: "1:1 guidance", desc: "Live one-on-one classes with subject experts, focused on your areas of improvement." },
  { icon: Camera, title: "Recorded lectures", desc: "Concise lessons for each subtopic in the syllabus. Pay per minute, only for the videos you watch." },
  { icon: House, title: "Home schooling", desc: "Level-based learning through our portal, tailored to your homeschooling journey." },
  { icon: Settings2, title: "EdTech tools", desc: "State-of-the-art simulations for a virtual hands-on experience." },
  { icon: FlaskConical, title: "Virtual practicals", desc: "Learn practicals step by step, with expert demonstrations, guidance and practical homework." },
];

const steps = [
  { icon: Compass, title: "Find your weakness", desc: "Start with a diagnostic that pinpoints exactly where you're falling behind, so you spend time on what matters instead of guessing." },
  { icon: Camera, title: "Watch and learn", desc: "Jump straight into a recorded lesson matched to that exact gap. Bite-sized, on demand, and ready whenever you are." },
  { icon: BookOpen, title: "Join a live class", desc: "Still stuck? Sit in on a live session covering that topic, with real-time explanations and the chance to ask questions." },
  { icon: Users, title: "Book a 1-on-1", desc: "Need more? Request a one-on-one with your preferred tutor for focused, personalised help until it finally clicks." },
];

const teachers = [
  { name: "Kanwer Noomani", subject: "Physics Lead", clip: kanwerClip, poster: kanwerPoster },
  { name: "Ammar Sami", subject: "Chemistry, O Levels", clip: ammarClip, poster: ammarPoster },
  { name: "Umer Hanif", subject: "Mathematics, O Levels", clip: umerClip, poster: umerPoster },
  { name: "Muntaha Tariq", subject: "Mathematics, A Levels", clip: muntahaClip, poster: muntahaPoster },
];

const contacts = [
  { name: "Email", url: "mailto:info@almairaaj.com" },
  { name: "WhatsApp", url: "https://wa.me/message/6ZTX4BXOGXVZK1" },
  { name: "Instagram", url: "https://www.instagram.com/almairaaj.oes/" },
  { name: "Facebook", url: "https://web.facebook.com/almairaaj.oes/" },
  { name: "YouTube", url: "https://www.youtube.com/@AlMairaaj-oes" },
];

const wrap = "mx-auto max-w-7xl px-5 sm:px-8";
const h2 = "text-[clamp(1.75rem,1.2rem+2.4vw,3rem)] font-semibold";

// Headline words climb into place one after another.
function RisingWords({ text, delay = 0 }) {
  return text.split(" ").map((word, i) => (
    <React.Fragment key={i}>
      <span className="inline-block overflow-hidden pb-[0.14em] align-bottom">
        <motion.span
          className="inline-block"
          initial={{ y: "115%" }}
          animate={{ y: 0 }}
          transition={{ duration: 0.7, delay: delay + i * 0.12, ease: [0.2, 0.8, 0.2, 1] }}
        >
          {word}
        </motion.span>
      </span>{" "}
    </React.Fragment>
  ));
}

const drawLine = { hidden: { scaleX: 0 }, show: { scaleX: 1, transition: { duration: 0.7 } } };
const popIcon = {
  hidden: { scale: 0.4, rotate: -25 },
  show: { scale: 1, rotate: 0, transition: { type: "spring", stiffness: 260, damping: 14 } },
};

const Index = () => (
  <MotionConfig reducedMotion="user">
    <div className="landing min-h-screen">
      <LandingHeader />

      <main className="overflow-x-clip pt-16">
        {/* Hero */}
        <section className="bg-(--mist)">
          <div className={`${wrap} grid items-center gap-8 py-10 sm:py-14 lg:grid-cols-[1.05fr_1fr] lg:gap-12 lg:py-20`}>
            <div>
              <h1 className="text-[clamp(2.2rem,1.4rem+3.3vw,4rem)] font-semibold">
                <span className="block"><RisingWords text="Elevate learning." /></span>
                <span className="block"><RisingWords text="Empower futures." delay={0.25} /></span>
              </h1>
              <p className="mt-5 max-w-xl text-base text-(--muted) sm:text-lg">
                Al Mairaaj is an online education system that puts you in the driving seat, empowering you to learn what
                you need, when you need it, at an affordable price.
              </p>
              <div className="mt-7 flex flex-col gap-4 sm:flex-row sm:items-center sm:gap-6">
                <motion.a
                  href="/register"
                  whileTap={{ scale: 0.97 }}
                  className="rounded-xl bg-(--teal) px-8 py-3.5 text-center text-lg font-medium text-white hover:bg-(--deep)"
                >
                  Start learning
                </motion.a>
                <span className="flex items-center justify-center gap-2.5 text-[0.95rem]">
                  <span className="relative flex h-2.5 w-2.5">
                    <span className="absolute inline-flex h-full w-full rounded-full bg-(--marigold) opacity-75 motion-safe:animate-ping" />
                    <span className="relative inline-flex h-2.5 w-2.5 rounded-full bg-(--marigold)" />
                  </span>
                  New cohorts opening
                </span>
              </div>
            </div>
            <div className="mx-auto w-full max-w-md sm:max-w-lg lg:max-w-none">
              <HeroStairs />
            </div>
          </div>
        </section>

        {/* What we offer */}
        <section id="why-al-mairaaj" className="py-16 lg:py-24">
          <div className={wrap}>
            <h2 className={`${h2} max-w-2xl`}>A platform built around how you actually learn.</h2>

            <div className="mt-10 grid gap-10 lg:mt-14 lg:grid-cols-[1.1fr_1fr] lg:gap-16">
              <article className="self-start rounded-3xl bg-(--deep) p-5 text-white sm:p-8 lg:sticky lg:top-24">
                <LessonBoard />
                <div className="mt-6 flex flex-wrap items-center justify-between gap-3">
                  <h3 className="text-2xl font-semibold">Live lectures</h3>
                  <span className="rounded-full bg-(--marigold) px-3 py-1 text-sm font-medium text-(--deep)">Available now</span>
                </div>
                <p className="mt-3 text-[#c5dedb]">
                  60-70 structured live sessions covering your whole syllabus. Pay only for the lessons you need.
                </p>
              </article>

              <div>
                <h3 className="text-2xl font-semibold">Coming soon</h3>
                <ul className="mt-4">
                  {comingSoon.map((item) => (
                    <motion.li
                      key={item.title}
                      className="relative flex gap-4 py-5"
                      initial="hidden"
                      whileInView="show"
                      viewport={{ once: true, amount: 0.6 }}
                    >
                      <motion.span className="absolute inset-x-0 top-0 h-px origin-left bg-(--line)" variants={drawLine} />
                      <motion.span
                        className="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-(--mist) text-(--teal)"
                        variants={popIcon}
                      >
                        <item.icon className="h-5 w-5" aria-hidden="true" />
                      </motion.span>
                      <div>
                        <h4 className="font-semibold">{item.title}</h4>
                        <p className="mt-1 text-[0.95rem] text-(--muted)">{item.desc}</p>
                      </div>
                    </motion.li>
                  ))}
                </ul>
              </div>
            </div>
          </div>
        </section>

        {/* Learning model */}
        <section id="learning-model" className="bg-(--deep) py-16 text-white lg:py-24">
          <div className={wrap}>
            <div className="max-w-2xl lg:max-w-xl">
              <h2 className={h2}>Four steps, each one higher than the last.</h2>
              <p className="mt-4 text-[#b9d6d2] sm:text-lg">
                We replaced the one-size-fits-all model with an adaptive, mentor-backed system that meets you where
                you&apos;re stuck.
              </p>
            </div>
            <LearningSteps steps={steps} />
          </div>
        </section>

        {/* Teachers */}
        <section id="teachers" className="py-16 lg:py-24">
          <div className={wrap}>
            <h2 className={h2}>Learn from active practitioners.</h2>
            <p className="mt-4 max-w-2xl text-(--muted) sm:text-lg">
              Every Al Mairaaj instructor is an active professional, bringing real-world experience to you.
            </p>
            <TeacherReel teachers={teachers} />
          </div>
        </section>

        {/* Pay per class */}
        <section id="about" className="relative overflow-hidden bg-(--teal) text-white">
          <motion.div
            className="absolute inset-y-0 right-0 hidden w-2/5 items-end gap-2 pr-8 md:flex"
            aria-hidden="true"
            initial="hidden"
            whileInView="show"
            viewport={{ once: true, amount: 0.4 }}
          >
            {[24, 42, 60, 78].map((height, i) => (
              <motion.span
                key={height}
                className="w-1/4 origin-bottom rounded-t-lg bg-(--deep)"
                style={{ height: `${height}%` }}
                variants={{ hidden: { scaleY: 0 }, show: { scaleY: 1 } }}
                transition={{ type: "spring", stiffness: 90, damping: 14, delay: i * 0.12 }}
              />
            ))}
          </motion.div>
          <div className={`${wrap} relative py-16 lg:py-24`}>
            <div className="md:max-w-[55%]">
              <h2 className={h2}>Your future starts with a single class.</h2>
              <p className="mt-4 max-w-lg text-[#dcf1ee] sm:text-lg">
                Pay only for the classes you take, with no monthly commitment or upfront package. Start today, one class
                at a time.
              </p>
              <motion.a
                href="/register"
                whileTap={{ scale: 0.97 }}
                className="mt-8 block rounded-xl bg-(--marigold) px-8 py-3.5 text-center text-lg font-medium text-(--deep) hover:bg-white sm:inline-block"
              >
                Start learning
              </motion.a>
            </div>
          </div>
        </section>
      </main>

      <footer className={`${wrap} py-12`}>
        <div className="flex flex-col gap-8 md:flex-row md:items-start md:justify-between">
          <div className="max-w-sm">
            <img src={logoTextImg} alt="Al Mairaaj" className="h-auto w-36" loading="lazy" />
            <p className="mt-4 text-[0.95rem] text-(--muted)">
              A modern EdTech platform helping learners climb to the next level, one breakthrough at a time.
            </p>
          </div>
          <div>
            <h2 className="font-semibold">Contact us</h2>
            <ul className="mt-2 flex flex-wrap gap-x-6">
              {contacts.map((contact) => (
                <li key={contact.name}>
                  <a
                    href={contact.url}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="inline-block py-2.5 text-(--teal) underline-offset-4 hover:underline"
                  >
                    {contact.name}
                  </a>
                </li>
              ))}
            </ul>
          </div>
        </div>
        <p className="mt-10 border-t border-(--line) pt-6 text-sm text-(--muted)">
          © {new Date().getFullYear()} Noomanis Education Hub. All rights reserved.
        </p>
      </footer>
    </div>
  </MotionConfig>
);

export default Index;
