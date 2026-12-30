import React, { useEffect, useState } from "react";
import { useLocation, useParams } from "react-router-dom";
import { Pencil, Video } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import ClassList from "@/components/ClassList";
import { classState, formatDate, formatTime, useNow } from "@/lib/classTime";
import { rupees } from "@/lib/money";
import BatchMaterials from "../components/BatchMaterials";
import ClassFormModal from "../components/ClassFormModal";
import ClassRecordings from "../components/ClassRecordings";
import { PageHead, Problem, SectionTitle, button, quietButton } from "../components/ui";
import { useLoad } from "../lib/load";

export default function LiveClass() {
  const { id } = useParams();
  const { hash } = useLocation();
  const { data, error, reload } = useLoad(`/api/teacher/live-class-data/${id}`, "This class");
  const [editing, setEditing] = useState(false);
  const now = useNow();

  const c = data?.live_class;
  const batch = c?.batches?.[0];

  // Links such as "Add recording" lead straight to that part of the page.
  const loaded = Boolean(c);
  useEffect(() => {
    if (loaded && hash) document.getElementById(hash.slice(1))?.scrollIntoView({ block: "start" });
  }, [loaded, hash]);

  if (!c) {
    return error ? (
      <Problem>{error}</Problem>
    ) : (
      <div role="status" aria-label="Loading the class">
        <Skeleton className="h-10 w-2/3" />
        <Skeleton className="mt-8 h-72 w-full rounded-xl" />
      </div>
    );
  }

  const state = classState(c, now);

  return (
    <div>
      <Problem>{error}</Problem>
      <PageHead
        back={batch ? { to: `/teacher/live-class-batch/${batch.id}`, label: batch.title } : { to: "/teacher/batches", label: "My batches" }}
        title={c.title}
        text={
          <p>
            {formatDate(c.starts_at)}, {formatTime(c.starts_at)} to {formatTime(c.ends_at)}
            {state.canceled && <strong className="font-medium text-red-800">. Canceled</strong>}
            {state.ended && ". Ended"}
            {state.live && <span className="ml-2 rounded-md bg-(--marigold) px-2 py-0.5 text-sm font-medium text-(--ink)">On now</span>}
          </p>
        }
      >
        <button type="button" onClick={() => setEditing(true)} className={quietButton}><Pencil className="h-4 w-4" /> Edit</button>
        {!state.canceled && !state.ended && (
          <a href={`/teacher/jitsi/${c.id}/join`} target="_blank" rel="noopener noreferrer" className={button}><Video className="h-4 w-4" /> Join class</a>
        )}
      </PageHead>

      <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_17rem]">
        <div className="space-y-10">
          <section id="materials" className="scroll-mt-20">
            <SectionTitle title="Class materials" text="Videos and documents only the students of this class see." />
            <BatchMaterials owner={`live-classes/${c.id}`} kind="class" />
          </section>
          <section id="recording" className="scroll-mt-20">
            <SectionTitle title="Class recording" text="The video of the class itself, for students to watch again." />
            <ClassRecordings classId={c.id} classTitle={c.title} classStatus={`${c.status} ${c.class_date} ${c.end_time}`} />
          </section>
        </div>

        <dl className="h-fit space-y-4 rounded-xl border border-gray-200 bg-white p-5 text-sm max-lg:order-first">
          {c.description && <Detail label="What it covers">{c.description}</Detail>}
          <Detail label={c.batches?.length > 1 ? "Batches" : "Batch"}>{c.batches?.map((b) => b.title).join(", ")}</Detail>
          <Detail label="For"><ClassList item={c} /></Detail>
          <Detail label="Price">{c.is_free ? "Free" : Number(c.price) > 0 ? rupees(Number(c.price)) : "Included in the batch"}</Detail>
          <Detail label="Held on">{c.meeting_provider === "zoom" ? "Zoom" : "Al Mairaaj meeting room"}</Detail>
          {c.meeting_password && <Detail label="Meeting password">{c.meeting_password}</Detail>}
        </dl>
      </div>

      <ClassFormModal open={editing} onClose={() => setEditing(false)} onSaved={reload} liveClass={c} />
    </div>
  );
}

function Detail({ label, children }) {
  return (
    <div>
      <dt className="text-gray-600">{label}</dt>
      <dd className="mt-0.5 break-words font-medium text-gray-900">{children}</dd>
    </div>
  );
}
