import React, { useState } from "react";
import { Link } from "react-router-dom";
import { ArrowDownLeft, ArrowUpRight, Loader2, Plus, Ticket } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { Button } from "../components/shared/Button";
import Field from "../components/shared/Field";
import ReferralCard from "../components/ReferralCard";
import FlashMessage from "../components/shared/FlashMessage";
import Notice from "../components/shared/Notice";
import { post } from "@/lib/api";
import { formatDate, formatTime } from "@/lib/classTime";
import { PAYMENT_METHODS, methodName, rupees } from "@/lib/money";
import { WALLET_URL, usePageData } from "@/lib/pageData";

export default function Wallet() {
  const { data, error, retry, refresh } = usePageData(WALLET_URL);
  const [redeeming, setRedeeming] = useState(false);
  const [message, setMessage] = useState(null);

  return (
    <div className="mx-auto max-w-5xl">
      <h1 className="mb-6 text-2xl font-semibold text-gray-900 md:text-3xl">My wallet</h1>
      <FlashMessage message={message} />

      {error ? (
        <Notice title={error} onRetry={retry} />
      ) : !data ? (
        <PageSkeleton />
      ) : (
        <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-[1fr_20rem] lg:grid-rows-[auto_1fr]">
          <div className="min-w-0">
            <section className="flex flex-wrap items-end justify-between gap-6 rounded-2xl bg-[#0b2f31] p-6 text-white md:p-8">
              <div className="min-w-0">
                <p className="text-sm text-teal-100">Balance</p>
                <p className="mt-1 break-words text-4xl font-semibold tabular-nums md:text-5xl">{rupees(data.wallet.balance)}</p>
              </div>
              <div className="flex flex-wrap gap-3">
                <Button size="lg" asChild className="bg-amber-400 text-gray-950 hover:bg-amber-300">
                  <Link to="/top-up">
                    <Plus className="h-4 w-4" /> Top up
                  </Link>
                </Button>
                <Button
                  size="lg"
                  variant="ghost"
                  aria-expanded={redeeming}
                  onClick={() => { setRedeeming(!redeeming); setMessage(null); }}
                  className="border border-teal-600 text-white hover:bg-teal-900 hover:text-white"
                >
                  <Ticket className="h-4 w-4" /> Use a voucher
                </Button>
              </div>
            </section>

            {redeeming && (
              <VoucherForm
                onClose={() => setRedeeming(false)}
                onDone={(amount) => {
                  setRedeeming(false);
                  setMessage({ success: `${rupees(amount)} from your voucher is now in your wallet.` });
                  refresh();
                }}
              />
            )}
          </div>

          <aside className="lg:col-start-2 lg:row-span-2 lg:row-start-1">
            <ReferralCard data={data.referral} />
          </aside>

          <div className="min-w-0 space-y-8 lg:col-start-1">
            {data.topups.length > 0 && (
              <section>
                <h2 className="mb-3 text-lg font-semibold text-gray-900">Top-up requests</h2>
                <ul className="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
                  {data.topups.map((r) => (
                    <TopupRow key={r.id} item={r} />
                  ))}
                </ul>
              </section>
            )}

            <section>
              <h2 className="mb-3 text-lg font-semibold text-gray-900">Transactions</h2>
              {data.transactions.items.length === 0 ? (
                <Notice title="No transactions yet" text="Your top-ups and the classes you pay for will be listed here." />
              ) : (
                <Transactions key={data.transactions.items[0].id} first={data.transactions} />
              )}
            </section>
          </div>
        </div>
      )}
    </div>
  );
}

function VoucherForm({ onDone, onClose }) {
  const [code, setCode] = useState("");
  const [error, setError] = useState(null);
  const [sending, setSending] = useState(false);

  const submit = async (e) => {
    e.preventDefault();
    if (!code.trim()) return setError("Please enter your voucher code.");
    setSending(true);
    setError(null);
    try {
      const { amount } = await post("/api/student/redeem-voucher", { code: code.trim() });
      onDone(amount);
    } catch (err) {
      setError(err.fields?.code || err.message);
      setSending(false);
    }
  };

  return (
    <form onSubmit={submit} noValidate className="mt-4 rounded-xl border border-gray-200 bg-white p-5">
      <Field
        id="voucher"
        label="Voucher code"
        value={code}
        error={error}
        hint="Its value is added to your balance straight away."
        onChange={(e) => { setCode(e.target.value); setError(null); }}
        autoFocus
        autoComplete="off"
        autoCapitalize="characters"
        spellCheck={false}
      />
      <div className="mt-4 flex gap-2">
        <Button type="submit" disabled={sending}>
          {sending && <Loader2 className="h-4 w-4 animate-spin" />}
          {sending ? "Adding..." : "Add to wallet"}
        </Button>
        <Button type="button" variant="outline" disabled={sending} onClick={onClose}>Cancel</Button>
      </div>
    </form>
  );
}

function TopupRow({ item }) {
  const rejected = item.status === "rejected";
  return (
    <li className="flex flex-wrap items-start justify-between gap-x-4 gap-y-2 px-4 py-4 sm:px-5">
      <div className="min-w-0 flex-1 basis-52">
        <p className="font-medium text-gray-900">
          {rupees(item.amount)} by {methodName(item.payment_method)}
        </p>
        <p className="mt-0.5 text-sm text-gray-600">Sent {formatDate(item.date)}</p>
        {rejected ? (
          <p className="mt-1 break-words text-sm text-gray-700">
            {item.note || "The payment couldn't be confirmed."} <Link to="/top-up" className="font-medium text-teal-800 underline">Send it again</Link>
          </p>
        ) : (
          <p className="mt-1 text-sm text-gray-600">Added to your balance once our team has checked it, within 24 hours.</p>
        )}
      </div>
      <span className={`rounded-full px-2.5 py-1 text-xs font-medium ${rejected ? "bg-red-100 text-red-800" : "bg-amber-100 text-amber-900"}`}>
        {rejected ? "Not approved" : "Being checked"}
      </span>
    </li>
  );
}

function Transactions({ first }) {
  const [older, setOlder] = useState([]);
  const [hasMore, setHasMore] = useState(first.has_more);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(false);
  const items = [...first.items, ...older];

  const loadMore = async () => {
    setLoading(true);
    setError(false);
    try {
      const res = await fetch(`/api/student/wallet-transactions?before=${items.at(-1).id}`, { headers: { Accept: "application/json" } });
      if (!res.ok) throw new Error();
      const page = await res.json();
      setOlder([...older, ...page.items]);
      setHasMore(page.has_more);
    } catch {
      setError(true);
    } finally {
      setLoading(false);
    }
  };

  return (
    <>
      <ul className="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
        {items.map((t) => (
          <li key={t.id} className="flex items-start gap-3 px-4 py-4 sm:gap-4 sm:px-5">
            <span
              className={`mt-0.5 flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full ${
                t.is_credit ? "bg-teal-50 text-teal-800" : "bg-gray-100 text-gray-600"
              }`}
              aria-hidden="true"
            >
              {t.is_credit ? <ArrowDownLeft className="h-4 w-4" /> : <ArrowUpRight className="h-4 w-4" />}
            </span>
            <div className="min-w-0 flex-1">
              <p className="break-words font-medium text-gray-900">{t.title}</p>
              <p className="mt-0.5 text-sm text-gray-600">
                {t.date && `${formatDate(t.date)}, ${formatTime(t.date)}`}
                {PAYMENT_METHODS[t.payment_method] && ` by ${methodName(t.payment_method)}`}
              </p>
            </div>
            <div className="flex-shrink-0 text-right tabular-nums">
              <p className={`font-semibold ${t.is_credit ? "text-teal-800" : "text-gray-900"}`}>
                {t.is_credit ? "+" : "-"} {rupees(t.amount)}
              </p>
              {t.balance_after !== null && <p className="mt-0.5 text-xs text-gray-500">Balance {rupees(t.balance_after)}</p>}
            </div>
          </li>
        ))}
      </ul>
      {error && <p role="alert" className="mt-3 text-center text-sm text-red-700">Older transactions couldn't be loaded. Please try again.</p>}
      {hasMore && (
        <button
          type="button"
          onClick={loadMore}
          disabled={loading}
          className="mt-3 w-full rounded-lg py-2.5 text-sm font-medium text-teal-800 hover:bg-teal-50 disabled:text-gray-500"
        >
          {loading ? "Loading..." : "Show older transactions"}
        </button>
      )}
    </>
  );
}

function PageSkeleton() {
  return (
    <div className="grid items-start gap-6 lg:grid-cols-[1fr_20rem]" role="status" aria-label="Loading your wallet">
      <div>
        <Skeleton className="h-40 rounded-2xl" />
        <Skeleton className="mb-3 mt-6 h-7 w-36" />
        <Skeleton className="h-96 rounded-xl" />
      </div>
      <Skeleton className="h-64 rounded-xl" />
    </div>
  );
}
