import React, { useState } from "react";
import { Link } from "react-router-dom";
import { FolderUp } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import Tabs from "@/components/shared/Tabs";
import { Empty, PageHead, Problem, button, quietButton } from "../components/ui";
import { useLoad } from "../lib/load";

const count = (n, one, many = `${one}s`) => `${n} ${n === 1 ? one : many}`;

export default function Batches() {
  const { data, error } = useLoad("/api/teacher/batches", "Your batches");
  const [tab, setTab] = useState("current");

  const all = data?.batches ?? [];
  const lists = { current: all.filter((b) => !b.ended), ended: all.filter((b) => b.ended) };

  return (
    <div>
      <PageHead title="My batches" text="Open a batch to add its live classes, share videos and documents, or message its students." />
      <Problem>{error}</Problem>

      {!data && !error && [1, 2, 3].map((i) => <Skeleton key={i} className="mb-3 h-28 w-full rounded-xl" />)}

      {data && all.length === 0 && <Empty title="You have no batches yet" text="They appear here once the academy assigns you to one." />}

      {all.length > 0 && (
        <>
          {lists.ended.length > 0 && (
            <div className="mb-5">
              <Tabs label="Batches" value={tab} onChange={setTab} tabs={[
                { value: "current", label: "Current", count: lists.current.length },
                { value: "ended", label: "Ended", count: lists.ended.length },
              ]} />
            </div>
          )}
          {lists[tab].length === 0 ? (
            <Empty title="No current batches" text="All your batches have ended." />
          ) : (
            <ul className="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
              {lists[tab].map((b) => (
                <li key={b.id} className="flex flex-wrap items-center gap-x-8 gap-y-4 px-5 py-5">
                  <div className="min-w-0 flex-1 basis-72">
                    <h2 className="break-words text-lg font-semibold text-gray-900">{b.title}</h2>
                    <p className="mt-0.5 break-words text-sm text-gray-600">{b.for_classes.join(", ")}</p>
                    <p className="mt-2 text-sm text-gray-700">
                      {b.date_range?.replace(" - ", " to ")}
                      {b.date_range && ". "}
                      {b.total_classes ? `${b.classes_count} of ${count(Number(b.total_classes), "class", "classes")} added` : `${count(b.classes_count, "class", "classes")} added`}, {count(b.students_count, "student")}, {count(b.materials_count, "batch file")}
                    </p>
                  </div>
                  <div className="flex flex-wrap gap-2">
                    <Link to={`/teacher/live-class-batch/${b.id}?tab=materials`} className={quietButton} aria-label={`Add materials to ${b.title}`}><FolderUp className="h-4 w-4" /> Add materials</Link>
                    <Link to={`/teacher/live-class-batch/${b.id}`} className={button} aria-label={`Open ${b.title}`}>Open batch</Link>
                  </div>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
    </div>
  );
}
