import React from "react";
import { Button as BaseButton } from "@/components/ui/button";

/** The normal button, in the brand color when it is the main action. */
export function Button({ variant = "default", className = "", ...props }) {
  const brand = variant === "default" ? "bg-teal-700 text-white hover:bg-teal-800" : "";
  return <BaseButton variant={variant} className={`${brand} ${className}`} {...props} />;
}
