import React from "react";
import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { useNow } from "@/lib/classTime";
import MeetingCard from "../components/MeetingCard";
import { useMeetings } from "../lib/meetings";

export default function Meetings() {
  const { data, error } = useMeetings();
  const now = useNow();

  return (
    <div className="mx-auto max-w-4xl">
      <h1 className="text-2xl font-semibold text-gray-900 md:text-3xl">Meetings</h1>
      <p className="mb-6 mt-1 text-gray-500">Meetings the academy has invited you to. You can join 30 minutes before the start.</p>

      {error && <div role="alert" className="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-red-700">{error}</div>}
      {!data && !error && <Skeleton className="h-28 w-full rounded-xl" />}

      {data && (
        <>
          <div className="space-y-3">
            {data.upcoming.map((m) => <MeetingCard key={m.id} meeting={m} now={now} />)}
            {data.upcoming.length === 0 && (
              <Card>
                <CardContent className="py-10 text-center text-gray-500">No meetings coming up. You'll get an email when you're invited to one.</CardContent>
              </Card>
            )}
          </div>

          {data.past.length > 0 && (
            <section className="mt-8">
              <h2 className="mb-3 text-lg font-semibold text-gray-800">Past meetings</h2>
              <div className="space-y-3">
                {data.past.map((m) => <MeetingCard key={m.id} meeting={m} now={now} />)}
              </div>
            </section>
          )}
        </>
      )}
    </div>
  );
}
