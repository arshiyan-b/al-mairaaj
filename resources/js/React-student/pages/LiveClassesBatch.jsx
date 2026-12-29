import React, { useCallback, useEffect, useState } from "react";
import { Link, useParams, useSearchParams } from "react-router-dom";
import { ArrowLeft, BookOpen, CalendarDays, CheckCircle2, GraduationCap, Layers, Loader2, PlayCircle } from "lucide-react";
import { Button } from "../components/shared/Button";
import { Skeleton } from "@/components/ui/skeleton";
import BatchChat from "../components/BatchChat";
import BatchMaterials from "../components/BatchMaterials";
import ClassRow from "../components/live/ClassRow";
import ClassMaterialsLink from "../components/live/ClassMaterialsLink";
import JoinButton from "../components/live/JoinButton";
import FlashMessage from "../components/shared/FlashMessage";
import Notice from "../components/shared/Notice";
import Schedule from "../components/live/Schedule";
import Tabs from "../components/shared/Tabs";
import { rupees } from "@/lib/money";
import { batchUrl, usePageData } from "@/lib/pageData";
import { classState, formatTime, isOutsidePakistan, useNow } from "@/lib/classTime";

// Enrolling is a normal form post; the server answers with this page again.
function submitForm(action) {
  const form = document.createElement("form");
  form.method = "POST";
  form.action = action;
  const token = document.createElement("input");
  token.type = "hidden";
  token.name = "_token";
  token.value = document.querySelector('meta[name="csrf-token"]')?.content || "";
  form.appendChild(token);
  document.body.appendChild(form);
  form.submit();
}

export default function LiveClassesBatch() {
  const { id } = useParams();
  const { data, error, retry } = usePageData(batchUrl(id));
  const [params, setParams] = useSearchParams();
  const [unread, setUnread] = useState(0);
  const [joiningBatch, setJoiningBatch] = useState(false);
  const now = useNow();

  const batch = data?.batch;
  useEffect(() => setUnread(batch?.unread ?? 0), [batch]);
  const onUnread = useCallback((count) => setUnread(count), []);

  // ?tab=messages, so other pages can link straight to the chat.
  const wanted = params.get("tab");
  const allowed = ["past", ...(batch?.is_enrolled ? ["materials", "messages"] : [])];
  const tab = allowed.includes(wanted) ? wanted : "upcoming";

  const classes = (data?.live_classes ?? []).map((c) => ({ ...c, state: classState(c, now) }));
  const lists = {
    upcoming: classes.filter((c) => !c.state.past),
    past: classes.filter((c) => c.state.past).reverse(),
  };
  // An inactive teacher takes no new enrollments; what a student already has stays open.
  const teacherActive = Boolean(batch?.teacher?.is_active);

  return (
    <div className="mx-auto max-w-4xl">
      <Link to="/live-classes" className="mb-5 inline-flex items-center gap-1.5 text-sm text-gray-600 hover:text-gray-900">
        <ArrowLeft className="h-4 w-4" /> Live classes
      </Link>

      <FlashMessage />

      {error ? (
        <Notice title={error} onRetry={retry} />
      ) : !batch ? (
        <PageSkeleton />
      ) : (
        <>
          <header className="flex flex-wrap items-start justify-between gap-5">
            <div className="min-w-0 flex-1 basis-72">
              <h1 className="break-words text-2xl font-semibold text-gray-900 md:text-3xl">{batch.title}</h1>
              {batch.description && <p className="mt-2 max-w-2xl break-words text-gray-600">{batch.description}</p>}
              <ul className="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-sm text-gray-700">
                {batch.teacher && (
                  <Fact icon={GraduationCap}>
                    {teacherActive ? (
                      <Link to={`/teacher/${batch.teacher.id}`} className="font-medium text-teal-800 underline-offset-2 hover:underline">
                        {batch.teacher.name}
                      </Link>
                    ) : (
                      batch.teacher.name
                    )}
                  </Fact>
                )}
                {batch.date_range && <Fact icon={CalendarDays}>{batch.date_range.replace(" - ", " to ")}</Fact>}
                {batch.total_classes && <Fact icon={Layers}>{batch.total_classes} classes in total</Fact>}
                {batch.for_classes.map((name) => (
                  <Fact key={name} icon={BookOpen}>{name}</Fact>
                ))}
              </ul>
            </div>
            {!batch.is_enrolled && teacherActive && !batch.covers_classes && (
              <Button
                size="lg"
                disabled={joiningBatch}
                onClick={() => {
                  setJoiningBatch(true);
                  submitForm(`/live-class-batch-enroll/${id}`);
                }}
              >
                {joiningBatch && <Loader2 className="h-4 w-4 animate-spin" />}
                {joiningBatch ? "Enrolling..." : "Enroll in batch"}
              </Button>
            )}
          </header>

          {!batch.is_enrolled && teacherActive && batch.covers_classes && (
            <div className="mt-6 flex flex-wrap items-center justify-between gap-4 rounded-xl bg-teal-50 p-5">
              <div>
                <p className="text-2xl font-semibold tabular-nums text-gray-900">{rupees(batch.price)}</p>
                <p className="mt-1 text-sm text-teal-900">One payment covers every class in this batch, including recordings.</p>
              </div>
              <div className="flex flex-wrap items-center gap-3 text-sm">
                <EnrollButton
                  price={batch.price}
                  name={batch.title}
                  action={`/live-class-batch-enroll/${id}`}
                  balance={data.wallet_balance}
                  label="Enroll in batch"
                  size="lg"
                />
              </div>
            </div>
          )}

          {!batch.is_enrolled && teacherActive && !batch.covers_classes && (
            <p className="mt-6 rounded-xl bg-teal-50 px-4 py-3 text-sm text-teal-900">
              Enroll in the batch first, then choose the classes you want to attend. You pay for each class from your wallet.
              {classes.some((c) => c.is_free && c.state.canEnroll) && " You can enroll in the free classes right away."}
            </p>
          )}

          <div className="mt-8">
            <Tabs
              label="Batch sections"
              value={tab}
              onChange={(value) => setParams(value === "upcoming" ? {} : { tab: value }, { replace: true })}
              tabs={[
                { value: "upcoming", label: "Upcoming", count: lists.upcoming.length },
                { value: "past", label: "Past", count: lists.past.length },
                ...(batch.is_enrolled
                  ? [
                      { value: "materials", label: "Materials", count: batch.materials_count },
                      { value: "messages", label: "Messages", alert: tab === "messages" ? 0 : unread },
                    ]
                  : []),
              ]}
            />
          </div>

          <div className="mt-5">
            {tab === "messages" ? (
              <BatchChat batchId={batch.id} onUnread={onUnread} />
            ) : tab === "materials" ? (
              <BatchMaterials owner={`batches/${batch.id}`} />
            ) : lists[tab].length === 0 ? (
              <Notice
                title={tab === "past" ? "No past classes yet" : "No upcoming classes"}
                text={tab === "past" ? "Classes move here when they end, along with their recordings." : "New classes appear here when your teacher adds them."}
              />
            ) : (
              <>
                {isOutsidePakistan && <p className="mb-3 text-sm text-gray-600">All times are Pakistan time.</p>}
                <Schedule
                  key={tab}
                  items={lists[tab]}
                  renderRow={(c) => (
                    <ClassRow key={c.id} item={c} state={c.state} note={c.description}>
                      <ClassAction item={c} batch={batch} teacherActive={teacherActive} balance={data.wallet_balance} />
                      {c.is_enrolled && <ClassMaterialsLink item={c} />}
                    </ClassRow>
                  )}
                />
              </>
            )}
          </div>
        </>
      )}
    </div>
  );
}

function Fact({ icon: Icon, children }) {
  return (
    <li className="flex items-start gap-2">
      <Icon className="mt-0.5 h-4 w-4 flex-shrink-0 text-teal-700" />
      <span className="min-w-0 break-words">{children}</span>
    </li>
  );
}

function ClassAction({ item, batch, teacherActive, balance }) {
  const { state } = item;

  if (item.is_enrolled) {
    if (item.recordings_count > 0) {
      return (
        <Button size="sm" variant="outline" asChild>
          <Link to={`/live-class/${item.id}/recording`}>
            <PlayCircle className="h-4 w-4" /> Watch recording
          </Link>
        </Button>
      );
    }
    if (state.ended) return <span className="text-gray-500">No recording yet</span>;
    if (state.canJoin) return <JoinButton classId={item.id} />;
    return (
      <div className="sm:text-right">
        <p className="flex items-center gap-1.5 font-medium text-teal-800 sm:justify-end">
          <CheckCircle2 className="h-4 w-4" /> Enrolled
        </p>
        <p className="mt-0.5 text-gray-500">
          You can join from {formatTime(state.joinOpensAt)}
        </p>
      </div>
    );
  }

  if (!state.canEnroll || !teacherActive) return <span className="text-gray-500">{state.ended ? "Ended" : "Enrollment closed"}</span>;
  if (item.is_free) return <FreeEnrollButton item={item} />;
  if (batch.covers_classes) return <span className="text-gray-600">Included in the batch</span>;
  if (!batch.is_enrolled) return <span className="font-medium text-gray-900">{rupees(item.price)}</span>;
  return (
    <EnrollButton price={item.price} name={item.title} action={`/live-class-enroll/${item.id}`} balance={balance} showPrice />
  );
}

/** Open to every student, whether or not they are in the batch. */
function FreeEnrollButton({ item }) {
  const [sending, setSending] = useState(false);

  return (
    <>
      <span className="font-medium text-teal-800">Free</span>
      <Button
        size="sm"
        disabled={sending}
        aria-label={`Enroll in ${item.title} for free`}
        onClick={() => {
          setSending(true);
          submitForm(`/live-class-enroll/${item.id}`);
        }}
      >
        {sending ? "Enrolling..." : "Enroll"}
      </Button>
    </>
  );
}

/** Enrolling takes money from the wallet, so it always asks first. */
function EnrollButton({ price, name, action, balance, label = "Enroll", size = "sm", showPrice = false }) {
  const [step, setStep] = useState("start"); // start | confirm | sending
  const enough = balance >= price;

  if (step === "start") {
    return (
      <>
        {showPrice && <span className="font-medium text-gray-900">{rupees(price)}</span>}
        <Button size={size} onClick={() => setStep("confirm")}>{label}</Button>
      </>
    );
  }

  return (
    <div className="sm:text-right" role="group" aria-label={`Enroll in ${name}`}>
      <p className="text-gray-800" role="status">
        {enough ? `Pay ${rupees(price)} from your wallet?` : `You need ${rupees(price)}.`}{" "}
        <span className="text-gray-500">Balance: {rupees(balance)}</span>
      </p>
      <div className="mt-2 flex gap-2 sm:justify-end">
        <Button size="sm" variant="outline" disabled={step === "sending"} onClick={() => setStep("start")}>Cancel</Button>
        {enough ? (
          <Button
            size="sm"
            autoFocus
            disabled={step === "sending"}
            onClick={() => {
              setStep("sending");
              submitForm(action);
            }}
          >
            {step === "sending" ? "Enrolling..." : "Pay and enroll"}
          </Button>
        ) : (
          <Button size="sm" asChild>
            <Link to="/top-up">Top up wallet</Link>
          </Button>
        )}
      </div>
    </div>
  );
}

function PageSkeleton() {
  return (
    <div role="status" aria-label="Loading the batch">
      <Skeleton className="h-9 w-2/3" />
      <Skeleton className="mt-4 h-5 w-full max-w-lg" />
      <Skeleton className="mt-2 h-5 w-full max-w-sm" />
      <Skeleton className="mt-8 h-10 w-full" />
      <Skeleton className="mt-5 h-80 rounded-xl" />
    </div>
  );
}
