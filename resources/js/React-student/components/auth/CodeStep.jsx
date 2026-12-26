import React, { useEffect, useRef, useState } from "react";
import { FormAlert, FormNote, SubmitButton, TextField } from "./fields";
import { authPost } from "../../utils/authPost";

const isEmail = (value) => /^\S+@\S+\.\S+$/.test(value);

/**
 * Entering a code we emailed, and asking for it again. `type` is what the
 * code is for; `onAccepted` gets the server's answer once it is right.
 */
export default function CodeStep({ title, type, url, email, setEmail, button, initialError, onAccepted, onStumble, onProgress }) {
  const [askEmail] = useState(!email);
  const [code, setCode] = useState("");
  const [state, setState] = useState("idle");
  const [error, setError] = useState(initialError || "");
  const [note, setNote] = useState("");
  const [wait, setWait] = useState(askEmail || initialError ? 0 : 60);
  const [sending, setSending] = useState(false);
  const input = useRef(null);

  useEffect(() => {
    if (wait <= 0) return;
    const timer = setTimeout(() => setWait(wait - 1), 1000);
    return () => clearTimeout(timer);
  }, [wait]);

  const submit = async (value) => {
    if (state !== "idle") return;
    setState("busy");
    setError("");
    setNote("");
    const { ok, data, message } = await authPost(url, { email, otp: value });

    if (ok) {
      setState("done");
      onAccepted(data);
      return;
    }
    setState("idle");
    setCode("");
    onProgress?.(0);
    setError(message);
    if (data.wait) setWait(data.wait);
    onStumble?.();
    input.current?.querySelector("#otp")?.focus();
  };

  const change = (e) => {
    const value = e.target.value.replace(/\D/g, "").slice(0, 6);
    setCode(value);
    onProgress?.(value.length);
    // Typed, pasted or filled in by the phone: no need to press the button too.
    if (value.length === 6 && value !== code && isEmail(email)) submit(value);
  };

  const resend = async () => {
    setSending(true);
    setError("");
    setNote("");
    const { ok, data, message } = await authPost("/resend-code", { email, type });
    setSending(false);
    if (!ok) return setError(message);
    if (data.redirect) return window.location.assign(data.redirect);
    setNote(data.message);
    setWait(data.wait);
  };

  return (
    <>
      <h1 className="text-3xl font-semibold sm:text-4xl">{title}</h1>
      {!askEmail && (
        <p className="mt-2 text-(--muted)">
          We sent a 6-digit code to <span className="wrap-anywhere font-medium text-(--ink)">{email}</span>. It works for 10 minutes.
        </p>
      )}

      <FormNote message={note} />
      <FormAlert message={error} />

      <form
        ref={input}
        onSubmit={(e) => {
          e.preventDefault();
          if (code.length < 6) return setError("Enter all 6 digits of the code.");
          submit(code);
        }}
        className="mt-7 grid grid-cols-1 gap-5"
      >
        {askEmail && (
          <TextField
            id="email" label="Email address" type="email" inputMode="email" autoComplete="email"
            placeholder="you@example.com" value={email} onChange={(e) => setEmail(e.target.value)} done={isEmail(email)}
          />
        )}
        <TextField
          id="otp" label="Code" value={code} onChange={change} autoFocus={!askEmail}
          inputMode="numeric" autoComplete="one-time-code" placeholder="000000"
          className="h-16! text-center text-3xl! font-semibold tracking-[0.4em] tabular-nums placeholder:text-[#c3d6d3]!"
        />
        <SubmitButton state={state} {...button} />
      </form>

      <div className="mt-6 text-(--muted)">
        <p>Can't find the email? Check your spam folder first.</p>
        <button
          type="button"
          onClick={resend}
          disabled={wait > 0 || sending || !isEmail(email)}
          className="mt-1 cursor-pointer py-1 font-medium tabular-nums text-(--teal) underline underline-offset-4 hover:text-(--deep) disabled:cursor-default disabled:text-(--muted) disabled:no-underline"
        >
          {sending ? "Sending..." : wait > 0 ? `Send it again in ${wait} seconds` : "Send the code again"}
        </button>
      </div>
    </>
  );
}

/** The address this page was opened for. */
export function emailFromPage() {
  return document.getElementById("app")?.dataset.email || new URLSearchParams(window.location.search).get("email") || "";
}
