import React, { useState } from "react";
import { Link } from "react-router-dom";
import AuthLayout from "../components/auth/AuthLayout";
import { FormAlert, SubmitButton, TextField } from "../components/auth/fields";
import { authPost } from "../utils/authPost";

export default function ForgotPassword() {
  const [email, setEmail] = useState("");
  const [error, setError] = useState("");
  const [state, setState] = useState("idle");
  const [stumble, setStumble] = useState(0);
  const emailDone = /^\S+@\S+\.\S+$/.test(email);

  const submit = async (e) => {
    e.preventDefault();
    setState("busy");
    setError("");
    const { ok, data, message } = await authPost("/forgot-password", { email });
    if (ok) {
      setState("done");
      window.location.assign(data.redirect);
      return;
    }
    setState("idle");
    setError(message);
    setStumble((n) => n + 1);
  };

  return (
    <AuthLayout
      pageTitle="Forgot password"
      aside="It happens to everyone."
      note="You'll be back in your classes in a minute."
      scene={{ level: emailDone ? 2 : 1, stumble }}
    >
      <h1 className="text-3xl font-semibold sm:text-4xl">Forgot your password?</h1>
      <p className="mt-2 text-(--muted)">Enter the email you registered with. We'll send you a code to choose a new one.</p>

      <FormAlert message={error} />

      <form onSubmit={submit} className="mt-7 grid grid-cols-1 gap-6">
        <TextField
          id="email" label="Email address" type="email" inputMode="email" autoComplete="email" autoFocus
          placeholder="you@example.com" value={email} onChange={(e) => setEmail(e.target.value)} done={emailDone}
        />
        <SubmitButton state={state} idle="Send me a code" busy="Sending the code" done="Code sent" />
      </form>

      <p className="mt-6 text-(--muted)">
        Remembered it?{" "}
        <Link to="/login" className="font-medium text-(--teal) underline underline-offset-4 hover:text-(--deep)">Log in</Link>
      </p>
    </AuthLayout>
  );
}
