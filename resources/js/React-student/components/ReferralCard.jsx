import React, { useState } from "react";
import { Check, ChevronDown, Copy, Gift, Link2, MessageCircle } from "lucide-react";
import { copyText } from "@/lib/clipboard";
import { rupees } from "@/lib/money";

export default function ReferralCard({ data }) {
  const [error, setError] = useState(null);
  const [copied, setCopied] = useState(null);

  const copy = async (what, text) => {
    try {
      await copyText(text);
      setCopied(what);
      setTimeout(() => setCopied(null), 2000);
    } catch {
      setError("Could not copy. Please select the code and copy it yourself.");
    }
  };

  const { amount, limit, earned_count: earnedCount, earned_total: earnedTotal, pending_total: pendingTotal, used_up: usedUp } = data.reward;
  const rewarding = amount > 0 && limit > 0;

  const message = `Join me on Al Mairaaj! Register with my referral code ${data.code}: ${data.link}`;
  const button =
    "flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 px-2 py-2 text-sm font-medium text-gray-800 hover:bg-gray-50";

  return (
    <section className="rounded-xl border border-gray-200 bg-white p-4">
      <h2 className="flex items-center gap-2 font-semibold text-gray-900">
        <Gift className="h-4 w-4 text-teal-700" aria-hidden="true" /> Invite friends
      </h2>
      <p className="mt-1 text-sm text-gray-600">
        {usedUp
          ? "You have reached the limit for referral rewards, so your code can no longer be used by new friends."
          : !rewarding
          ? "Share your code with friends to use when they register."
          : `Get ${rupees(amount)} when a friend registers with your code and pays for their first whole batch, or for every class in it.`}
      </p>

      {!usedUp && (
        <>
          <button
            type="button"
            onClick={() => copy("code", data.code)}
            className="mt-3 flex w-full items-center justify-between rounded-lg border border-dashed border-teal-600 bg-teal-50 px-3 py-2 text-teal-900 hover:bg-teal-100"
            aria-label={`Copy referral code ${data.code}`}
          >
            <span className="select-all font-mono font-bold tracking-widest">{data.code}</span>
            {copied === "code" ? <Check className="h-4 w-4" /> : <Copy className="h-4 w-4" />}
          </button>
          <div className="mt-2 grid grid-cols-2 gap-2">
            <button type="button" className={button} onClick={() => copy("link", data.link)}>
              {copied === "link" ? <Check className="h-4 w-4" /> : <Link2 className="h-4 w-4" />} {copied === "link" ? "Copied" : "Copy link"}
            </button>
            <a className={button} href={`https://wa.me/?text=${encodeURIComponent(message)}`} target="_blank" rel="noopener noreferrer">
              <MessageCircle className="h-4 w-4" /> WhatsApp
            </a>
          </div>
        </>
      )}
      <p className="sr-only" aria-live="polite">
        {copied === "code" && "Code copied"}
        {copied === "link" && "Link copied"}
      </p>
      {error && <p role="alert" className="mt-2 text-sm text-red-700">{error}</p>}

      {(rewarding || earnedCount > 0 || pendingTotal > 0) && (
        <dl className="mt-3 space-y-1 border-t border-gray-200 pt-3 text-sm">
          <div className="flex justify-between gap-3">
            <dt className="text-gray-600">Earned so far</dt>
            <dd className="font-semibold tabular-nums text-gray-900">{rupees(earnedTotal)}</dd>
          </div>
          {pendingTotal > 0 && (
            <div className="flex justify-between gap-3">
              <dt className="text-gray-600">Waiting for approval</dt>
              <dd className="font-semibold tabular-nums text-gray-900">{rupees(pendingTotal)}</dd>
            </div>
          )}
          <div className="flex justify-between gap-3">
            <dt className="text-gray-600">Friends rewarded</dt>
            <dd className="font-semibold tabular-nums text-gray-900">{earnedCount < limit ? `${earnedCount} of ${limit}` : earnedCount}</dd>
          </div>
        </dl>
      )}

      {data.friends.length > 0 && (
        <details className="group mt-3 border-t border-gray-200 pt-3 text-sm">
          <summary className="flex cursor-pointer list-none items-center justify-between font-medium text-gray-900 [&::-webkit-details-marker]:hidden">
            {data.count} {data.count === 1 ? "friend has" : "friends have"} joined
            <ChevronDown className="h-4 w-4 text-gray-600 group-open:rotate-180" aria-hidden="true" />
          </summary>
          <ul className="mt-1 max-h-60 divide-y divide-gray-200 overflow-y-auto">
            {data.friends.map((friend, i) => (
              <li key={i} className="flex items-start justify-between gap-3 py-2">
                <span className="min-w-0">
                  <span className="block break-words text-gray-900">{friend.name}</span>
                  {friend.joined && <span className="text-gray-600">Joined {friend.joined}</span>}
                </span>
                {friend.earned !== null ? (
                  <span className="flex-shrink-0 font-semibold tabular-nums text-teal-800">+ {rupees(friend.earned)}</span>
                ) : friend.pending ? (
                  <span className="flex-shrink-0 text-amber-800">Pending approval</span>
                ) : (
                  friend.waiting && <span className="flex-shrink-0 text-gray-600">No full batch yet</span>
                )}
              </li>
            ))}
          </ul>
        </details>
      )}
    </section>
  );
}
