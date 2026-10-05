import React, { useEffect, useMemo, useState } from "react";
import { Search, Filter, PlayCircle, Clock, Wallet } from "lucide-react";
import { motion } from "framer-motion";
import { Link } from "react-router-dom";
import { Skeleton } from "@/components/ui/skeleton";
import { formatDuration, formatMoney, lectureApi } from "@/lib/lectures";

export default function MyCourses() {
  const [courses, setCourses] = useState(null);
  const [error, setError] = useState(null);
  const [search, setSearch] = useState("");
  const [boardFilter, setBoardFilter] = useState("");
  const [subjectFilter, setSubjectFilter] = useState("");

  useEffect(() => {
    lectureApi("/api/student/recorded-courses")
      .then((data) => setCourses(data.courses))
      .catch((err) => setError(err.message));
  }, []);

  const boards = useMemo(() => [...new Set((courses || []).map((c) => c.board).filter(Boolean))].sort(), [courses]);
  const subjects = useMemo(() => [...new Set((courses || []).map((c) => c.subject).filter(Boolean))].sort(), [courses]);

  const filteredCourses = (courses || []).filter((course) => {
    const matchesSearch = course.title.toLowerCase().includes(search.toLowerCase());
    const matchesBoard = boardFilter ? course.board === boardFilter : true;
    const matchesSubject = subjectFilter ? course.subject === subjectFilter : true;
    return matchesSearch && matchesBoard && matchesSubject;
  });

  return (
    <div className="max-w-6xl mx-auto px-6 pt-6 pb-10">
      {/* Header */}
      <motion.div
        className="text-center mb-8"
        initial={{ opacity: 0, y: -30 }}
        animate={{ opacity: 1, y: 0 }}
        transition={{ duration: 0.5 }}
      >
        <h1 className="text-3xl font-extrabold text-gray-800 tracking-tight">Recorded Courses</h1>
        <p className="text-gray-500 mt-2 text-base max-w-2xl mx-auto">
          Pay only for what you watch - lectures are charged from your wallet every 30 seconds while playing.
        </p>
      </motion.div>

      {/* Filters */}
      <motion.div
        className="bg-white/90 backdrop-blur border border-gray-200 shadow-sm rounded-xl p-4 mb-8 max-w-3xl mx-auto"
        initial={{ opacity: 0, y: 20 }}
        animate={{ opacity: 1, y: 0 }}
        transition={{ duration: 0.6, delay: 0.2 }}
      >
        <h2 className="text-base font-semibold text-gray-700 mb-3 flex items-center gap-2">
          <Filter className="w-4 h-4 text-teal-600" />
          Filters
        </h2>

        <div className="flex flex-col md:flex-row items-center gap-4 w-full">
          <div className="relative w-full flex-[2]">
            <Search className="absolute left-3 top-2.5 text-gray-400 w-4 h-4" />
            <input
              type="text"
              placeholder="Search courses..."
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              className="w-full pl-9 pr-3 py-2 text-sm rounded-lg border border-gray-200 focus:ring-2 focus:ring-teal-500 outline-none transition"
            />
          </div>

          <div className="w-full flex-1">
            <select
              value={boardFilter}
              onChange={(e) => setBoardFilter(e.target.value)}
              className="w-full px-3 py-2 text-sm rounded-lg border border-gray-200 focus:ring-2 focus:ring-teal-500 outline-none transition cursor-pointer bg-white text-gray-700"
            >
              <option value="">All Boards</option>
              {boards.map((b) => <option key={b} value={b}>{b}</option>)}
            </select>
          </div>

          <div className="w-full flex-1">
            <select
              value={subjectFilter}
              onChange={(e) => setSubjectFilter(e.target.value)}
              className="w-full px-3 py-2 text-sm rounded-lg border border-gray-200 focus:ring-2 focus:ring-teal-500 outline-none transition cursor-pointer bg-white text-gray-700"
            >
              <option value="">All Subjects</option>
              {subjects.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
          </div>
        </div>
      </motion.div>

      {error && (
        <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-4 py-3 mb-6 max-w-3xl mx-auto">{error}</div>
      )}

      {/* Courses Grid */}
      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
        {!courses && !error &&
          [1, 2, 3].map((i) => <Skeleton key={i} className="h-80 w-full rounded-xl" />)}

        {courses && filteredCourses.length > 0 &&
          filteredCourses.map((course, idx) => (
            <motion.div
              key={course.id}
              className="bg-white rounded-xl shadow hover:shadow-lg transition overflow-hidden relative border border-gray-100 flex flex-col"
              initial={{ opacity: 0, scale: 0.95 }}
              animate={{ opacity: 1, scale: 1 }}
              transition={{ duration: 0.3, delay: Math.min(idx, 8) * 0.05 }}
              whileHover={{ y: -5 }}
            >
              <Link to={`/course/${course.id}`}>
                {course.thumbnail_url ? (
                  <img src={course.thumbnail_url} alt={course.title} className="w-full h-44 object-cover" />
                ) : (
                  <div className="w-full h-44 bg-gradient-to-br from-teal-600 to-indigo-600 flex items-center justify-center">
                    <PlayCircle className="w-14 h-14 text-white/80" />
                  </div>
                )}
              </Link>

              <div className="p-5 flex flex-col flex-1">
                <div className="flex flex-wrap items-center gap-2 mb-3">
                  {course.subject && (
                    <span className="bg-teal-50 text-teal-700 font-semibold text-xs px-2.5 py-1 rounded-md border border-teal-100">{course.subject}</span>
                  )}
                  {course.board && (
                    <span className="bg-indigo-50 text-indigo-700 font-semibold text-xs px-2.5 py-1 rounded-md border border-indigo-100">
                      {course.board} {course.grade}
                    </span>
                  )}
                </div>

                <Link to={`/course/${course.id}`}>
                  <h3 className="font-bold text-lg text-gray-900 mb-3 line-clamp-2 hover:text-indigo-600 transition-colors">
                    {course.title}
                  </h3>
                </Link>

                <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-500 mb-4">
                  <span className="flex items-center gap-1"><PlayCircle className="w-3.5 h-3.5" /> {course.videos_count} lectures</span>
                  {course.total_seconds > 0 && (
                    <span className="flex items-center gap-1"><Clock className="w-3.5 h-3.5" /> {formatDuration(course.total_seconds)}</span>
                  )}
                  <span className="flex items-center gap-1">
                    <Wallet className="w-3.5 h-3.5" />
                    {course.per_minute_cost > 0 ? `${formatMoney(course.per_minute_cost)} / min` : "Free"}
                  </span>
                </div>

                <div className="flex items-center justify-between mt-auto pt-4 border-t border-gray-100/80 text-sm text-gray-500">
                  <div className="flex items-center gap-2">
                    <div className="w-6 h-6 rounded-full bg-gray-200 flex items-center justify-center text-[10px] text-gray-600 font-bold">
                      {(course.teacher || "?").charAt(0)}
                    </div>
                    <span className="font-medium text-gray-700">{course.teacher || "Al Mairaaj"}</span>
                  </div>
                </div>
              </div>
            </motion.div>
          ))}

        {courses && filteredCourses.length === 0 && (
          <p className="text-gray-500 text-center col-span-full">
            {courses.length === 0 ? "No recorded courses are available yet." : "No courses found matching your search."}
          </p>
        )}
      </div>
    </div>
  );
}
