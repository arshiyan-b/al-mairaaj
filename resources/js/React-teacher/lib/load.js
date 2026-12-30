import { useCallback, useEffect, useState } from "react";

/** Loads a page's data: { data, error, reload }. Old data stays on screen while it reloads. */
export function useLoad(url, what) {
  const [state, setState] = useState({ data: null, error: null });
  const [round, setRound] = useState(0);

  useEffect(() => {
    let left = false;
    fetch(url, { headers: { Accept: "application/json" }, credentials: "same-origin" })
      .then((res) => {
        if (!res.ok) throw new Error();
        return res.json();
      })
      .then((data) => !left && setState({ data, error: null }))
      .catch(() => !left && setState((old) => ({ ...old, error: `${what} couldn't be loaded. Check your connection and refresh the page.` })));
    return () => {
      left = true;
    };
  }, [url, what, round]);

  return { ...state, reload: useCallback(() => setRound((n) => n + 1), []) };
}
