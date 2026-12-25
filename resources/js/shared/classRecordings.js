import { request, uploadFile } from "./uploads";

export { formatSize, timeLeft } from "./uploads";

export const loadRecordings = (classId) => request(`/api/live-classes/${classId}/recordings`);
export const deleteRecording = (id) => request(`/api/class-recordings/${id}`, { method: "DELETE" });

export const uploadRecording = (classId, file, title, options) =>
  uploadFile({ startUrl: `/api/live-classes/${classId}/recordings`, pieceUrl: (id) => `/api/class-recordings/${id}/chunk` }, file, title, options);
