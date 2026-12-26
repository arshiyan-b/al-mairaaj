import React, { useState } from "react";
import { Link } from "react-router-dom";
import AuthLayout from "../components/auth/AuthLayout";
import { FormAlert, FormNote, PasswordField, SubmitButton, TextField } from "../components/auth/fields";
import { takeFlash } from "@/lib/flash";
import { fetchCsrfToken } from "../utils/csrf";

// Fixed, well-known endpoint - no need to read it out of the page's DOM.
const LOGIN_ROUTE = "/login-auth";

export default function Login() {
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  // ?inactive=1: a teacher whose account was switched off while logged in.
  const [flash] = useState(takeFlash);
  const [errorMsg, setErrorMsg] = useState(() =>
    new URLSearchParams(window.location.search).has("inactive") ? "Your account is inactive. Please contact the academy." : flash?.error || ""
  );
  const [state, setState] = useState("idle");
  const [stumble, setStumble] = useState(0);

  const emailDone = /^\S+@\S+\.\S+$/.test(email);
  const level = state === "done" ? 4 : 1 + (emailDone ? 1 : 0) + (password ? 1 : 0);

  const fail = (message) => {
    setErrorMsg(message);
    setStumble((n) => n + 1);
    setState("idle");
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setState("busy");
    setErrorMsg("");

    try {
      const csrfToken = await fetchCsrfToken();

      const response = await fetch(LOGIN_ROUTE, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-Requested-With": "XMLHttpRequest",
          "X-CSRF-TOKEN": csrfToken,
        },
        credentials: "include",
        body: JSON.stringify({ email, password }),
      });

      const data = await response.json();

      if (response.ok && data.status === "success") {
        setState("done");
        // Long enough to see the cap reach the top.
        setTimeout(() => {
          window.location.href = data.redirect;
        }, 1000);
        return;
      }

      fail(
        response.status === 419
          ? "Your session had expired. Please try logging in again."
          : data.message || "That email and password don't match. Please try again."
      );
    } catch (error) {
      console.error("Login error:", error);
      fail("We couldn't reach the server. Check your connection and try again.");
    }
  };

  return (
    <AuthLayout
      pageTitle="Login"
      aside="Pick up where you left off."
      note={state === "done" ? "You're in. Opening your dashboard." : "Your next class is one step away."}
      scene={{ level, stumble }}
    >
      <h1 className="text-3xl font-semibold sm:text-4xl">Log in</h1>
      <p className="mt-2 text-(--muted)">
        New here?{" "}
        <Link to="/register" className="font-medium text-(--teal) underline underline-offset-4 hover:text-(--deep)">
          Create an account
        </Link>
      </p>

      {!errorMsg && <FormNote message={flash?.success} />}
      <FormAlert message={errorMsg} />

      <form onSubmit={handleSubmit} className="mt-7 grid grid-cols-1 gap-5">
        <TextField
          id="email"
          label="Email address"
          type="email"
          autoComplete="email"
          inputMode="email"
          placeholder="you@example.com"
          value={email}
          onChange={(e) => setEmail(e.target.value)}
          done={emailDone}
        />
        <PasswordField
          id="password"
          label="Password"
          autoComplete="current-password"
          value={password}
          onChange={(e) => setPassword(e.target.value)}
          action={
            <a href="/forgot-password" className="py-1 text-sm font-medium text-(--teal) underline-offset-4 hover:underline">
              Forgot password?
            </a>
          }
        />
        <div className="mt-2">
          <SubmitButton state={state} idle="Log in" busy="Logging in" done="Logged in" />
        </div>
      </form>
    </AuthLayout>
  );
}
