import { useEffect, useState } from "react";

/** The teacher's meetings with the academy: { data: { upcoming, past }, error } */
export function useMeetings() {
  const [state, setState] = useState({ data: null, error: null });

  useEffect(() => {
    let left = false;

    const load = () =>
      fetch("/api/teacher/meetings", { headers: { Accept: "application/json" }, credentials: "same-origin" })
        .then((res) => {
          if (!res.ok) throw new Error();
          return res.json();
        })
        .then((data) => !left && setState({ data, error: null }))
        // A failed refresh keeps what is already on the page.
        .catch(() => !left && setState((old) => (old.data ? old : { data: null, error: "Your meetings couldn't be loaded. Please refresh the page." })));

    load();
    // The academy can start a meeting at any moment, so keep looking while the page is in view.
    const timer = setInterval(() => !document.hidden && load(), 30000);
    const onShow = () => !document.hidden && load();
    document.addEventListener("visibilitychange", onShow);

    return () => {
      left = true;
      clearInterval(timer);
      document.removeEventListener("visibilitychange", onShow);
    };
  }, []);

  return state;
}
