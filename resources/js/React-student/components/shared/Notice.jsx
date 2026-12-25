import React from "react";
import { Button } from "./Button";

/** An empty list or a failed load, with what to do next. */
export default function Notice({ title, text, action, onRetry }) {
  return (
    <div className="rounded-xl border border-dashed border-gray-300 px-6 py-12 text-center" role={onRetry ? "alert" : undefined}>
      <p className="font-medium text-gray-800">{title}</p>
      {text && <p className="mx-auto mt-1 max-w-md text-sm text-gray-600">{text}</p>}
      {onRetry && (
        <Button size="sm" onClick={onRetry} className="mt-4">
          Try again
        </Button>
      )}
      {action && <div className="mt-4">{action}</div>}
    </div>
  );
}
