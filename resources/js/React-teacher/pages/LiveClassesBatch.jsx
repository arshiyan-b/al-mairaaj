import React, { useState } from "react";
import { Link, useParams, useSearchParams } from "react-router-dom";
import { FolderUp, MessageCircle, Plus, UploadCloud } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import ClassRow from "@/components/live/ClassRow";
import Schedule from "@/components/live/Schedule";
import Tabs from "@/components/shared/Tabs";
import { classState, useNow } from "@/lib/classTime";
import { rupees } from "@/lib/money";
import BatchMaterials from "../components/BatchMaterials";
import ClassFormModal from "../components/ClassFormModal";
import { Empty, PageHead, Problem, SectionTitle, button, quietButton, smallButton } from "../components/ui";
import { useLoad } from "../lib/load";

export default function LiveClassesBatch() {
  const { id } = useParams();
  const { data, error, reload } = useLoad(`/api/teacher/live-class-batch-data/${id}`, "This batch");
  const [params, setParams] = useSearchParams(); // ?tab=materials
  const tab = params.get("tab") === "materials" ? "materials" : "classes";
  const [filesCount, setFilesCount] = useState(undefined);
  const [adding, setAdding] = useState(false);
  const now = useNow();

  const batch = data?.batch;
  const classes = (batch?.live_classes ?? []).map((c) => ({ ...c, state: classState(c, now) }));
  const upcoming = classes.filter((c) => !c.state.past);
  const past = classes.filter((c) => c.state.past).reverse();

  const row = (c) => (
    <ClassRow key={c.id} item={c} state={c.state} note={c.is_free ? "Free class" : null}>
      {c.state.ended && c.recordings_count === 0 && (
        <Link to={`/teacher/live-class/${c.id}#recording`} className={`${smallButton} border-(--marigold)! bg-amber-50!`}><UploadCloud className="h-4 w-4" /> Add recording</Link>
      )}
      <Link to={`/teacher/live-class/${c.id}#materials`} className={smallButton}>
        <FolderUp className="h-4 w-4" /> {c.materials_count > 0 ? `Materials (${c.materials_count})` : "Add materials"}
      </Link>
      <Link to={`/teacher/live-class/${c.id}`} className={smallButton} aria-label={`Open ${c.title}`}>Open</Link>
    </ClassRow>
  );

  return (
    <div>
      <Problem>{error}</Problem>
      {!batch && !error && (
        <div role="status" aria-label="Loading the batch">
          <Skeleton className="h-10 w-2/3" />
          <Skeleton className="mt-8 h-72 w-full rounded-xl" />
        </div>
      )}

      {batch && (
        <>
          <PageHead
            back={{ to: "/teacher/batches", label: "My batches" }}
            title={batch.title}
            text={
              <>
                <p>{batch.for_classes.join(", ")}</p>
                <p className="mt-1 text-sm">
                  {batch.date_range && `${batch.date_range.replace(" - ", " to ")}. `}
                  {batch.students_count} {batch.students_count === 1 ? "student" : "students"}.
                  {Number(batch.price) > 0 && ` ${rupees(batch.price)} ${batch.covers_classes ? "for the whole batch" : "for each class"}.`}
                </p>
                {batch.description && <p className="mt-2 text-sm">{batch.description}</p>}
              </>
            }
          >
            <Link to={`/teacher/messages?batch=${batch.id}`} className={quietButton}><MessageCircle className="h-4 w-4" /> Messages</Link>
            <button type="button" onClick={() => setAdding(true)} className={button}><Plus className="h-4 w-4" /> Add live class</button>
          </PageHead>

          <div className="mb-6">
            <Tabs
              label="Batch sections"
              value={tab}
              onChange={(value) => setParams(value === "materials" ? { tab: value } : {}, { replace: true })}
              tabs={[
                { value: "classes", label: "Live classes", count: classes.length },
                { value: "materials", label: "Batch materials", count: filesCount ?? batch.materials_count },
              ]}
            />
          </div>

          {/* Hidden rather than removed, so an upload carries on while looking at the classes. */}
          <div className={tab === "materials" ? "" : "hidden"}>
            <SectionTitle
              title="Videos and documents for the whole batch"
              text="Every student in this batch sees these. To share something with one class only, use Add materials next to that class."
            />
            <BatchMaterials owner={`batches/${batch.id}`} onCount={setFilesCount} />
          </div>

          <div className={tab === "classes" ? "space-y-8" : "hidden"}>
            {classes.length === 0 && <Empty title="No live classes yet" text="Add the first one with Add live class. Students see it straight away." />}
            {upcoming.length > 0 && (
              <section>
                <SectionTitle title="Coming up" />
                <Schedule items={upcoming} renderRow={row} />
              </section>
            )}
            {past.length > 0 && (
              <section>
                <SectionTitle title="Past classes" />
                <Schedule items={past} renderRow={row} />
              </section>
            )}
          </div>

          <ClassFormModal open={adding} onClose={() => setAdding(false)} onSaved={reload} batch={batch} />
        </>
      )}
    </div>
  );
}
