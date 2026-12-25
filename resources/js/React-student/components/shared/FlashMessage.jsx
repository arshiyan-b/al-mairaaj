import React, { useState } from "react";
import { CheckCircle2, CircleAlert } from "lucide-react";
import { takeFlash } from "@/lib/flash";

/** The result of the last action. `message` ({ success | error }) shows one set on this page. */
export default function FlashMessage({ message }) {
  const [initial] = useState(takeFlash);
  const flash = message || initial;
  if (!flash) return null;
  const Icon = flash.error ? CircleAlert : CheckCircle2;

  return (
    <p
      role={flash.error ? "alert" : "status"}
      className={`mb-5 flex items-start gap-2 rounded-xl border px-4 py-3 text-sm ${
        flash.error ? "border-red-200 bg-red-50 text-red-800" : "border-teal-200 bg-teal-50 text-teal-900"
      }`}
    >
      <Icon className="mt-0.5 h-4 w-4 flex-shrink-0" />
      {flash.error || flash.success}
    </p>
  );
}
