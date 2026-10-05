import React, { useCallback, useEffect, useRef, useState } from "react";
import { motion } from "framer-motion";
import { User, GraduationCap, Clock, ArrowLeft, Play, Loader2, Wallet, CheckCircle2, XCircle, ListChecks, AlertTriangle } from "lucide-react";
import ReactPlayer from "react-player";
import { Link, useParams } from "react-router-dom";
import { Skeleton } from "@/components/ui/skeleton";
import { formatDuration, formatMoney, lectureApi } from "@/lib/lectures";

const NATIVE_PROVIDERS = ["local", "upload"];

const Video = () => {
    const { id } = useParams();

    const [data, setData] = useState(null);
    const [error, setError] = useState(null);

    // Player / session
    const playerRef = useRef(null);
    const sessionRef = useRef(null);
    const [playerKey, setPlayerKey] = useState(0);
    const [mounted, setMounted] = useState(false);
    const [playing, setPlaying] = useState(false);
    const [starting, setStarting] = useState(false);
    const startingRef = useRef(false);
    const [blocked, setBlocked] = useState(null); // { reason: "balance" | "expired" | "error", message }
    const [finished, setFinished] = useState(false);
    const resumeAtRef = useRef(0);
    const lastTimeRef = useRef(0);

    // Billing
    const [balance, setBalance] = useState(null);
    const [spent, setSpent] = useState(0);
    const spentBeforeRef = useRef(0);
    const [nextChargeIn, setNextChargeIn] = useState(null);
    const watchedMsRef = useRef(0);
    const lastWallRef = useRef(null);
    const chargingRef = useRef(false);

    // In-video questions
    const answeredRef = useRef(new Set());
    const activeQuestionRef = useRef(null);
    const [activeQuestion, setActiveQuestion] = useState(null);
    const [selected, setSelected] = useState(null);
    const [result, setResult] = useState(null);
    const [answering, setAnswering] = useState(false);

    const blockSeconds = data?.billing.block_seconds ?? 30;
    const blockCost = data?.billing.block_cost ?? 0;
    const isNative = NATIVE_PROVIDERS.includes(data?.video.provider);

    // ---- load lecture, reset everything when switching lectures ----
    useEffect(() => {
        setData(null);
        setError(null);
        setMounted(false);
        setPlaying(false);
        setBlocked(null);
        setFinished(false);
        setActiveQuestion(null);
        activeQuestionRef.current = null;
        answeredRef.current = new Set();
        resumeAtRef.current = 0;
        lastTimeRef.current = 0;
        spentBeforeRef.current = 0;
        setSpent(0);
        setNextChargeIn(null);

        lectureApi(`/api/student/lectures/${id}`)
            .then((json) => {
                setData(json);
                setBalance(json.billing.balance);
            })
            .catch((err) => setError(err.status === 404 ? "This lecture is not available." : err.message));
    }, [id]);

    // ---- close the viewing session when leaving the lecture or the page ----
    const endSession = useCallback(() => {
        const token = sessionRef.current;
        if (!token) return;
        sessionRef.current = null;
        lectureApi(`/api/student/lecture-sessions/${token}/end`, { method: "POST", keepalive: true }).catch(() => {});
    }, []);

    useEffect(() => {
        window.addEventListener("pagehide", endSession);
        return () => {
            window.removeEventListener("pagehide", endSession);
            endSession();
        };
    }, [id, endSession]);

    // ---- start: charges the first 30 seconds immediately ----
    const startWatching = async () => {
        if (startingRef.current) return;
        startingRef.current = true;
        setStarting(true);
        setBlocked(null);
        setFinished(false);

        try {
            const s = await lectureApi(`/api/student/lectures/${id}/start`, { method: "POST" });

            spentBeforeRef.current = spent;
            sessionRef.current = s.session_token;
            setSpent(spent + s.amount_charged);
            setBalance(s.balance);

            watchedMsRef.current = 0;
            lastWallRef.current = null;
            resumeAtRef.current = lastTimeRef.current;

            // Fresh player so the private stream is requested under the new session.
            setPlayerKey((k) => k + 1);
            setMounted(true);
            setPlaying(true);
        } catch (err) {
            setPlaying(false);
            setBlocked({ reason: err.status === 402 ? "balance" : "error", message: err.message });
        } finally {
            startingRef.current = false;
            setStarting(false);
        }
    };

    // ---- every further 30 seconds of playback ----
    const chargeNextBlock = async () => {
        if (chargingRef.current || !sessionRef.current) return false;
        chargingRef.current = true;

        try {
            const s = await lectureApi(`/api/student/lecture-sessions/${sessionRef.current}/tick`, { method: "POST" });
            watchedMsRef.current = Math.max(0, watchedMsRef.current - blockSeconds * 1000);
            setSpent(spentBeforeRef.current + s.amount_charged);
            setBalance(s.balance);
            return true;
        } catch (err) {
            setPlaying(false);
            if (err.status === 410) {
                sessionRef.current = null;
                setBlocked({ reason: "expired", message: err.message });
            } else {
                setBlocked({ reason: err.status === 402 ? "balance" : "error", message: err.message });
            }
            return false;
        } finally {
            chargingRef.current = false;
        }
    };

    // Count real playing time (wall clock, so background-tab timer throttling
    // can't skip charges) and charge each time another 30 seconds is used up.
    useEffect(() => {
        const timer = setInterval(() => {
            const now = Date.now();
            const counting = playing && sessionRef.current && !activeQuestionRef.current;

            if (!counting) {
                lastWallRef.current = null;
                return;
            }

            if (lastWallRef.current) watchedMsRef.current += now - lastWallRef.current;
            lastWallRef.current = now;

            const remaining = blockSeconds * 1000 - watchedMsRef.current;
            setNextChargeIn(Math.max(0, Math.ceil(remaining / 1000)));

            if (remaining <= 0) chargeNextBlock();
        }, 1000);

        return () => clearInterval(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [playing, blockSeconds]);

    const continueAfterBlock = async () => {
        if (blocked?.reason === "balance" && sessionRef.current) {
            // Session still open - pay for the block that was due, then resume.
            if (await chargeNextBlock()) {
                setBlocked(null);
                setPlaying(true);
            }
            return;
        }
        startWatching();
    };

    // ---- native <video> follows the `playing` state ----
    useEffect(() => {
        const el = playerRef.current;
        if (!el || !isNative) return;
        if (playing && el.paused) el.play().catch(() => setPlaying(false));
        if (!playing && !el.paused) el.pause();
    }, [playing, isNative, playerKey]);

    // ---- player events ----
    const onPlay = () => {
        if (!sessionRef.current) {
            setPlaying(false);
            startWatching();
            return;
        }
        if (activeQuestionRef.current || blocked) {
            setPlaying(false);
            playerRef.current?.pause?.();
            return;
        }
        setPlaying(true);
    };

    const onPause = () => setPlaying(false);

    const onTimeUpdate = (e) => {
        const t = e.currentTarget?.currentTime ?? 0;
        lastTimeRef.current = t;

        if (activeQuestionRef.current) return;

        const due = (data?.video.questions || []).find(
            (q) => !answeredRef.current.has(q.id) && t >= q.trigger_at_seconds
        );

        if (due) {
            activeQuestionRef.current = due;
            setActiveQuestion(due);
            setSelected(null);
            setResult(null);
            setPlaying(false);
            playerRef.current?.pause?.();
        }
    };

    const onLoadedMetadata = (e) => {
        if (resumeAtRef.current > 0) {
            e.currentTarget.currentTime = resumeAtRef.current;
        }
    };

    const onEnded = () => {
        setPlaying(false);
        setFinished(true);
        setMounted(false);
        lastTimeRef.current = 0;
        setNextChargeIn(null);
        endSession();
    };

    const onError = () => {
        // Most likely the private stream refused a request because the session
        // went stale (long pause) - ask the student to continue, which starts
        // a new paid session from the same position.
        if (!mounted) return;
        setPlaying(false);
        sessionRef.current = null;
        setBlocked({ reason: "expired", message: "Playback was interrupted. Press continue to resume where you left off." });
    };

    // ---- questions ----
    const submitAnswer = async () => {
        if (!selected || answering) return;
        setAnswering(true);
        try {
            const res = await lectureApi(`/api/student/lecture-questions/${activeQuestion.id}/answer`, {
                method: "POST",
                body: { option: selected },
            });
            setResult(res);
        } catch (err) {
            setResult({ error: err.message });
        } finally {
            setAnswering(false);
        }
    };

    const closeQuestion = () => {
        answeredRef.current.add(activeQuestion.id);
        activeQuestionRef.current = null;
        setActiveQuestion(null);
        setPlaying(true);
    };

    // ---- render ----
    if (error) {
        return (
            <div className="max-w-5xl mx-auto px-4 py-10">
                <div className="bg-red-50 text-red-700 border border-red-200 rounded-lg px-4 py-3">{error}</div>
                <Link to="/courses" className="inline-block mt-4 text-indigo-600">Back to courses</Link>
            </div>
        );
    }

    if (!data) {
        return (
            <div className="max-w-[1400px] mx-auto px-4 py-6 grid lg:grid-cols-3 gap-6">
                <Skeleton className="lg:col-span-2 aspect-video w-full rounded-2xl" />
                <Skeleton className="h-96 w-full rounded-xl" />
            </div>
        );
    }

    const { video, course, playlist, billing } = data;
    const isFree = billing.per_minute_cost <= 0;
    const lowBalance = !isFree && balance !== null && balance < blockCost;

    return (
        <div className="bg-gray-50 min-h-screen py-6">
            <div className="max-w-[1400px] mx-auto px-4">
                <Link to={`/course/${course.id}`} className="inline-flex items-center gap-2 text-indigo-600 mb-4">
                    <ArrowLeft className="w-4 h-4" /> Back to {course.title}
                </Link>

                <div className="grid lg:grid-cols-3 gap-6">
                    {/* LEFT */}
                    <div className="lg:col-span-2 space-y-4">
                        <motion.div
                            key={video.id}
                            initial={{ opacity: 0, y: 10 }}
                            animate={{ opacity: 1, y: 0 }}
                            transition={{ duration: 0.3 }}
                            className="bg-black aspect-video rounded-2xl overflow-hidden relative shadow-xl border border-gray-200"
                        >
                            {mounted && (isNative ? (
                                <video
                                    key={playerKey}
                                    ref={playerRef}
                                    src={video.src}
                                    controls
                                    controlsList="nodownload noremoteplayback"
                                    disablePictureInPicture
                                    playsInline
                                    onContextMenu={(e) => e.preventDefault()}
                                    onPlay={onPlay}
                                    onPause={onPause}
                                    onTimeUpdate={onTimeUpdate}
                                    onLoadedMetadata={onLoadedMetadata}
                                    onEnded={onEnded}
                                    onError={onError}
                                    className="w-full h-full object-contain"
                                />
                            ) : (
                                <ReactPlayer
                                    key={playerKey}
                                    ref={playerRef}
                                    src={video.src}
                                    playing={playing}
                                    controls
                                    width="100%"
                                    height="100%"
                                    onPlay={onPlay}
                                    onPause={onPause}
                                    onTimeUpdate={onTimeUpdate}
                                    onLoadedMetadata={onLoadedMetadata}
                                    onEnded={onEnded}
                                />
                            ))}

                            {/* Start screen: nothing loads (or is charged) until play is pressed */}
                            {!mounted && !blocked && (
                                <div className="absolute inset-0 flex flex-col items-center justify-center gap-4 bg-gradient-to-br from-gray-900 to-indigo-950 text-center px-6">
                                    {lowBalance ? (
                                        <>
                                            <Wallet className="w-12 h-12 text-amber-400" />
                                            <p className="text-white text-lg font-semibold">Your wallet balance is too low to start this lecture</p>
                                            <p className="text-gray-300 text-sm">Each 30 seconds costs {formatMoney(blockCost)}. Balance: {formatMoney(balance)}</p>
                                            <Link to="/top-up" className="bg-teal-500 hover:bg-teal-600 text-white font-semibold px-5 py-2.5 rounded-lg">Top up wallet</Link>
                                        </>
                                    ) : (
                                        <>
                                            <button
                                                onClick={startWatching}
                                                disabled={starting}
                                                className="bg-white/90 p-5 rounded-full shadow-[0_4px_30px_rgba(0,0,0,0.5)] transition-transform hover:scale-110 disabled:opacity-60"
                                                aria-label="Start lecture"
                                            >
                                                {starting ? <Loader2 className="w-10 h-10 text-gray-900 animate-spin" /> : <Play className="text-gray-900 w-10 h-10 fill-current ml-1" />}
                                            </button>
                                            <p className="text-white font-semibold">{finished ? "Watch again" : "Start lecture"}</p>
                                            <p className="text-gray-300 text-sm max-w-md">
                                                {isFree
                                                    ? "This lecture is free."
                                                    : `${formatMoney(blockCost)} is deducted when you press play, then ${formatMoney(blockCost)} every 30 seconds while the lecture plays.`}
                                            </p>
                                        </>
                                    )}
                                </div>
                            )}

                            {/* Blocked: out of balance / session expired */}
                            {blocked && (
                                <div className="absolute inset-0 z-20 flex flex-col items-center justify-center gap-3 bg-black/80 text-center px-6">
                                    <AlertTriangle className="w-10 h-10 text-amber-400" />
                                    <p className="text-white font-semibold max-w-md">{blocked.message}</p>
                                    <div className="flex flex-wrap justify-center gap-2 mt-1">
                                        {blocked.reason === "balance" && (
                                            <Link to="/top-up" className="bg-teal-500 hover:bg-teal-600 text-white font-semibold px-4 py-2 rounded-lg text-sm">
                                                Top up wallet
                                            </Link>
                                        )}
                                        <button
                                            onClick={continueAfterBlock}
                                            disabled={starting}
                                            className="bg-white hover:bg-gray-100 text-gray-900 font-semibold px-4 py-2 rounded-lg text-sm disabled:opacity-60"
                                        >
                                            {blocked.reason === "balance" ? "I've topped up - continue" : "Continue"}
                                        </button>
                                    </div>
                                </div>
                            )}

                            {/* In-video question */}
                            {activeQuestion && (
                                <div className="absolute inset-0 z-30 flex items-center justify-center bg-black/75 p-4 overflow-y-auto">
                                    <div className="w-full max-w-lg bg-white rounded-xl p-5 shadow-2xl">
                                        <div className="flex items-center gap-2 text-xs font-semibold text-indigo-600 uppercase tracking-wide mb-2">
                                            <ListChecks className="w-4 h-4" /> Quick check
                                        </div>
                                        <p className="font-semibold text-gray-900 mb-4">{activeQuestion.question_text}</p>

                                        <div className="space-y-2">
                                            {Object.entries(activeQuestion.options).map(([key, label]) => {
                                                const isCorrect = result && !result.error && key === result.correct_option;
                                                const isWrongPick = result && !result.error && key === selected && !result.correct;
                                                return (
                                                    <button
                                                        key={key}
                                                        disabled={!!result && !result.error}
                                                        onClick={() => setSelected(key)}
                                                        className={`w-full text-left px-4 py-2.5 rounded-lg border text-sm transition-colors ${
                                                            isCorrect
                                                                ? "border-green-500 bg-green-50 text-green-800"
                                                                : isWrongPick
                                                                    ? "border-red-400 bg-red-50 text-red-700"
                                                                    : selected === key
                                                                        ? "border-indigo-500 bg-indigo-50"
                                                                        : "border-gray-200 hover:bg-gray-50"
                                                        }`}
                                                    >
                                                        <span className="font-semibold mr-2">{key.toUpperCase()}.</span>{label}
                                                    </button>
                                                );
                                            })}
                                        </div>

                                        {result && !result.error && (
                                            <div className={`mt-4 flex items-start gap-2 text-sm ${result.correct ? "text-green-700" : "text-red-700"}`}>
                                                {result.correct ? <CheckCircle2 className="w-5 h-5 flex-shrink-0" /> : <XCircle className="w-5 h-5 flex-shrink-0" />}
                                                <div>
                                                    <p className="font-semibold">{result.correct ? "Correct!" : "Not quite."}</p>
                                                    {result.explanation && <p className="text-gray-600 mt-1">{result.explanation}</p>}
                                                </div>
                                            </div>
                                        )}
                                        {result?.error && <p className="mt-3 text-sm text-red-600">{result.error}</p>}

                                        <div className="flex justify-end mt-5">
                                            {result && !result.error ? (
                                                <button onClick={closeQuestion} className="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2 rounded-lg text-sm">
                                                    Continue watching
                                                </button>
                                            ) : (
                                                <button
                                                    onClick={submitAnswer}
                                                    disabled={!selected || answering}
                                                    className="bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2 rounded-lg text-sm disabled:opacity-50"
                                                >
                                                    {answering ? "Checking..." : "Submit answer"}
                                                </button>
                                            )}
                                        </div>
                                        <p className="text-xs text-gray-400 mt-3">The lecture is paused - no charges while you answer.</p>
                                    </div>
                                </div>
                            )}
                        </motion.div>

                        {/* Billing status */}
                        <div className="bg-white rounded-xl px-4 py-3 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-gray-600 border border-gray-100">
                            <span className="flex items-center gap-1.5">
                                <Wallet className="w-4 h-4 text-teal-600" />
                                Balance: <strong className={lowBalance ? "text-red-600" : "text-gray-900"}>{formatMoney(balance)}</strong>
                            </span>
                            {!isFree && <span>Spent on this lecture: <strong className="text-gray-900">{formatMoney(spent)}</strong></span>}
                            {!isFree && <span>Rate: {formatMoney(blockCost)} / 30 sec</span>}
                            {!isFree && sessionRef.current && nextChargeIn !== null && (
                                <span className="text-gray-400">{playing ? `Next charge in ${nextChargeIn}s` : "Paused - not charging"}</span>
                            )}
                        </div>

                        {/* Title */}
                        <div className="bg-white p-4 rounded-xl">
                            <h1 className="text-xl font-bold">{video.title}</h1>
                            <div className="flex flex-wrap gap-4 text-sm text-gray-500 mt-2">
                                {course.teacher && <span className="flex items-center gap-1"><User size={16} /> {course.teacher}</span>}
                                <span className="flex items-center gap-1"><Clock size={16} /> {formatDuration(video.duration_seconds)}</span>
                                {video.questions.length > 0 && (
                                    <span className="flex items-center gap-1"><ListChecks size={16} /> {video.questions.length} in-video questions</span>
                                )}
                            </div>
                            {video.description && <p className="text-gray-600 text-sm mt-3 whitespace-pre-line">{video.description}</p>}
                        </div>
                    </div>

                    {/* RIGHT PLAYLIST */}
                    <div className="bg-white rounded-xl overflow-hidden self-start">
                        <div className="p-4 border-b font-bold flex items-center gap-2">
                            <GraduationCap className="w-5 h-5" /> Lectures
                        </div>

                        {playlist.map((item, idx) => {
                            const isActive = item.id === video.id;
                            return (
                                <Link
                                    key={item.id}
                                    to={`/video/${item.id}`}
                                    className={`flex items-center gap-3 p-3 border-b ${isActive ? "bg-indigo-50" : "hover:bg-gray-50"}`}
                                >
                                    <div className="w-20 h-12 rounded bg-gradient-to-br from-teal-600 to-indigo-600 flex items-center justify-center flex-shrink-0">
                                        <Play className="w-5 h-5 text-white fill-current" />
                                    </div>
                                    <div className="min-w-0">
                                        <h4 className={`text-sm font-semibold truncate ${isActive ? "text-indigo-700" : ""}`}>
                                            {idx + 1}. {item.title}
                                        </h4>
                                        <p className="text-xs text-gray-500">{formatDuration(item.duration_seconds)}</p>
                                    </div>
                                </Link>
                            );
                        })}
                    </div>
                </div>
            </div>
        </div>
    );
};

export default Video;
