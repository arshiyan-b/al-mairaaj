import React from "react";

/** tabs: [{ value, label, count?, alert? }]. alert is a red unread badge. */
export default function Tabs({ tabs, value, onChange, label }) {
  return (
    <div className="flex overflow-x-auto overflow-y-hidden border-b border-gray-200 [scrollbar-width:none] sm:gap-1" role="tablist" aria-label={label}>
      {tabs.map((tab) => (
        <button
          key={tab.value}
          type="button"
          role="tab"
          aria-selected={value === tab.value}
          onClick={() => onChange(tab.value)}
          className={`-mb-px flex flex-shrink-0 items-center gap-1.5 whitespace-nowrap border-b-2 ${tabs.length > 3 ? "px-2" : "px-2.5"} py-2.5 text-sm font-medium transition-colors sm:px-4 ${
            value === tab.value ? "border-teal-700 text-teal-900" : "border-transparent text-gray-600 hover:text-gray-900"
          }`}
        >
          {tab.label}
          {tab.count !== undefined && <span className={`font-normal tabular-nums text-gray-500 ${tabs.length > 3 ? "hidden min-[440px]:inline" : ""}`}>{tab.count}</span>}
          {tab.alert > 0 && (
            <span className="rounded-full bg-red-600 px-1.5 text-[11px] font-bold text-white">
              {tab.alert > 99 ? "99+" : tab.alert}
              <span className="sr-only"> unread</span>
            </span>
          )}
        </button>
      ))}
    </div>
  );
}
