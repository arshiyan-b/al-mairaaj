import React from "react";
import { motion } from "framer-motion";
import { Check } from "lucide-react";

// These mirror PASSWORD_RULE in LoginController, which has the final say.
const passwordRules = [
  { label: "8 characters or more", test: (p) => p.length >= 8 },
  { label: "An uppercase letter", test: (p) => /[A-Z]/.test(p) },
  { label: "A lowercase letter", test: (p) => /[a-z]/.test(p) },
  { label: "A number", test: (p) => /\d/.test(p) },
  // The server accepts no symbols other than these.
  { label: "A symbol: @ $ ! % * ? &", test: (p) => /[@$!%*?&]/.test(p) && /^[A-Za-z\d@$!%*?&]*$/.test(p) },
];

export const isStrongPassword = (password) => passwordRules.every((rule) => rule.test(password));

export default function PasswordRules({ password }) {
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
