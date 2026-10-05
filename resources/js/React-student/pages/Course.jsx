import React, { useEffect, useState } from "react";
import { motion } from "framer-motion";
import { BookOpen, User, GraduationCap, PlayCircle, Clock, ListChecks, Wallet } from "lucide-react";
import { Link, useParams } from "react-router-dom";
import { Skeleton } from "@/components/ui/skeleton";
import { formatDuration, formatMoney, lectureApi } from "@/lib/lectures";

const Course = () => {
    const { id } = useParams();
    const [course, setCourse] = useState(null);
    const [error, setError] = useState(null);

    useEffect(() => {
        lectureApi(`/api/student/recorded-courses/${id}`)
            .then((data) => setCourse(data.course))
            .catch((err) => setError(err.status === 404 ? "This course is not available." : err.message));
    }, [id]);

    if (error) {
        return (
            <div className="max-w-5xl mx-auto px-6 py-10">
                <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-4 py-3">{error}</div>
                <Link to="/courses" className="inline-block mt-4 text-indigo-600">Back to courses</Link>
            </div>
        );
    }

    if (!course) {
        return (
            <div className="max-w-5xl mx-auto px-6 py-6 space-y-4">
                <Skeleton className="h-72 w-full rounded-2xl" />
                <Skeleton className="h-40 w-full rounded-2xl" />
            </div>
        );
    }

    const blockCost = course.per_minute_cost / 2;

    return (
        <div className="min-h-screen bg-gray-50 pb-20 font-sans">
            {/* Hero Section */}
            <div
                className="relative h-[420px] w-full bg-cover bg-center flex items-end pb-16 bg-gradient-to-br from-teal-700 to-indigo-800"
                style={course.thumbnail_url ? { backgroundImage: `url('${course.thumbnail_url}')` } : undefined}
            >
                <div className="absolute inset-0 bg-gradient-to-t from-gray-900 via-gray-900/80 to-black/30" />

                <div className="relative z-10 max-w-5xl mx-auto px-6 w-full">
                    <motion.div initial={{ opacity: 0, y: 30 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.4 }}>
                        <div className="flex flex-wrap items-center gap-3 mb-5">
                            {course.subject_full && (
                                <span className="bg-teal-500 text-white text-xs font-bold px-4 py-1.5 rounded-full uppercase tracking-wider shadow-sm">
                                    {course.subject_full}
                                </span>
                            )}
                            {course.board && (
                                <span className="bg-indigo-500 text-white text-xs font-bold px-4 py-1.5 rounded-full uppercase tracking-wider shadow-sm">
                                    {course.board} {course.grade}
                                </span>
                            )}
                        </div>

                        <h1 className="text-4xl md:text-5xl font-extrabold text-white mb-6 leading-tight drop-shadow-lg text-balance">
                            {course.title}
                        </h1>

                        <div className="flex flex-wrap items-center gap-x-8 gap-y-2 text-gray-200 text-sm md:text-base font-medium">
                            {course.teacher && (
                                <div className="flex items-center gap-2.5">
                                    <User className="w-5 h-5 text-teal-400" />
                                    <span>{course.teacher}</span>
                                </div>
                            )}
                            <div className="flex items-center gap-2.5">
                                <PlayCircle className="w-5 h-5 text-teal-400" />
                                <span>{course.videos.length} Lectures</span>
                            </div>
                            <div className="flex items-center gap-2.5">
                                <Wallet className="w-5 h-5 text-teal-400" />
                                <span>{course.per_minute_cost > 0 ? `${formatMoney(course.per_minute_cost)} per minute` : "Free"}</span>
                            </div>
                        </div>
                    </motion.div>
                </div>
            </div>

            <div className="max-w-5xl mx-auto px-6 -mt-8 relative z-20 flex flex-col gap-8">
                {course.per_minute_cost > 0 && (
                    <div className="bg-amber-50 border border-amber-200 text-amber-800 rounded-2xl px-6 py-4 text-sm shadow-sm">
                        <strong>How billing works:</strong> when you press play, {formatMoney(blockCost)} is deducted from your
                        wallet for the first 30 seconds, then {formatMoney(blockCost)} for every further 30 seconds you watch.
                        Pausing stops the charges.
                    </div>
                )}

                {course.description && (
                    <motion.div
                        className="bg-white rounded-2xl shadow-md border border-gray-100 p-8 md:p-10"
                        initial={{ opacity: 0, y: 20 }}
                        animate={{ opacity: 1, y: 0 }}
                        transition={{ duration: 0.6, delay: 0.2 }}
                    >
                        <h2 className="text-2xl font-bold text-gray-900 mb-4 flex items-center gap-3">
                            <BookOpen className="w-6 h-6 text-indigo-600" />
                            Course Description
                        </h2>
                        <p className="text-gray-600 leading-relaxed text-base md:text-lg whitespace-pre-line">{course.description}</p>
                    </motion.div>
                )}

                <motion.div
                    className="bg-white rounded-2xl shadow-md border border-gray-100 p-8 md:p-10 mb-8"
                    initial={{ opacity: 0, y: 20 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{ duration: 0.6, delay: 0.3 }}
                >
                    <h2 className="text-2xl font-bold text-gray-900 mb-6 flex items-center gap-3">
                        <GraduationCap className="w-6 h-6 text-indigo-600" />
                        Lectures
                    </h2>

                    {course.videos.length === 0 && <p className="text-gray-500">No lectures have been published yet.</p>}

                    <div className="flex flex-col gap-4">
                        {course.videos.map((video, idx) => (
                            <motion.div
                                key={video.id}
                                initial={{ opacity: 0, x: -20 }}
                                animate={{ opacity: 1, x: 0 }}
                                transition={{ duration: 0.4, delay: 0.4 + Math.min(idx, 8) * 0.05 }}
                            >
                                <Link
                                    to={`/video/${video.id}`}
                                    className="flex items-center gap-4 md:gap-6 p-4 rounded-xl border border-gray-100 bg-white transition-all duration-300 hover:border-indigo-100 hover:shadow-md group"
                                >
                                    <div className="relative w-28 sm:w-40 h-20 sm:h-24 rounded-xl overflow-hidden flex-shrink-0 bg-gradient-to-br from-teal-600 to-indigo-600 flex items-center justify-center">
                                        <PlayCircle className="w-10 h-10 text-white" />
                                        {video.duration_seconds > 0 && (
                                            <div className="absolute bottom-1.5 right-1.5 bg-black/80 text-white text-[10px] font-semibold px-2 py-0.5 rounded shadow">
                                                {formatDuration(video.duration_seconds)}
                                            </div>
                                        )}
                                    </div>

                                    <div className="flex-1 min-w-0">
                                        <h3 className="font-semibold text-lg mb-2 truncate text-gray-900 group-hover:text-indigo-600 transition-colors">
                                            {idx + 1}. {video.title}
                                        </h3>
                                        <div className="flex flex-wrap items-center gap-4 text-sm text-gray-500">
                                            <span className="flex items-center gap-1.5">
                                                <Clock className="w-4 h-4" />
                                                {formatDuration(video.duration_seconds)}
                                            </span>
                                            {video.questions_count > 0 && (
                                                <span className="flex items-center gap-1.5">
                                                    <ListChecks className="w-4 h-4" />
                                                    {video.questions_count} in-video question{video.questions_count === 1 ? "" : "s"}
                                                </span>
                                            )}
                                        </div>
                                    </div>
                                </Link>
                            </motion.div>
                        ))}
                    </div>
                </motion.div>
            </div>
        </div>
    );
};

export default Course;
