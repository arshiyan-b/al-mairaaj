import React, { useState } from "react";
import { Link } from "react-router-dom";
import AuthLayout from "../components/auth/AuthLayout";
import CodeStep, { emailFromPage } from "../components/auth/CodeStep";
import PasswordRules, { isStrongPassword } from "../components/auth/PasswordRules";
import { FormAlert, PasswordField, SubmitButton } from "../components/auth/fields";
import { authPost } from "../utils/authPost";

export default function ResetPassword() {
  const [email, setEmail] = useState(emailFromPage);
  const [accepted, setAccepted] = useState(false);
  const [loginEmail, setLoginEmail] = useState("");
  const [restarted, setRestarted] = useState("");
  const [level, setLevel] = useState(1);
  const [stumble, setStumble] = useState(0);
  const trip = () => setStumble((n) => n + 1);

  return (
    <AuthLayout
      pageTitle="Reset password"
      aside="A fresh password, and back to class."
      note={level === 4 ? "Done. Taking you to the login page." : accepted ? "Code accepted. Now choose a new password." : "Your code is waiting in your inbox."}
      scene={{ level, stumble }}
    >
      {accepted ? (
        <NewPassword
          email={loginEmail || email}
          differs={loginEmail !== "" && loginEmail.toLowerCase() !== email.trim().toLowerCase()}
          onStumble={trip}
          onProgress={setLevel}
          onRestart={(message) => {
            setRestarted(message);
            setAccepted(false);
            setLevel(1);
          }}
        />
      ) : (
        <CodeStep
          title="Reset your password"
          type="reset_password"
          url="/verify-reset-password-otp"
          email={email}
          setEmail={setEmail}
          initialError={restarted}
          button={{ idle: "Continue", busy: "Checking the code", done: "Code accepted" }}
          onStumble={trip}
          onAccepted={(data) => {
            setLoginEmail(data.email || "");
            setAccepted(true);
            setLevel(2);
          }}
        />
      )}
      <p className="mt-4 text-(--muted)">
        Remembered it?{" "}
        <Link to="/login" className="font-medium text-(--teal) underline underline-offset-4 hover:text-(--deep)">Log in</Link>
      </p>
    </AuthLayout>
  );
}

function NewPassword({ email, differs, onStumble, onProgress, onRestart }) {
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [error, setError] = useState("");
  const [fields, setFields] = useState({});
  const [state, setState] = useState("idle");
  const strong = isStrongPassword(password);
  const matches = password !== "" && password === confirm;

  const submit = async (e) => {
    e.preventDefault();
    if (!strong || !matches) {
      setFields(strong ? { confirm: "This doesn't match the password above." } : { password: "Your password still needs everything on this list." });
      onStumble();
      return;
    }
    setState("busy");
    setError("");
    const { ok, data, message } = await authPost("/update-reset-password", { password, password_confirmation: confirm });
    if (ok) {
      setState("done");
      onProgress(4);
      setTimeout(() => window.location.assign(data.redirect), 1000);
      return;
    }
    if (data.restart) return onRestart(message);
    setState("idle");
    setError(message);
    onStumble();
  };

  return (
    <>
      <h1 className="text-3xl font-semibold sm:text-4xl">Choose a new password</h1>
      {differs && (
        <p className="mt-2 text-(--muted)">
          You log in with <span className="wrap-anywhere font-medium text-(--ink)">{email}</span>.
        </p>
      )}
      <FormAlert message={error} />
      <form onSubmit={submit} className="mt-7 grid grid-cols-1 gap-5">
        {/* Lets password managers save it for the right account. */}
        <input type="email" name="username" value={email} readOnly hidden autoComplete="username" />
        <PasswordField
          id="password" label="New password" autoComplete="new-password" autoFocus
          value={password} error={fields.password} done={strong}
          onChange={(e) => {
            setPassword(e.target.value);
            setFields({});
            onProgress(isStrongPassword(e.target.value) ? 3 : 2);
          }}
        >
          <PasswordRules password={password} />
        </PasswordField>
        <PasswordField
          id="password_confirmation" label="Confirm new password" autoComplete="new-password"
          value={confirm} error={fields.confirm} done={strong && matches}
          onChange={(e) => {
            setConfirm(e.target.value);
            setFields({});
          }}
        />
        <div className="mt-2">
          <SubmitButton state={state} idle="Save new password" busy="Saving" done="Password changed" />
        </div>
      </form>
    </>
  );
}
