import React, { useState } from "react";
import { Link } from "react-router-dom";
import AuthLayout from "../components/auth/AuthLayout";
import CodeStep, { emailFromPage } from "../components/auth/CodeStep";
import { takeFlash } from "@/lib/flash";

export default function Otp() {
  const [email, setEmail] = useState(emailFromPage);
  const [flash] = useState(takeFlash);
  const [digits, setDigits] = useState(0);
  const [done, setDone] = useState(false);
  const [stumble, setStumble] = useState(0);

  return (
    <AuthLayout
      pageTitle="Confirm your email"
      aside="One last step and you're in."
      note={done ? "Confirmed. Taking you to the login page." : "Your code is waiting in your inbox."}
      scene={{ level: done ? 4 : 1 + Math.floor(digits / 3), stumble }}
    >
      <CodeStep
        title="Confirm your email"
        type="registration"
        url="/verify-otp-auth"
        email={email}
        setEmail={setEmail}
        initialError={flash?.error}
        button={{ idle: "Confirm email", busy: "Checking the code", done: "Email confirmed" }}
        onProgress={setDigits}
        onStumble={() => setStumble((n) => n + 1)}
        onAccepted={(data) => {
          setDone(true);
          setTimeout(() => window.location.assign(data.redirect), 1000);
        }}
      />
      <p className="mt-4 text-(--muted)">
        Already confirmed?{" "}
        <Link to="/login" className="font-medium text-(--teal) underline underline-offset-4 hover:text-(--deep)">Log in</Link>
      </p>
    </AuthLayout>
  );
}
