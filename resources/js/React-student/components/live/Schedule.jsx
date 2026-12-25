import React, { useState } from "react";

const PAGE = 10;

/** A bordered list of class rows that starts short. */
export default function Schedule({ items, renderRow }) {
  const [shown, setShown] = useState(PAGE);

  return (
    <>
      <ul className="divide-y divide-gray-200 overflow-hidden rounded-xl border border-gray-200 bg-white">
        {items.slice(0, shown).map(renderRow)}
      </ul>
      {items.length > shown && (
        <button
          type="button"
          onClick={() => setShown(shown + PAGE)}
          className="mt-3 w-full rounded-lg py-2.5 text-sm font-medium text-teal-800 hover:bg-teal-50"
        >
          Show more ({items.length - shown} left)
        </button>
      )}
    </>
  );
}
