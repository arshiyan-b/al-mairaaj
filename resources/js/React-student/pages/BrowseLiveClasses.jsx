import React, { useState } from "react";
import { Link } from "react-router-dom";
import { ArrowLeft, CalendarDays, CheckCircle2, Layers, Search, Wallet } from "lucide-react";
import { rupees } from "@/lib/money";
import { Button } from "../components/shared/Button";
import { Skeleton } from "@/components/ui/skeleton";
import ClassList from "../components/ClassList";
import Notice from "../components/shared/Notice";
import { getClassLabel, getClasses } from "@/lib/subjectLabel";
import { BROWSE_URL, batchUrl, prefetchOn, usePageData } from "@/lib/pageData";

const PAGE_SIZE = 9;
const NO_FILTERS = { search: "", board: "", grade: "", subject: "" };
const field =
  "w-full rounded-lg border border-gray-300 bg-white py-2.5 px-3 text-sm outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-200";

export default function BrowseLiveClasses() {
  const { data, error, retry } = usePageData(BROWSE_URL);
  const [filters, setFilters] = useState(NO_FILTERS);
  const [shown, setShown] = useState(PAGE_SIZE);

  // Choosing a board clears the grade and subject, which belong to it.
  const change = (values) => {
    setFilters((f) => ({ ...f, ...values }));
    setShown(PAGE_SIZE);
  };

  const { search, board, grade, subject } = filters;
  const same = (chosen, id) => !chosen || String(id) === chosen;
  const matches = (c) => same(board, c.grade?.board_id) && same(grade, c.grade_id) && same(subject, c.id);

  const grades = (data?.grades ?? []).filter((g) => same(board, g.board_id));
  const subjects = (data?.curriculum_subjects ?? []).filter((s) => same(board, s.grade?.board_id) && same(grade, s.grade_id));

  const term = search.trim().toLowerCase();
  const batches = (data?.batches ?? []).filter((batch) => {
    const classes = getClasses(batch);
    const text = [batch.title, batch.teacher?.name, ...classes.map(getClassLabel)].join(" ").toLowerCase();
    // All the filters have to match the same class, not one class each.
    return text.includes(term) && ((!board && !grade && !subject) || classes.some(matches));
  });

  return (
    <div className="mx-auto max-w-5xl">
      <Link to="/live-classes" className="mb-5 inline-flex items-center gap-1.5 text-sm text-gray-600 hover:text-gray-900">
        <ArrowLeft className="h-4 w-4" /> Live classes
      </Link>
      <h1 className="text-2xl font-semibold text-gray-900 md:text-3xl">Browse batches</h1>
      <p className="mt-1 text-gray-600">Find a batch for your class and subject, then enroll to attend its live classes.</p>

      <div className="mt-6 grid gap-3 sm:grid-cols-3">
        <div className="relative sm:col-span-3">
          <Search className="pointer-events-none absolute left-3 top-3 h-4 w-4 text-gray-500" />
          <input
            type="search"
            value={search}
            onChange={(e) => change({ search: e.target.value })}
            placeholder="Search by batch, subject or teacher"
            aria-label="Search batches"
            className={`${field} pl-9`}
          />
        </div>
        <select aria-label="Board" value={board} onChange={(e) => change({ board: e.target.value, grade: "", subject: "" })} className={field}>
          <option value="">All boards</option>
          {(data?.boards ?? []).map((b) => (
            <option key={b.id} value={b.id}>{b.label}</option>
          ))}
        </select>
        <select aria-label="Grade" value={grade} onChange={(e) => change({ grade: e.target.value, subject: "" })} className={field}>
          <option value="">All grades</option>
          {grades.map((g) => (
            <option key={g.id} value={g.id}>{board ? g.name : `${g.board?.name} - ${g.name}`}</option>
          ))}
        </select>
        <select aria-label="Subject" value={subject} onChange={(e) => change({ subject: e.target.value })} className={field}>
          <option value="">All subjects</option>
          {subjects.map((s) => (
            <option key={s.id} value={s.id}>{s.complete_name || s.name}</option>
          ))}
        </select>
      </div>

      <div className="mt-8">
        {error ? (
          <Notice title={error} onRetry={retry} />
        ) : !data ? (
          <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" role="status" aria-label="Loading batches">
            {Array.from({ length: 6 }, (_, i) => (
              <Skeleton key={i} className="h-56 rounded-xl" />
            ))}
          </div>
        ) : data.batches.length === 0 ? (
          <Notice title="No batches are open right now" text="New batches appear here as soon as the academy adds them." />
        ) : batches.length === 0 ? (
          <Notice
            title="No batches match your search"
            action={<Button size="sm" variant="outline" onClick={() => change(NO_FILTERS)}>Clear filters</Button>}
          />
        ) : (
          <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {batches.slice(0, shown).map((batch) => (
              <BatchCard key={batch.id} batch={batch} enrolled={data.enrolled_batch_ids.includes(batch.id)} />
            ))}
          </ul>
        )}
        {batches.length > shown && (
          <button
            type="button"
            onClick={() => setShown(shown + PAGE_SIZE)}
            className="mt-4 w-full rounded-lg py-2.5 text-sm font-medium text-teal-800 hover:bg-teal-50"
          >
            Show more ({batches.length - shown} left)
          </button>
        )}
      </div>
    </div>
  );
}

function BatchCard({ batch, enrolled }) {
  return (
    <li className="flex flex-col rounded-xl border border-gray-200 bg-white p-5" {...prefetchOn(batchUrl(batch.id))}>
      <h2 className="break-words font-semibold text-gray-900">{batch.title}</h2>
      <p className="mt-0.5 text-sm text-gray-600">{batch.teacher?.name}</p>
      <ClassList item={batch} className="mt-2 text-sm text-gray-500" />
      <div className="mt-3 flex-1 space-y-1.5 text-sm text-gray-700">
        {batch.total_classes && (
          <p className="flex items-center gap-2">
            <Layers className="h-4 w-4 flex-shrink-0 text-teal-700" /> {batch.total_classes} classes
          </p>
        )}
        {batch.date_range && (
          <p className="flex items-center gap-2">
            <CalendarDays className="h-4 w-4 flex-shrink-0 text-teal-700" /> {batch.date_range.replace(" - ", " to ")}
          </p>
        )}
        <p className="flex items-center gap-2">
          <Wallet className="h-4 w-4 flex-shrink-0 text-teal-700" />
          {batch.charge_per === "batch" ? `${rupees(batch.price)} for all classes` : "Pay for each class"}
        </p>
      </div>
      <Button asChild variant={enrolled ? "outline" : "default"} className="mt-5 w-full">
        <Link to={`/live-classes-batch/${batch.id}`}>
          {enrolled && <CheckCircle2 className="h-4 w-4 text-teal-700" />}
          {enrolled ? "Enrolled, open batch" : "View batch"}
        </Link>
      </Button>
    </li>
  );
}
