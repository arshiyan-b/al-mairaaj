import React, { useEffect, useRef, useState } from "react";
import { Card, CardContent } from "@/components/ui/card";
import { Skeleton } from "@/components/ui/skeleton";
import { motion } from "framer-motion";
import { getCsrfToken } from "@/lib/csrf";
import { CheckCircle2, AlertCircle, Loader2, Save, FileText, User } from "lucide-react";

const FIELDS = [
  "name",
  "cnic",
  "gender",
  "city",
  "phone_number",
  "whatsapp_number",
  "email",
  "address",
  "highest_degree",
  "field_of_study",
  "university",
  "experience",
];

export default function Profile() {
  const [profile, setProfile] = useState(null);
  const [form, setForm] = useState(null);
  const [error, setError] = useState(null);

  const [resumeFile, setResumeFile] = useState(null);
  const [pictureFile, setPictureFile] = useState(null);
  const [picturePreview, setPicturePreview] = useState(null);

  const [saving, setSaving] = useState(false);
  const [saveError, setSaveError] = useState(null);
  const [fieldErrors, setFieldErrors] = useState({});
  const [saved, setSaved] = useState(false);

  const pictureInputRef = useRef(null);
  const resumeInputRef = useRef(null);

  useEffect(() => {
    let cancelled = false;

    fetch("/api/teacher/profile-data", {
      headers: { Accept: "application/json" },
      credentials: "same-origin",
    })
      .then((res) => {
        if (!res.ok) throw new Error(`Failed to load profile (${res.status})`);
        return res.json();
      })
      .then((data) => {
        if (cancelled) return;
        const p = data.profile || null;
        setProfile(p);
        const next = {};
        FIELDS.forEach((key) => {
          next[key] = p?.[key] || "";
        });
        setForm(next);
      })
      .catch((err) => {
        if (!cancelled) setError(err.message);
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
    setSaved(false);
  };

  const handlePictureChange = (e) => {
    const file = e.target.files?.[0] || null;
    setPictureFile(file);
    setSaved(false);
    if (file) setPicturePreview(URL.createObjectURL(file));
  };

  const handleResumeChange = (e) => {
    setResumeFile(e.target.files?.[0] || null);
    setSaved(false);
  };

  const handleSave = async (e) => {
    e.preventDefault();
    if (saving) return;

    setSaving(true);
    setSaveError(null);
    setFieldErrors({});
    setSaved(false);

    try {
      const body = new FormData();
      FIELDS.forEach((key) => body.append(key, form[key] ?? ""));
      if (resumeFile) body.append("resume", resumeFile);
      if (pictureFile) body.append("picture", pictureFile);

      const token = getCsrfToken();

      const res = await fetch("/api/teacher/profile-update", {
        method: "POST",
        headers: {
          Accept: "application/json",
          ...(token ? { "X-XSRF-TOKEN": token } : {}),
        },
        credentials: "same-origin",
        body,
      });

      const data = await res.json().catch(() => ({}));

      if (!res.ok || data.status === "error") {
        if (data?.errors) setFieldErrors(data.errors);
        const firstError = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
        throw new Error(firstError || data?.message || `Failed to save profile (${res.status})`);
      }

      if (data?.profile) {
        setProfile(data.profile);
        setResumeFile(null);
        setPictureFile(null);
        setPicturePreview(null);
        if (pictureInputRef.current) pictureInputRef.current.value = "";
        if (resumeInputRef.current) resumeInputRef.current.value = "";
      }
      setSaved(true);
    } catch (err) {
      setSaveError(err.message || "Something went wrong. Please try again.");
    } finally {
      setSaving(false);
    }
  };

  if (error) {
    return (
      <div className="flex justify-center py-16">
        <p className="text-sm text-red-500">{error}</p>
      </div>
    );
  }

  if (!profile || !form) {
    return (
      <div className="space-y-4">
        <Skeleton className="h-8 w-1/3 rounded" />
        <Skeleton className="h-64 w-full rounded-xl" />
      </div>
    );
  }

  const field = (name, label, type = "text") => (
    <div>
      <label className="block text-sm font-medium text-gray-700 mb-1">{label}</label>
      {type === "textarea" ? (
        <textarea
          name={name}
          rows={3}
          value={form[name]}
          onChange={handleChange}
          className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
        />
      ) : type === "select-gender" ? (
        <select
          name={name}
          value={form[name]}
          onChange={handleChange}
          className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
        >
          <option value="">Select gender</option>
          <option value="male">Male</option>
          <option value="female">Female</option>
          <option value="other">Other</option>
        </select>
      ) : (
        <input
          type={type}
          name={name}
          value={form[name]}
          onChange={handleChange}
          className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-teal-600"
        />
      )}
      {fieldErrors[name] && (
        <p className="text-xs text-red-500 mt-1">{fieldErrors[name][0]}</p>
      )}
    </div>
  );

  return (
    <div>
      <motion.div
        className="mb-6"
        initial={{ opacity: 0, y: -10 }}
        animate={{ opacity: 1, y: 0 }}
        transition={{ duration: 0.4 }}
      >
        <h1 className="text-2xl font-bold text-gray-800">Profile</h1>
        <p className="text-gray-500 mt-1 text-sm">
          Keep your identity, contact and academic details up to date.
        </p>
      </motion.div>

      <form onSubmit={handleSave} className="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <Card className="lg:col-span-1 h-fit">
          <CardContent className="p-5 flex flex-col items-center text-center">
            <div className="h-28 w-28 rounded-full overflow-hidden bg-gray-100 border border-gray-200 flex items-center justify-center mb-3">
              {picturePreview || profile.picture_url ? (
                <img
                  src={picturePreview || profile.picture_url}
                  alt="Profile"
                  className="h-full w-full object-cover"
                />
              ) : (
                <User className="h-10 w-10 text-gray-300" />
              )}
            </div>

            <button
              type="button"
              onClick={() => pictureInputRef.current?.click()}
              className="text-xs font-semibold text-teal-700 hover:text-teal-800"
            >
              Change picture
            </button>
            <input
              ref={pictureInputRef}
              type="file"
              accept="image/*"
              onChange={handlePictureChange}
              className="hidden"
            />
            {fieldErrors.picture && (
              <p className="text-xs text-red-500 mt-1">{fieldErrors.picture[0]}</p>
            )}

            <div className="w-full border-t border-gray-100 my-4" />

            <div className="w-full text-left">
              <span className="block text-sm font-medium text-gray-700 mb-1">Resume</span>
              <div className="flex items-center gap-2 text-sm text-gray-600 mb-2">
                <FileText className="h-4 w-4 shrink-0" />
                {profile.resume_url ? (
                  <a
                    href={profile.resume_url}
                    target="_blank"
                    rel="noreferrer"
                    className="truncate underline hover:text-teal-700"
                  >
                    View current resume
                  </a>
                ) : (
                  <span className="text-gray-400">No resume uploaded</span>
                )}
              </div>
              <button
                type="button"
                onClick={() => resumeInputRef.current?.click()}
                className="text-xs font-semibold text-teal-700 hover:text-teal-800"
              >
                {resumeFile ? resumeFile.name : "Upload new resume"}
              </button>
              <input
                ref={resumeInputRef}
                type="file"
                accept=".pdf,.doc,.docx"
                onChange={handleResumeChange}
                className="hidden"
              />
              {fieldErrors.resume && (
                <p className="text-xs text-red-500 mt-1">{fieldErrors.resume[0]}</p>
              )}
            </div>
          </CardContent>
        </Card>

        <Card className="lg:col-span-2">
          <CardContent className="p-6 space-y-6">
            <div>
              <h2 className="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-4">
                Identity Details
              </h2>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {field("name", "Full Name")}
                {field("cnic", "CNIC")}
                {field("gender", "Gender", "select-gender")}
                {field("city", "City")}
              </div>
            </div>

            <div>
              <h2 className="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-4">
                Contact Details
              </h2>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {field("phone_number", "Phone Number")}
                {field("whatsapp_number", "WhatsApp Number")}
                {field("email", "Email (you also log in with this)", "email")}
              </div>
              <div className="mt-4">{field("address", "Address", "textarea")}</div>
            </div>

            <div>
              <h2 className="text-sm font-semibold text-gray-500 uppercase tracking-wide mb-4">
                Academic Details
              </h2>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {field("highest_degree", "Highest Degree")}
                {field("field_of_study", "Field of Study")}
                {field("university", "University")}
                {field("experience", "Experience")}
              </div>
            </div>

            {saveError && (
              <p className="text-sm text-red-500 flex items-center gap-1.5">
                <AlertCircle className="h-4 w-4" /> {saveError}
              </p>
            )}

            {saved && !saveError && (
              <p className="text-sm text-teal-700 flex items-center gap-1.5">
                <CheckCircle2 className="h-4 w-4" /> Profile updated successfully!
              </p>
            )}

            <button
              type="submit"
              disabled={saving}
              className="inline-flex items-center gap-1.5 rounded-lg bg-teal-700 text-white text-sm font-semibold px-4 py-2.5 hover:bg-teal-800 transition-colors disabled:opacity-50"
            >
              {saving ? <Loader2 className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
              {saving ? "Saving..." : "Save Changes"}
            </button>
          </CardContent>
        </Card>
      </form>
    </div>
  );
}
