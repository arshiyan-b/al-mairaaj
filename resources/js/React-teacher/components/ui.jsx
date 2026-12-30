import React from "react";
import { Link } from "react-router-dom";
import { ChevronLeft } from "lucide-react";

// The few pieces every teacher page is made of.

const base = "inline-flex items-center justify-center gap-2 rounded-lg text-sm font-medium transition-colors disabled:opacity-50";
export const button = `${base} bg-teal-700 px-4 py-2.5 text-white hover:bg-(--deep)`;
export const quietButton = `${base} border border-gray-300 bg-white px-4 py-2.5 text-gray-800 hover:border-teal-700 hover:text-teal-800`;
export const smallButton = `${base} border border-gray-300 bg-white px-3 py-1.5 text-gray-800 hover:border-teal-700 hover:text-teal-800`;
export const input =
  "w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 outline-none focus:border-teal-700 focus:ring-3 focus:ring-teal-700/15";

export function PageHead({ title, text, back, children }) {
  return (
    <header className="mb-6">
      {back && (
        <Link to={back.to} className="mb-3 inline-flex items-center gap-1 text-sm text-gray-600 hover:text-teal-800">
          <ChevronLeft className="h-4 w-4" /> {back.label}
        </Link>
      )}
      <div className="flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0 flex-1 basis-64">
          <h1 className="break-words text-2xl font-semibold text-gray-900 md:text-3xl">{title}</h1>
          {text && <div className="mt-1.5 max-w-2xl break-words text-gray-600">{text}</div>}
        </div>
        {children && <div className="flex flex-wrap gap-2">{children}</div>}
      </div>
    </header>
  );
}

export function SectionTitle({ title, text, id }) {
  return (
    <div className="mb-3">
      <h2 id={id} className="text-lg font-semibold text-gray-900">{title}</h2>
      {text && <p className="mt-0.5 text-sm text-gray-600">{text}</p>}
    </div>
  );
}

export function Problem({ children }) {
  if (!children) return null;
  return <p role="alert" className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{children}</p>;
}

export function Empty({ title, text }) {
  return (
    <div className="rounded-xl border border-dashed border-gray-300 px-6 py-10 text-center">
      <p className="font-medium text-gray-800">{title}</p>
      {text && <p className="mx-auto mt-1 max-w-md text-sm text-gray-600">{text}</p>}
    </div>
  );
}

export function Field({ label, children, className = "" }) {
  return (
    <label className={`block text-sm font-medium text-gray-800 ${className}`}>
      <span className="mb-1.5 block">{label}</span>
      {children}
    </label>
  );
}
