import React from "react";
import { getClassLabel, getClasses } from "@/lib/subjectLabel";

// One line per class a batch or live class is for.
export default function ClassList({ item, className = "" }) {
  const classes = getClasses(item);
  if (classes.length === 0) return null;

  return (
    <ul className={className}>
      {classes.map((subject) => (
        <li key={subject.id}>{getClassLabel(subject)}</li>
      ))}
    </ul>
  );
}
