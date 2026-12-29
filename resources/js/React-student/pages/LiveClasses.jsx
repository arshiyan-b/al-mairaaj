import React, { useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { Compass, MessageCircle, PlayCircle } from "lucide-react";
import { Button } from "../components/shared/Button";
import { Skeleton } from "@/components/ui/skeleton";
import ClassRow from "../components/live/ClassRow";
import ClassMaterialsLink from "../components/live/ClassMaterialsLink";
import JoinButton from "../components/live/JoinButton";
import Notice from "../components/shared/Notice";
import Schedule from "../components/live/Schedule";
import Tabs from "../components/shared/Tabs";
import { BROWSE_URL, LIVE_CLASSES_URL, batchUrl, prefetchOn, usePageData } from "@/lib/pageData";
import { classState, countdown, formatTime, isOutsidePakistan, relativeDay, useNow } from "@/lib/classTime";

export default function LiveClasses() {
  const { data, error, retry } = usePageData(LIVE_CLASSES_URL);
  const now = useNow();
  const [tab, setTab] = useState("upcoming");
  const [batchId, setBatchId] = useState("");

  const classes = useMemo(() => (data?.classes ?? []).map((c) => ({ ...c, state: classState(c, now) })), [data, now]);
  const ahead = classes.filter((c) => !c.state.past);
  const past = classes.filter((c) => c.state.past).reverse();
  const next = ahead.find((c) => !c.state.canceled);

  const inBatch = (c) => !batchId || String(c.batch_id) === batchId;
  const lists = { upcoming: ahead.filter(inBatch), past: past.filter(inBatch) };

  return (
    <div className="mx-auto max-w-5xl">
      <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-2xl font-semibold text-gray-900 md:text-3xl">Live classes</h1>
          {isOutsidePakistan && <p className="mt-1 text-sm text-gray-600">All times are Pakistan time.</p>}
        </div>
        <Button variant="outline" asChild>
          <Link to="/browse-live-classes" {...prefetchOn(BROWSE_URL)}>
            <Compass className="h-4 w-4" /> Browse batches
          </Link>
        </Button>
      </div>

      {error ? (
        <Notice title={error} onRetry={retry} />
      ) : !data ? (
        <PageSkeleton />
      ) : data.batches.length === 0 && classes.length === 0 ? (
        <Notice
          title="You haven't joined a batch yet"
          text="Find a batch for your class and subject. Your classes, recordings and messages will then be here."
          action={
            <Button asChild>
              <Link to="/browse-live-classes">Browse batches</Link>
            </Button>
          }
        />
      ) : (
        <>
          <NextClass item={next} now={now} />

          {data.batches.length > 0 && (
            <section className="mt-10">
              <h2 className="mb-3 text-lg font-semibold text-gray-900">My batches</h2>
              <ul className="grid gap-4 md:grid-cols-2">
                {data.batches.map((b) => (
                  <BatchCard key={b.id} batch={b} classes={classes.filter((c) => c.batch_id === b.id)} now={now} />
                ))}
              </ul>
            </section>
          )}

          <section className="mt-10">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
              <h2 className="text-lg font-semibold text-gray-900">My schedule</h2>
              {data.batches.length > 1 && (
                <select
                  value={batchId}
                  onChange={(e) => setBatchId(e.target.value)}
                  aria-label="Show classes from"
                  className="max-w-full rounded-lg border border-gray-300 bg-white py-2 pl-3 pr-8 text-sm outline-none focus:border-teal-600 focus:ring-2 focus:ring-teal-200"
                >
                  <option value="">All batches</option>
                  {data.batches.map((b) => (
                    <option key={b.id} value={b.id}>{b.title}</option>
                  ))}
                </select>
              )}
            </div>
            <Tabs
              label="My schedule"
              value={tab}
              onChange={setTab}
              tabs={[
                { value: "upcoming", label: "Upcoming", count: lists.upcoming.length },
                { value: "past", label: "Past", count: lists.past.length },
              ]}
            />
            <div className="mt-4">
              {lists[tab].length > 0 ? (
                <Schedule
                  key={tab + batchId}
                  items={lists[tab]}
                  renderRow={(c) => (
                    <ClassRow key={c.id} item={c} state={c.state} note={[c.batch, c.teacher].filter(Boolean).join(", ")}>
                      <ClassAction item={c} />
                      <ClassMaterialsLink item={c} />
                    </ClassRow>
                  )}
                />
              ) : tab === "upcoming" ? (
                <Notice title="No upcoming classes" text="Open one of your batches to see its schedule and enroll in more classes." />
              ) : (
                <Notice title="No past classes yet" text="Classes move here when they end, along with their recordings." />
              )}
            </div>
          </section>
        </>
      )}
    </div>
  );
}

function ClassAction({ item }) {
  if (item.recordings_count > 0) {
    return (
      <Button size="sm" variant="outline" asChild>
        <Link to={`/live-class/${item.id}/recording`}>
          <PlayCircle className="h-4 w-4" /> Watch recording
        </Link>
      </Button>
    );
  }
  if (item.state.ended) return <span className="text-gray-500">No recording yet</span>;
  if (item.state.canJoin) return <JoinButton classId={item.id} />;
  return (
    <Button size="sm" variant="outline" asChild>
      <Link to={`/live-classes-batch/${item.batch_id}`} {...prefetchOn(batchUrl(item.batch_id))}>View batch</Link>
    </Button>
  );
}

/** What the student most likely came for: the class that is on, or the next one. */
function NextClass({ item, now }) {
  if (!item) {
    return (
      <div className="rounded-2xl bg-[#0b2f31] p-6 text-white md:p-8">
        <p className="text-xl font-semibold">Nothing scheduled right now</p>
        <p className="mt-1 text-teal-100">Open a batch below to enroll in its next class.</p>
      </div>
    );
  }

  const { state } = item;
  const heading = state.live ? "Happening now" : `Next class in ${countdown(state.start - now)}`;

  return (
    <div className="flex flex-wrap items-end justify-between gap-6 rounded-2xl bg-[#0b2f31] p-6 text-white md:p-8">
      <div className="min-w-0 flex-1 basis-64">
        <p className={`flex items-center gap-2 text-sm font-medium ${state.live ? "text-amber-300" : "text-teal-200"}`}>
          {state.live && (
            <span className="relative flex h-2.5 w-2.5" aria-hidden="true">
              <span className="absolute h-full w-full rounded-full bg-amber-400 opacity-75 motion-safe:animate-ping" />
              <span className="relative h-2.5 w-2.5 rounded-full bg-amber-400" />
            </span>
          )}
          {heading}
        </p>
        <h2 className="mt-2 break-words text-2xl font-semibold md:text-3xl">{item.title}</h2>
        <p className="mt-2 break-words text-teal-50">
          {relativeDay(item.starts_at, now)}, {formatTime(item.starts_at)} to {formatTime(item.ends_at)}
        </p>
        <p className="mt-0.5 break-words text-sm text-teal-200">{[item.batch, item.teacher].filter(Boolean).join(", ")}</p>
      </div>
      {state.canJoin ? (
        <JoinButton classId={item.id} size="lg" className="bg-amber-400 text-gray-950 hover:bg-amber-300" />
      ) : (
        <p className="rounded-lg border border-teal-700 px-4 py-3 text-sm text-teal-50">
          You can join from {formatTime(state.joinOpensAt)}
        </p>
      )}
    </div>
  );
}

function BatchCard({ batch, classes, now }) {
  const done = classes.filter((c) => c.state.ended).length;
  const next = classes.find((c) => !c.state.past && !c.state.canceled);
  const link = `/live-classes-batch/${batch.id}`;

  return (
    <li className="flex flex-col rounded-xl border border-gray-200 bg-white p-5" {...prefetchOn(batchUrl(batch.id))}>
      <h3 className="break-words text-base font-semibold text-gray-900">
        <Link to={link} className="hover:text-teal-800 hover:underline">{batch.title}</Link>
      </h3>
      <p className="mt-0.5 text-sm text-gray-600">{batch.teacher}</p>
      <ul className="mt-2 text-sm text-gray-500">
        {batch.for_classes.map((name) => (
          <li key={name}>{name}</li>
        ))}
      </ul>

      <div className="mt-4 flex flex-1 flex-col justify-end">
        {classes.length > 0 && (
          <div className="h-1.5 overflow-hidden rounded-full bg-gray-200" aria-hidden="true">
            <div className="h-full rounded-full bg-teal-700" style={{ width: `${(done / classes.length) * 100}%` }} />
          </div>
        )}
        <p className="mt-2 text-sm text-gray-600">
          {classes.length === 0
            ? "You haven't enrolled in any of its classes yet."
            : `${done} of your ${classes.length} ${classes.length === 1 ? "class" : "classes"} done.`}{" "}
          {next && `Next: ${relativeDay(next.starts_at, now)}, ${formatTime(next.starts_at)}`}
        </p>
        <div className="mt-4 flex flex-wrap gap-2">
          <Button size="sm" asChild>
            <Link to={link}>See classes</Link>
          </Button>
          <Button size="sm" variant="outline" asChild>
            <Link to={`${link}?tab=messages`}>
              <MessageCircle className="h-4 w-4" /> Messages
              {batch.unread > 0 && (
                <span className="rounded-full bg-red-600 px-1.5 text-[11px] font-bold text-white">
                  {batch.unread > 99 ? "99+" : batch.unread}
                  <span className="sr-only"> unread</span>
                </span>
              )}
            </Link>
          </Button>
        </div>
      </div>
    </li>
  );
}

function PageSkeleton() {
  return (
    <div role="status" aria-label="Loading your classes">
      <Skeleton className="h-44 rounded-2xl" />
      <Skeleton className="mb-3 mt-10 h-7 w-36" />
      <div className="grid gap-4 md:grid-cols-2">
        <Skeleton className="h-52 rounded-xl" />
        <Skeleton className="h-52 rounded-xl" />
      </div>
      <Skeleton className="mb-3 mt-10 h-7 w-36" />
      <Skeleton className="h-64 rounded-xl" />
    </div>
  );
}
