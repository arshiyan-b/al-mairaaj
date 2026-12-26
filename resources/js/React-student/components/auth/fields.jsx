import React, { useState } from "react";
import { AnimatePresence, motion } from "framer-motion";
import { Check, Eye, EyeOff, Loader2 } from "lucide-react";

// 16px text: anything smaller makes iPhones zoom in when a field is tapped.
const inputClass =
  "h-12 w-full rounded-xl border bg-white px-4 text-base outline-none transition-[border-color,box-shadow] duration-200 placeholder:text-[#6d8482] focus:border-(--teal) focus:ring-4 focus:ring-(--teal)/15";

export function FieldError({ id, message }) {
  return (
    <AnimatePresence initial={false}>
      {message && (
        <motion.p
          id={id}
          className="overflow-hidden text-sm text-[#b3261e]"
          initial={{ height: 0, opacity: 0 }}
          animate={{ height: "auto", opacity: 1 }}
          exit={{ height: 0, opacity: 0 }}
        >
          <span className="block pt-1.5">{message}</span>
        </motion.p>
      )}
    </AnimatePresence>
  );
}

// `done` draws the tick; `action` sits beside the label (e.g. "Forgot password?").
export function Field({ id, label, optional, hint, error, done, action, children }) {
  return (
    <div>
      <div className="mb-1.5 flex items-center justify-between gap-3">
        <label htmlFor={id} className="flex items-center gap-1.5 text-[0.95rem] font-medium">
          {label}
          {optional && <span className="font-normal text-(--muted)">(optional)</span>}
          <AnimatePresence>
            {done && (
              <motion.span
                className="grid h-[18px] w-[18px] place-items-center rounded-full bg-(--teal) text-white"
                initial={{ scale: 0 }}
                animate={{ scale: 1 }}
                exit={{ scale: 0 }}
                transition={{ type: "spring", stiffness: 500, damping: 18 }}
                aria-hidden="true"
              >
                <Check className="h-3 w-3" strokeWidth={3.5} />
              </motion.span>
            )}
          </AnimatePresence>
        </label>
        {action}
      </div>
      {children}
      <FieldError id={`${id}-error`} message={error} />
      {hint && !error && <p id={`${id}-hint`} className="mt-1.5 text-sm text-(--muted)">{hint}</p>}
    </div>
  );
}

const describe = (id, error, hint) => (error ? `${id}-error` : hint ? `${id}-hint` : undefined);

export function TextField({ id, label, optional, hint, error, done, className = "", ...input }) {
  return (
    <Field id={id} label={label} optional={optional} hint={hint} error={error} done={done}>
      <input
        id={id}
        name={id}
        required={!optional}
        aria-invalid={error ? true : undefined}
        aria-describedby={describe(id, error, hint)}
        className={`${inputClass} ${error ? "border-[#b3261e]" : "border-[#b4cbc7]"} ${className}`}
        {...input}
      />
    </Field>
  );
}

export function PasswordField({ id, label, error, done, action, children, ...input }) {
  const [shown, setShown] = useState(false);

  return (
    <Field id={id} label={label} error={error} done={done} action={action}>
      <div className="relative">
        <input
          id={id}
          name={id}
          type={shown ? "text" : "password"}
          required
          aria-invalid={error ? true : undefined}
          aria-describedby={describe(id, error)}
          className={`${inputClass} pr-14 ${error ? "border-[#b3261e]" : "border-[#b4cbc7]"}`}
          {...input}
        />
        <button
          type="button"
          onClick={() => setShown((s) => !s)}
          className="absolute inset-y-0 right-0 grid w-12 cursor-pointer place-items-center rounded-xl text-(--muted) hover:text-(--teal)"
          aria-label={shown ? "Hide password" : "Show password"}
        >
          {shown ? <EyeOff className="h-5 w-5" /> : <Eye className="h-5 w-5" />}
        </button>
      </div>
      {children}
    </Field>
  );
}

export function FormAlert({ message }) {
  return (
    <div role="alert">
      <AnimatePresence initial={false}>
        {message && (
          <motion.p
            key={message}
            className="mt-6 rounded-xl border border-[#e9b8b4] bg-[#fdf1f0] px-4 py-3 text-[#8c1d18]"
            initial={{ opacity: 0, x: 0 }}
            animate={{ opacity: 1, x: [0, -8, 8, -5, 5, 0] }}
            exit={{ opacity: 0 }}
            transition={{ duration: 0.4 }}
          >
            {message}
          </motion.p>
        )}
      </AnimatePresence>
    </div>
  );
}

/** Good news, e.g. after confirming an email address. */
export function FormNote({ message }) {
  return (
    <div role="status">
      {message && <p className="mt-6 rounded-xl border border-[#a9d3cc] bg-(--mist) px-4 py-3 text-(--ink)">{message}</p>}
    </div>
  );
}

// state: "idle" | "busy" | "done"
export function SubmitButton({ state, idle, busy, done }) {
  return (
    <motion.button
      type="submit"
      disabled={state !== "idle"}
      whileTap={state === "idle" ? { scale: 0.98 } : undefined}
      className={`flex h-13 w-full cursor-pointer items-center justify-center rounded-xl text-lg font-medium transition-colors disabled:cursor-default ${
        state === "done" ? "bg-(--marigold) text-(--deep)" : "bg-(--teal) text-white enabled:hover:bg-(--deep)"
      }`}
    >
      <AnimatePresence mode="wait" initial={false}>
        <motion.span
          key={state}
          className="flex items-center gap-2.5"
          initial={{ opacity: 0, y: 10 }}
          animate={{ opacity: 1, y: 0 }}
          exit={{ opacity: 0, y: -10 }}
          transition={{ duration: 0.15 }}
        >
          {state === "busy" && <Loader2 className="h-5 w-5 animate-spin" aria-hidden="true" />}
          {state === "done" && <Check className="h-5 w-5" strokeWidth={3} aria-hidden="true" />}
          {{ idle, busy, done }[state]}
        </motion.span>
      </AnimatePresence>
    </motion.button>
  );
}
