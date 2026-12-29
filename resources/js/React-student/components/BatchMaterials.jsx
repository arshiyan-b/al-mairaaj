import React, { useState } from "react";
import { Download, ExternalLink, FileText, Play, Video, X } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import { materialsUrl, usePageData } from "@/lib/pageData";
import { formatSize, kindOf } from "../../shared/batchMaterials";
import { Button } from "./shared/Button";
import Notice from "./shared/Notice";

// Videos and documents the teacher shared with a batch ("batches/4") or a class ("live-classes/9").
export default function BatchMaterials({ owner }) {
  const { data, error, retry } = usePageData(materialsUrl(owner));
  const [playing, setPlaying] = useState(null);

  if (error) return <Notice title={error} onRetry={retry} />;
  if (!data) return <Skeleton className="h-64 rounded-xl" role="status" aria-label="Loading the materials" />;
  if (data.materials.length === 0) {
    return <Notice title="No materials yet" text="Videos, notes and other files from your teacher will be here." />;
  }

  const groups = [
    { title: "Videos", items: data.materials.filter((m) => m.type === "video") },
    { title: "Documents", items: data.materials.filter((m) => m.type !== "video") },
  ].filter((group) => group.items.length > 0);

  return (
    <div className="space-y-8">
      {groups.map(({ title, items }) => (
        <section key={title}>
          <h2 className="mb-3 text-lg font-semibold text-gray-900">{title}</h2>
          <ul className="divide-y divide-gray-200 overflow-hidden rounded-xl border border-gray-200 bg-white">
            {items.map((m) => (
              <Material key={m.id} item={m} open={playing === m.id} onToggle={() => setPlaying(playing === m.id ? null : m.id)} />
            ))}
          </ul>
        </section>
      ))}
    </div>
  );
}

function Material({ item, open, onToggle }) {
  const [failed, setFailed] = useState(false);
  const isVideo = item.type === "video";
  const Icon = isVideo ? Video : FileText;

  return (
    <li className="px-4 py-4 sm:px-5">
      <div className="flex flex-wrap items-center gap-x-4 gap-y-3">
        <span className="flex h-11 w-11 flex-shrink-0 items-center justify-center rounded-lg bg-teal-50 text-teal-800" aria-hidden="true">
          <Icon className="h-5 w-5" />
        </span>
        <div className="min-w-0 flex-1 basis-44">
          <h3 className="break-words font-medium text-gray-900">{item.title}</h3>
          <p className="mt-0.5 text-sm text-gray-600">
            {isVideo ? `Added ${item.uploaded_at}` : `${kindOf(item)}, ${formatSize(item.file_size)}. Added ${item.uploaded_at}`}
          </p>
        </div>
        <div className="ml-[3.75rem] flex flex-wrap gap-2 sm:ml-0">
          {isVideo ? (
            <Button size="sm" variant={open ? "outline" : "default"} onClick={() => { setFailed(false); onToggle(); }} aria-expanded={open}>
              {open ? <X className="h-4 w-4" /> : <Play className="h-4 w-4" />} {open ? "Close" : "Watch"}
            </Button>
          ) : (
            <>
              {item.viewable && (
                <Button size="sm" asChild>
                  <a href={item.url} target="_blank" rel="noopener"><ExternalLink className="h-4 w-4" /> Open</a>
                </Button>
              )}
              <Button size="sm" variant={item.viewable ? "outline" : "default"} asChild>
                <a href={`${item.url}?download=1`}><Download className="h-4 w-4" /> Download</a>
              </Button>
            </>
          )}
        </div>
      </div>

      {open &&
        (failed ? (
          <p role="alert" className="mt-4 text-sm text-red-700">The video couldn't be played. Check your connection, then close it and try again.</p>
        ) : (
          <video
            src={item.url}
            controls
            autoPlay
            playsInline
            controlsList="nodownload"
            onContextMenu={(e) => e.preventDefault()}
            onError={() => setFailed(true)}
            className="mt-4 aspect-video w-full rounded-lg bg-black"
          />
        ))}
    </li>
  );
}
