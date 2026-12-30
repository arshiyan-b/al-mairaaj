import { useEffect, useState } from "react";

/** The teacher's meetings with the academy: { data: { upcoming, past }, error } */
export function useMeetings() {
  const [state, setState] = useState({ data: null, error: null });

  useEffect(() => {
    let left = false;

    fetch("/api/teacher/meetings", { headers: { Accept: "application/json" }, credentials: "same-origin" })
      .then((res) => {
        if (!res.ok) throw new Error();
        return res.json();
      })
      .then((data) => !left && setState({ data, error: null }))
      .catch(() => !left && setState({ data: null, error: "Your meetings couldn't be loaded. Please refresh the page." }));

    return () => {
      left = true;
    };
  }, []);

  return state;
}
