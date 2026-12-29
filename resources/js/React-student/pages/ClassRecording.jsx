import React, { useEffect, useRef, useState } from "react";
import { Link, useLocation, useParams } from "react-router-dom";
import { ArrowLeft, CalendarDays, GraduationCap, Play, VideoOff } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { lectureApi } from "@/lib/lectures";
import { materialsUrl, usePageData } from "@/lib/pageData";
import BatchMaterials from "../components/BatchMaterials";

// The recording of a live class, and the files shared for it. Long classes can have several parts.
export default function ClassRecording() {
  const { id } = useParams();
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [current, setCurrent] = useState(0);
  const [autoPlay, setAutoPlay] = useState(false);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    setData(null);
    setError(null);
    setCurrent(0);
    setAutoPlay(false);
    lectureApi(`/api/live-classes/${id}/recordings`)
      .then(setData)
      .catch((err) => setError(err.status === 404 ? "This class doesn't exist any more." : err.message));
  }, [id]);

  const watch = (index) => {
    setCurrent(index);
    setAutoPlay(true);
    setFailed(false);
  };

  const owner = `live-classes/${id}`;
  const files = usePageData(materialsUrl(owner));
  const hasFiles = files.data?.materials.length > 0;
  const { hash } = useLocation();
  const materialsRef = useRef(null);

  // The "Materials" button leads straight to the files, below the video.
  useEffect(() => {
    if (data && hasFiles && hash === "#materials") materialsRef.current?.scrollIntoView({ block: "start" });
  }, [data, hasFiles, hash]);

  const recordings = data?.recordings ?? [];
  const recording = recordings[current];
  const back = data?.live_class.batch_id ? `/live-classes-batch/${data.live_class.batch_id}` : "/live-classes";

  return (
    <div>
      <div className="mx-auto max-w-4xl">
        <Link to={back} className="mb-5 inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-700">
          <ArrowLeft className="h-4 w-4" /> Back to class schedule
        </Link>

        {!data && !error && (
          <div className="space-y-4">
            <Skeleton className="aspect-video w-full rounded-xl" />
            <Skeleton className="h-7 w-2/3" />
          </div>
        )}

        {data && !recording && hasFiles && <h1 className="break-words text-xl font-semibold text-gray-800 md:text-2xl">{data.live_class.title}</h1>}

        {(error || (data && !recording && !hasFiles)) && (
          <div className="rounded-xl border border-dashed border-gray-200 bg-white/60 px-6 py-14 text-center">
            <VideoOff className="mx-auto h-8 w-8 text-gray-300" />
            <p className="mt-3 text-sm font-medium text-gray-600">{error || "The recording isn't uploaded yet"}</p>
            {!error && <p className="mt-1 text-xs text-gray-400">Your teacher will add it here after the class.</p>}
          </div>
        )}

        {recording && (
          <>
            {failed ? (
              <div className="flex aspect-video w-full flex-col items-center justify-center rounded-xl bg-gray-900 px-6 text-center text-sm text-white">
                <p>The video couldn't be played. Check your connection and try again.</p>
                <button onClick={() => setFailed(false)} className="mt-4 rounded-lg bg-white px-4 py-2 font-medium text-gray-900">
                  Try again
                </button>
              </div>
            ) : (
              <video
                key={recording.id}
                src={recording.stream_url}
                controls
                playsInline
                autoPlay={autoPlay}
                preload="metadata"
                controlsList="nodownload"
                onContextMenu={(e) => e.preventDefault()}
                onError={() => setFailed(true)}
                className="aspect-video w-full rounded-xl bg-black shadow-sm"
              />
            )}

            <h1 className="mt-5 break-words text-xl font-semibold text-gray-800 md:text-2xl">{recording.title}</h1>
            <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-sm text-gray-500">
              {data.live_class.teacher && (
                <span className="flex items-center gap-1.5">
                  <GraduationCap className="h-4 w-4" /> {data.live_class.teacher}
                </span>
              )}
              <span className="flex items-center gap-1.5">
                <CalendarDays className="h-4 w-4" /> Class on {data.live_class.date}
              </span>
            </div>

            {recordings.length > 1 && (
              <div className="mt-6">
                <h2 className="mb-3 text-sm font-semibold text-gray-800">All parts</h2>
                <ul className="space-y-2">
                  {recordings.map((r, index) => (
                    <li key={r.id}>
                      <button
                        onClick={() => watch(index)}
                        aria-current={index === current ? "true" : undefined}
                        className={`flex w-full items-center gap-3 rounded-lg border bg-white px-4 py-3 text-left text-sm transition-colors ${
                          index === current ? "border-teal-500 font-semibold text-teal-700" : "border-gray-200 text-gray-700 hover:border-teal-300"
                        }`}
                      >
                        <Play className="h-4 w-4 flex-shrink-0" />
                        <span className="min-w-0 break-words">{r.title}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </>
        )}

        {data && hasFiles && (
          <section ref={materialsRef} id="materials" className="mt-8 scroll-mt-24">
            <h2 className="mb-4 text-xl font-semibold text-gray-900">Class materials</h2>
            <BatchMaterials owner={owner} />
          </section>
        )}
      </div>
    </div>
  );
}
