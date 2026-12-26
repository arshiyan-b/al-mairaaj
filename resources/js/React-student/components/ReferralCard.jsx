import React, { useState } from "react";
import { Check, Copy, Gift, Link2, MessageCircle } from "lucide-react";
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

  const { amount, limit, earned_count: earnedCount, earned_total: earnedTotal } = data.reward;
  const rewarding = amount > 0 && limit > 0;

  const message = `Join me on Al Mairaaj! Register with my referral code ${data.code}: ${data.link}`;
  const button =
    "flex items-center justify-center gap-2 rounded-lg border border-gray-300 px-3 py-2.5 text-sm font-medium text-gray-800 hover:bg-gray-50";

  return (
    <section className="rounded-xl border border-gray-200 bg-white p-5">
      <h2 className="flex items-center gap-2 text-lg font-semibold text-gray-900">
        <Gift className="h-5 w-5 text-teal-700" /> Invite friends
      </h2>
      <p className="mt-1 text-sm text-gray-600">
        {!rewarding
          ? "Share your code with friends to use when they register."
          : earnedCount >= limit
          ? `You have earned a reward for ${earnedCount} ${earnedCount === 1 ? "friend" : "friends"}, which is the most you can get.`
          : `Get ${rupees(amount)} in your wallet when a friend registers with your code and pays for their first class or batch, for up to ${limit} ${limit === 1 ? "friend" : "friends"}.`}
      </p>

      {(rewarding || earnedCount > 0) && (
        <dl className="mt-4 grid grid-cols-2 gap-4 rounded-lg bg-gray-50 p-4">
          <div>
            <dt className="text-sm text-gray-600">Earned so far</dt>
            <dd className="mt-0.5 text-xl font-semibold tabular-nums text-gray-900">{rupees(earnedTotal)}</dd>
          </div>
          <div>
            <dt className="text-sm text-gray-600">Friends rewarded</dt>
            <dd className="mt-0.5 text-xl font-semibold tabular-nums text-gray-900">
              {earnedCount < limit ? `${earnedCount} of ${limit}` : earnedCount}
            </dd>
          </div>
        </dl>
      )}

      <button
        type="button"
        onClick={() => copy("code", data.code)}
        className="mt-4 flex w-full items-center justify-between rounded-lg border-2 border-dashed border-teal-600 bg-teal-50 px-4 py-3 text-teal-900 hover:bg-teal-100"
        aria-label={`Copy referral code ${data.code}`}
      >
        <span className="select-all font-mono text-xl font-bold tracking-widest">{data.code}</span>
        {copied === "code" ? <Check className="h-5 w-5" /> : <Copy className="h-5 w-5" />}
      </button>
      <p className="mt-1 min-h-4 text-xs text-teal-800" aria-live="polite">
        {copied === "code" && "Code copied"}
        {copied === "link" && "Link copied"}
      </p>
      {error && <p role="alert" className="mt-1 text-sm text-red-700">{error}</p>}

      <div className="mt-2 grid grid-cols-2 gap-2">
        <button type="button" className={button} onClick={() => copy("link", data.link)}>
          <Link2 className="h-4 w-4" /> Copy link
        </button>
        <a className={button} href={`https://wa.me/?text=${encodeURIComponent(message)}`} target="_blank" rel="noopener noreferrer">
          <MessageCircle className="h-4 w-4" /> WhatsApp
        </a>
      </div>

      <p className="mt-5 text-sm font-medium text-gray-900">
        {data.count === 0
          ? "No friends have joined with your code yet"
          : `${data.count} ${data.count === 1 ? "friend has" : "friends have"} joined`}
      </p>
      {data.friends.length > 0 && (
        <ul className="mt-2 divide-y divide-gray-200 text-sm">
          {data.friends.map((friend, i) => (
            <li key={i} className="flex items-start justify-between gap-4 py-2.5">
              <span className="min-w-0">
                <span className="block break-words text-gray-900">{friend.name}</span>
                {friend.joined && <span className="text-gray-600">Joined {friend.joined}</span>}
              </span>
              {friend.earned !== null ? (
                <span className="flex-shrink-0 font-semibold tabular-nums text-teal-800">+ {rupees(friend.earned)}</span>
              ) : (
                friend.waiting && <span className="flex-shrink-0 text-gray-600">No payment yet</span>
              )}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
