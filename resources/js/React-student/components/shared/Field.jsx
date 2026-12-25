import React from "react";

export const inputClass =
  "h-11 w-full rounded-lg border bg-white px-3 text-sm text-gray-900 outline-none focus:ring-2 aria-[invalid=true]:border-red-600 aria-[invalid=true]:focus:ring-red-200 border-gray-300 focus:border-teal-600 focus:ring-teal-200";

/**
 * A labelled field with its hint or error. Pass an <input>'s props, or
 * children for any other control (which should use the same id).
 */
export default function Field({ id, label, optional, hint, error, className = "", children, ...input }) {
  const noteId = error || hint ? `${id}-note` : undefined;

  return (
    <div className={`min-w-0 ${className}`}>
      <label htmlFor={id} className="mb-1.5 block text-sm font-medium text-gray-800">
        {label} {optional && <span className="font-normal text-gray-500">(optional)</span>}
      </label>
      {children || <input id={id} name={id} aria-invalid={Boolean(error)} aria-describedby={noteId} className={inputClass} {...input} />}
      {noteId && (
        <p id={noteId} className={`mt-1.5 text-sm ${error ? "text-red-700" : "text-gray-500"}`}>
          {error || hint}
        </p>
      )}
    </div>
  );
}
