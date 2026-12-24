import React, { useEffect, useState } from "react";
import { Check, Copy, Gift, Link2, MessageCircle } from "lucide-react";
import { Card } from "@/components/ui/card";

// The Clipboard API only exists on https pages, so fall back to selecting a
// throwaway field.
async function copyText(text) {
  if (navigator.clipboard && window.isSecureContext) {
    try {
      await navigator.clipboard.writeText(text);
      return;
    } catch {
      // Blocked by the browser's permissions - try the older way below.
    }
  }
  const field = document.createElement("textarea");
  field.value = text;
  field.style.position = "fixed";
  field.style.opacity = "0";
  document.body.appendChild(field);
  field.select();
  const ok = document.execCommand("copy");
  field.remove();
  if (!ok) throw new Error("Copy failed");
}

export default function ReferralCard() {
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [copied, setCopied] = useState(null);

  useEffect(() => {
    let cancelled = false;

    fetch("/api/student/referral-data", { headers: { Accept: "application/json" } })
      .then((res) => {
        if (!res.ok) throw new Error("Could not load your referral code. Please refresh the page.");
        return res.json();
      })
      .then((json) => !cancelled && setData(json))
      .catch((err) => !cancelled && setError(err.message));

    return () => {
      cancelled = true;
    };
  }, []);

  const copy = async (what, text) => {
    try {
      await copyText(text);
      setCopied(what);
      setTimeout(() => setCopied(null), 2000);
    } catch {
      setError("Could not copy. Please select the code and copy it yourself.");
    }
  };

  const message = data && `Join me on Al Mairaaj! Register with my referral code ${data.code}: ${data.link}`;
  const button =
    "flex items-center justify-center gap-2 rounded-xl border border-gray-300 px-3 py-2.5 text-sm font-medium text-gray-800 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-100 dark:hover:bg-gray-700";

  return (
    <Card className="gap-0 rounded-2xl border border-gray-100 bg-white p-6 shadow-sm dark:border-gray-700 dark:bg-gray-800">
      <h3 className="flex items-center gap-2 text-lg font-bold text-gray-900 dark:text-white">
        <Gift className="h-5 w-5 text-teal-700" /> Your referral code
      </h3>
      <p className="mt-1 text-sm text-gray-600 dark:text-gray-300">
        New students need a code to register. Share yours with friends.
      </p>

      {error && <p role="alert" className="mt-4 text-sm text-red-700">{error}</p>}
      {!data && !error && <p className="mt-4 text-sm text-gray-500">Loading...</p>}

      {data && (
        <>
          <button
            type="button"
            onClick={() => copy("code", data.code)}
            className="mt-4 flex w-full items-center justify-between rounded-xl border-2 border-dashed border-teal-600 bg-teal-50 px-4 py-3 text-teal-900 hover:bg-teal-100"
            aria-label={`Copy referral code ${data.code}`}
          >
            <span className="select-all font-mono text-xl font-bold tracking-widest">{data.code}</span>
            {copied === "code" ? <Check className="h-5 w-5" /> : <Copy className="h-5 w-5" />}
          </button>
          <p className="mt-1 h-4 text-xs text-teal-800" aria-live="polite">
            {copied === "code" && "Code copied"}
            {copied === "link" && "Link copied"}
          </p>

          <div className="mt-2 grid grid-cols-2 gap-2">
            <button type="button" className={button} onClick={() => copy("link", data.link)}>
              <Link2 className="h-4 w-4" /> Copy link
            </button>
            <a
              className={button}
              href={`https://wa.me/?text=${encodeURIComponent(message)}`}
              target="_blank"
              rel="noopener noreferrer"
            >
              <MessageCircle className="h-4 w-4" /> WhatsApp
            </a>
          </div>

          <p className="mt-5 text-sm font-semibold text-gray-900 dark:text-white">
            {data.count === 0
              ? "No friends have joined with your code yet"
              : `${data.count} ${data.count === 1 ? "friend has" : "friends have"} joined`}
          </p>
          {data.friends.length > 0 && (
            <ul className="mt-2 divide-y divide-gray-100 text-sm dark:divide-gray-700">
              {data.friends.map((friend, i) => (
                <li key={i} className="flex justify-between py-2 text-gray-700 dark:text-gray-300">
                  <span>{friend.name}</span>
                  <span className="text-gray-500">{friend.joined}</span>
                </li>
              ))}
            </ul>
          )}
        </>
      )}
    </Card>
  );
}
