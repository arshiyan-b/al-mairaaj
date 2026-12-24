export function getSubjectDropdownLabel(subject, boardId, gradeId) {
    const completeName =
        subject.complete_name ||
        [subject.code, subject.name].filter(Boolean).join(" - ");

    const parts = [];

    if (!boardId) parts.push(subject.grade?.board?.name);
    if (!gradeId) parts.push(subject.grade?.name);

    parts.push(completeName);

    return parts.filter(Boolean).join(" • ");
}

// A batch (or live class) can be for several classes at once, e.g. CAIE
// O Level and Pearson IGCSE.
export function getClasses(item) {
    if (item?.curriculum_subjects?.length) return item.curriculum_subjects;
    return item?.curriculum_subject ? [item.curriculum_subject] : [];
}

// "CAIE O Level · 5054 - Physics"
export function getClassLabel(subject) {
    const className = [subject.grade?.board?.name, subject.grade?.name].filter(Boolean).join(" ");
    return [className, subject.complete_name || subject.name].filter(Boolean).join(" · ");
}
