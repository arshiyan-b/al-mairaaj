import React, { useRef, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { AnimatePresence, motion } from "framer-motion";
import { Check } from "lucide-react";
import AuthLayout from "../components/auth/AuthLayout";
import { Field, FormAlert, PasswordField, SubmitButton, TextField } from "../components/auth/fields";
import SearchablePhoneInput from "../components/SearchablePhoneInput";
import { fetchCsrfToken } from "../utils/csrf";

// Fixed, well-known endpoint - no need to read it out of the page's DOM.
const REGISTER_ROUTE = "/register-auth";

// These mirror the rules in LoginController::register_authenticate, which has
// the final say.
const isEmail = (value) => /^\S+@\S+\.\S+$/.test(value);
const isPhone = (value) => /^\+[1-9]\d{7,14}$/.test(value);
const passwordRules = [
  { label: "8 characters or more", test: (p) => p.length >= 8 },
  { label: "An uppercase letter", test: (p) => /[A-Z]/.test(p) },
  { label: "A lowercase letter", test: (p) => /[a-z]/.test(p) },
  { label: "A number", test: (p) => /\d/.test(p) },
  // The server accepts no symbols other than these.
  { label: "A symbol: @ $ ! % * ? &", test: (p) => /[@$!%*?&]/.test(p) && /^[A-Za-z\d@$!%*?&]*$/.test(p) },
];

function PasswordRules({ password }) {
  return (
    <ul className="grid gap-x-4 gap-y-1.5 pt-3 text-sm sm:grid-cols-2">
      {passwordRules.map((rule) => {
        const met = rule.test(password);
        return (
          <li key={rule.label} className={`flex items-center gap-2 ${met ? "text-(--ink)" : "text-(--muted)"}`}>
            <motion.span
              className="grid h-[18px] w-[18px] shrink-0 place-items-center rounded-full border-2"
              animate={{
                backgroundColor: met ? "#0f766e" : "#ffffff",
                borderColor: met ? "#0f766e" : "#b4cbc7",
                scale: met ? [1, 1.3, 1] : 1,
              }}
              transition={{ duration: 0.25 }}
              aria-hidden="true"
            >
              {met && <Check className="h-3 w-3 text-white" strokeWidth={4} />}
            </motion.span>
            {rule.label}
            <span className="sr-only">{met ? "(done)" : "(still needed)"}</span>
          </li>
        );
      })}
    </ul>
  );
}

function Section({ title, children }) {
  return (
    <fieldset className="min-w-0">
      <legend className="mb-4 text-xl font-semibold tracking-tight">{title}</legend>
      <div className="grid grid-cols-1 gap-5 sm:grid-cols-2">{children}</div>
    </fieldset>
  );
}

export default function Register() {
  // Shared links look like /register?ref=AMXXXXXX
  const [searchParams] = useSearchParams();
  const form = useRef(null);
  const [errors, setErrors] = useState({});
  const [errorMsg, setErrorMsg] = useState("");
  const [state, setState] = useState("idle");
  const [stumble, setStumble] = useState(0);
  const [values, setValues] = useState({
    first_name: "",
    last_name: "",
    father_name: "",
    email: "",
    phone: "",
    whatsapp: "",
    password: "",
    password_confirmation: "",
    referral_code: (searchParams.get("ref") || "").toUpperCase(),
  });

  const set = (name, value) => {
    setValues((prev) => ({ ...prev, [name]: value }));
    setErrors((prev) => (prev[name] ? { ...prev, [name]: undefined } : prev));
  };
  const error = (name) => [errors[name]].flat()[0];
  const text = (name) => ({
    id: name,
    value: values[name],
    error: error(name),
    onChange: (e) => set(name, e.target.value),
  });

  const filled = (name) => values[name].trim() !== "";
  const passwordOk = passwordRules.every((rule) => rule.test(values.password));
  const matches = values.password !== "" && values.password === values.password_confirmation;

  // Each finished part of the form adds a step to the staircase.
  const parts = [
    { label: "your name", done: ["first_name", "last_name", "father_name"].every(filled) },
    { label: "your email address", done: isEmail(values.email) },
    { label: "your phone numbers", done: isPhone(values.phone) && isPhone(values.whatsapp) },
    { label: "your password", done: passwordOk && matches },
  ];
  const level = parts.filter((part) => part.done).length;
  const next = parts.find((part) => !part.done);

  const fail = (message, fieldErrors = {}) => {
    setErrors(fieldErrors);
    setErrorMsg(message);
    setStumble((n) => n + 1);
    setState("idle");

    const names = Object.keys(fieldErrors);
    const first = [...form.current.elements].find((el) => names.includes(el.name));
    if (first) {
      first.focus({ preventScroll: true });
      first.scrollIntoView({ block: "center", behavior: "smooth" });
    } else {
      window.scrollTo({ top: 0, behavior: "smooth" });
    }
  };

  const handleRegister = async (e) => {
    e.preventDefault();
    setErrorMsg("");

    // Catch what we can before a round trip to the server.
    const problems = {};
    if (!isPhone(values.phone)) problems.phone = "Enter your full number, including the country code.";
    if (!isPhone(values.whatsapp)) problems.whatsapp = "Enter your full number, including the country code.";
    if (!passwordOk) problems.password = "Your password still needs everything on this list.";
    else if (!matches) problems.password_confirmation = "This doesn't match the password above.";
    if (Object.keys(problems).length) {
      fail("Please check the highlighted fields.", problems);
      return;
    }

    setErrors({});
    setState("busy");

    try {
      const csrfToken = await fetchCsrfToken();

      const response = await fetch(REGISTER_ROUTE, {
        method: "POST",
        headers: {
          Accept: "application/json",
          "Content-Type": "application/json",
          "X-Requested-With": "XMLHttpRequest",
          "X-CSRF-TOKEN": csrfToken,
        },
        credentials: "include",
        body: JSON.stringify(values),
      });

      const data = await response.json();

      if (response.ok && data.status === "success") {
        setState("done");
        sessionStorage.setItem("otp_email", data.email);
        window.location.href = `${data.redirect}?email=${encodeURIComponent(data.email)}`;
        return;
      }

      if (data.errors) fail("Please check the highlighted fields.", data.errors);
      else if (response.status === 419) fail("Your session had expired. Please try again.");
      else fail(data.message || "We couldn't create your account. Please try again.");
    } catch (err) {
      console.error("Registration error:", err);
      fail("We couldn't reach the server. Check your connection and try again.");
    }
  };

  return (
    <AuthLayout
      pageTitle="Register"
      aside="Every step you fill in takes you higher."
      note={next ? `Next step: ${next.label}` : "That's everything. You're ready to register."}
      scene={{ level, stumble, build: true }}
    >
      <h1 className="text-3xl font-semibold sm:text-4xl">Create your account</h1>
      <p className="mt-2 text-(--muted)">
        Already have one?{" "}
        <Link to="/login" className="font-medium text-(--teal) underline underline-offset-4 hover:text-(--deep)">
          Log in
        </Link>
      </p>

      <FormAlert message={errorMsg} />

      <form ref={form} onSubmit={handleRegister} className="mt-8 grid grid-cols-1 gap-10">
        <Section title="About you">
          <TextField {...text("first_name")} label="First name" autoComplete="given-name" done={filled("first_name")} />
          <TextField {...text("last_name")} label="Last name" autoComplete="family-name" done={filled("last_name")} />
          <div className="sm:col-span-2">
            <TextField {...text("father_name")} label="Father's name" autoComplete="off" done={filled("father_name")} />
          </div>
        </Section>

        <Section title="How we reach you">
          <div className="sm:col-span-2">
            <TextField
              {...text("email")}
              label="Email address"
              type="email"
              inputMode="email"
              autoComplete="email"
              placeholder="you@example.com"
              hint="We'll send a code here to confirm it's you."
              done={isEmail(values.email)}
            />
          </div>
          {[
            { name: "phone", label: "Phone number" },
            { name: "whatsapp", label: "WhatsApp number" },
          ].map(({ name, label }) => (
            <Field key={name} id={name} label={label} error={error(name)} done={isPhone(values[name])}>
              <SearchablePhoneInput
                id={name}
                name={name}
                value={values[name]}
                onChange={(value) => set(name, value)}
                defaultCountry="pk"
                required
                large
                invalid={!!error(name)}
              />
            </Field>
          ))}
        </Section>

        <Section title="Your password">
          <div className="sm:col-span-2">
            <PasswordField {...text("password")} label="Password" autoComplete="new-password" done={passwordOk}>
              <PasswordRules password={values.password} />
            </PasswordField>
          </div>
          <div className="sm:col-span-2">
            <PasswordField
              {...text("password_confirmation")}
              label="Confirm password"
              autoComplete="new-password"
              done={passwordOk && matches}
            />
          </div>
        </Section>

        <TextField
          {...text("referral_code")}
          label="Referral code"
          optional
          hint="If a friend at Al Mairaaj invited you, enter their code here."
          placeholder="AMK7P2XQ"
          maxLength={30}
          autoComplete="off"
          autoCapitalize="characters"
          className="tracking-wider"
          onChange={(e) => set("referral_code", e.target.value.toUpperCase())}
        />

        <div>
          {/* Small screens only see the staircase, so say what is left here too. */}
          <AnimatePresence initial={false}>
            {next && (
              <motion.p
                className="overflow-hidden text-center text-sm text-(--muted) lg:hidden"
                initial={{ height: 0, opacity: 0 }}
                animate={{ height: "auto", opacity: 1 }}
                exit={{ height: 0, opacity: 0 }}
              >
                <span className="block pb-3">Still to add: {next.label}</span>
              </motion.p>
            )}
          </AnimatePresence>
          <SubmitButton state={state} idle="Create account" busy="Creating your account" done="Account created" />
        </div>
      </form>
    </AuthLayout>
  );
}
