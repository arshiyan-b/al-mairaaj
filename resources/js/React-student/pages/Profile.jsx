import React, { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { Skeleton } from "@/components/ui/skeleton";
import CountrySelect from "../components/CountrySelect";
import ReferralCard from "../components/ReferralCard";
import SearchablePhoneInput from "../components/SearchablePhoneInput";
import { Button } from "../components/shared/Button";
import Field from "../components/shared/Field";
import FlashMessage from "../components/shared/FlashMessage";
import Notice from "../components/shared/Notice";
import { post } from "@/lib/api";
import { PROFILE_URL, remember, usePageData } from "@/lib/pageData";

const FIELDS = {
  first_name: "first name",
  middle_name: "middle name",
  last_name: "last name",
  father_name: "father's name",
  phone_number: "phone number",
  whatsapp_number: "WhatsApp number",
  date_of_birth: "date of birth",
  address: "address",
  city: "city",
  country: "country",
};
const COUNTED = Object.keys(FIELDS).filter((key) => key !== "middle_name"); // not everyone has one

// The phone field reports "+92" for an empty number.
const isEmptyPhone = (value) => (value || "").replace(/\D/g, "").length <= 4;

function toForm(profile) {
  const form = Object.fromEntries(Object.keys(FIELDS).map((key) => [key, String(profile[key] ?? "").trim()]));
  form.date_of_birth = form.date_of_birth.slice(0, 10);
  for (const key of ["phone_number", "whatsapp_number"]) if (isEmptyPhone(form[key])) form[key] = "";
  return form;
}
const digits = (value) => value.replace(/[^\d+]/g, "");
const same = (a, b) => Object.keys(FIELDS).every((key) => (key.endsWith("_number") ? digits(a[key]) === digits(b[key]) : a[key] === b[key]));

export default function Profile() {
  const { data, error, retry } = useProfileData();

  return (
    <div className="mx-auto max-w-5xl">
      <h1 className="mb-6 text-2xl font-semibold text-gray-900 md:text-3xl">My profile</h1>
      {error ? <Notice title={error} onRetry={retry} /> : !data ? <PageSkeleton /> : <Content data={data} />}
    </div>
  );
}

// The first answer is kept for as long as the form is open: a background
// refresh must never replace what the student is typing.
function useProfileData() {
  const { data, error, retry } = usePageData(PROFILE_URL);
  const [first, setFirst] = useState(data);
  useEffect(() => setFirst((current) => current || data), [data]);
  return { data: first, error, retry };
}

function Content({ data }) {
  const [saved, setSaved] = useState(() => toForm(data.profile));
  const [form, setForm] = useState(saved);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState(null);
  const [saving, setSaving] = useState(false);

  const current = toForm(form);
  const changed = !same(current, saved);

  // Ask before leaving with unsaved changes.
  useEffect(() => {
    if (!changed) return;
    const warn = (e) => e.preventDefault();
    window.addEventListener("beforeunload", warn);
    return () => window.removeEventListener("beforeunload", warn);
  }, [changed]);

  const set = (key, value) => {
    setForm((f) => ({ ...f, [key]: value }));
    setErrors(({ [key]: _, ...rest }) => rest);
    setMessage(null);
  };
  const bind = (key) => ({ id: key, value: form[key], error: errors[key], onChange: (e) => set(key, e.target.value) });

  const save = async (e) => {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    setMessage(null);
    try {
      const { profile } = await post("/profile-update", current);
      remember(PROFILE_URL, { profile });
      const next = toForm(profile);
      setSaved(next);
      setForm(next);
      setMessage({ success: "Your profile is saved." });
    } catch (err) {
      const fields = err.fields ?? {};
      setErrors(fields);
      setMessage({ error: Object.keys(fields).length ? "Please correct the fields marked below." : err.message });
      const first = Object.keys(FIELDS).find((key) => fields[key]);
      if (first) document.getElementById(first)?.focus();
    } finally {
      setSaving(false);
    }
  };

  const missing = COUNTED.filter((key) => !current[key]);
  const percent = Math.round(((COUNTED.length - missing.length) / COUNTED.length) * 100);
  const name = [saved.first_name, saved.middle_name, saved.last_name].filter(Boolean).join(" ");

  return (
    <div className="grid items-start gap-6 lg:grid-cols-[1fr_20rem]">
      <form onSubmit={save} noValidate className="min-w-0">
        <section className="flex flex-wrap items-center gap-5 rounded-2xl bg-[#0b2f31] p-6 text-white">
          <span className="flex h-16 w-16 flex-shrink-0 items-center justify-center rounded-full bg-teal-100 text-2xl font-semibold text-teal-900" aria-hidden="true">
            {name.charAt(0).toUpperCase() || "?"}
          </span>
          <div className="min-w-0 flex-1 basis-52">
            <h2 className="break-words text-xl font-semibold">{name || "Your name"}</h2>
            <p className="break-all text-sm text-teal-100">{data.profile.email}</p>
          </div>
          <div className="w-full">
            <div className="h-1.5 overflow-hidden rounded-full bg-teal-950" aria-hidden="true">
              <div className="h-full rounded-full bg-amber-400 transition-[width] duration-500" style={{ width: `${percent}%` }} />
            </div>
            <p className="mt-2 text-sm text-teal-50">
              {missing.length === 0 ? "Your profile is complete." : `${percent}% complete. Still to add: ${missing.map((key) => FIELDS[key]).join(", ")}.`}
            </p>
          </div>
        </section>

        <div className="mt-6">
          <FlashMessage message={message} />
        </div>

        <Section title="Personal details">
          <Field label="First name" autoComplete="given-name" {...bind("first_name")} />
          <Field label="Last name" autoComplete="family-name" {...bind("last_name")} />
          <Field label="Middle name" optional autoComplete="additional-name" {...bind("middle_name")} />
          <Field label="Father's name" {...bind("father_name")} />
          <Field label="Date of birth" type="date" max={new Date().toISOString().slice(0, 10)} autoComplete="bday" {...bind("date_of_birth")} />
        </Section>

        <Section title="Contact">
          <Field id="phone_number" label="Phone number" error={errors.phone_number}>
            <SearchablePhoneInput id="phone_number" value={form.phone_number} onChange={(v) => set("phone_number", v)} />
          </Field>
          <Field id="whatsapp_number" label="WhatsApp number" error={errors.whatsapp_number}>
            <SearchablePhoneInput id="whatsapp_number" value={form.whatsapp_number} onChange={(v) => set("whatsapp_number", v)} />
          </Field>
        </Section>

        <Section title="Address">
          <Field label="Street address" autoComplete="street-address" className="sm:col-span-2" {...bind("address")} />
          <Field label="City" autoComplete="address-level2" {...bind("city")} />
          <Field id="country" label="Country" error={errors.country}>
            <CountrySelect id="country" value={form.country} onChange={(v) => set("country", v)} />
          </Field>
        </Section>

        <div
          className={`flex flex-wrap items-center justify-end gap-3 py-4 ${
            changed ? "sticky bottom-0 -mx-4 border-t border-gray-200 bg-white px-4 sm:mx-0 sm:px-0" : ""
          }`}
        >
          {changed && (
            <>
              <span className="mr-auto text-sm text-gray-600">Unsaved changes</span>
              <Button type="button" variant="outline" disabled={saving} onClick={() => { setForm(saved); setErrors({}); }}>
                Undo
              </Button>
            </>
          )}
          <Button type="submit" disabled={!changed || saving}>
            {saving && <Loader2 className="h-4 w-4 animate-spin" />}
            {saving ? "Saving..." : "Save changes"}
          </Button>
        </div>
      </form>

      <ReferralCard data={data.referral} />
    </div>
  );
}

function Section({ title, children }) {
  return (
    <fieldset className="mb-6 min-w-0 rounded-xl border border-gray-200 bg-white p-5">
      <legend className="float-left mb-4 w-full text-lg font-semibold text-gray-900">{title}</legend>
      <div className="clear-both grid gap-x-5 gap-y-4 sm:grid-cols-2">{children}</div>
    </fieldset>
  );
}

function PageSkeleton() {
  return (
    <div className="grid items-start gap-6 lg:grid-cols-[1fr_20rem]" role="status" aria-label="Loading your profile">
      <div>
        <Skeleton className="h-44 rounded-2xl" />
        <Skeleton className="mt-6 h-72 rounded-xl" />
        <Skeleton className="mt-6 h-36 rounded-xl" />
      </div>
      <Skeleton className="h-72 rounded-xl" />
    </div>
  );
}
