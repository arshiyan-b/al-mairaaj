import React, { useState } from "react";
import { Loader2, Video } from "lucide-react";
import { Button } from "../shared/Button";
import { withCsrfHeaders } from "@/lib/csrf";

export default function JoinButton({ classId, label = "Join class", className = "", size = "sm" }) {
  const [joining, setJoining] = useState(false);
  const [error, setError] = useState(null);

  const join = async () => {
    setJoining(true);
    setError(null);
    // Opened before waiting for the server: phones block tabs opened later.
    const tab = window.open("", "_blank");

    try {
      const res = await fetch("/meeting/join", {
        method: "POST",
        headers: withCsrfHeaders(),
        credentials: "same-origin",
        body: JSON.stringify({ live_class_id: classId }),
      });
      const data = await res.json().catch(() => ({}));
      if (!res.ok || !data.meeting_url) throw new Error(data.message || "The meeting couldn't be opened. Please try again.");

      if (tab) {
        tab.opener = null;
        tab.location.href = data.meeting_url;
      } else {
        window.location.href = data.meeting_url;
      }
    } catch (err) {
      tab?.close();
      setError(err instanceof TypeError ? "No connection. Check your internet and try again." : err.message);
    } finally {
      setJoining(false);
    }
  };

  return (
    <div>
      <Button size={size} onClick={join} disabled={joining} className={className}>
        {joining ? <Loader2 className="h-4 w-4 animate-spin" /> : <Video className="h-4 w-4" />}
        {joining ? "Opening..." : label}
      </Button>
      {error && <p role="alert" className="mt-2 max-w-60 text-xs text-red-700">{error}</p>}
    </div>
  );
}
