import React, { useEffect, useRef, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { ArrowLeft, Check, Copy, ImageUp, Loader2 } from "lucide-react";
import { Button } from "../components/shared/Button";
import Field, { inputClass } from "../components/shared/Field";
import FlashMessage from "../components/shared/FlashMessage";
import { post } from "@/lib/api";
import { copyText } from "@/lib/clipboard";
import { compressImage } from "@/lib/compressImage";
import { setFlash } from "@/lib/flash";
import { PAYMENT_METHODS, rupees } from "@/lib/money";
import { WALLET_URL, usePageData } from "@/lib/pageData";

const PRESET_AMOUNTS = [500, 1000, 2000, 5000];

const BANK_NAMES = [
  "Allied Bank Limited (ABL)",
  "Askari Bank Limited",
  "Bank Al Habib Limited",
  "Bank Alfalah Limited",
  "Bank Makramah Limited",
  "Dubai Islamic Bank Pakistan Limited",
  "Faysal Bank Limited",
  "Habib Bank Limited (HBL)",
  "Habib Metropolitan Bank Limited",
  "JS Bank Limited",
  "MCB Bank Limited",
  "MCB Islamic Bank Limited",
  "Meezan Bank Limited",
  "National Bank of Pakistan (NBP)",
  "Samba Bank Limited",
  "Silkbank Limited",
  "Sindh Bank Limited",
  "Soneri Bank Limited",
  "Standard Chartered Bank (Pakistan) Limited",
  "The Bank of Khyber (BOK)",
  "The Bank of Punjab (BOP)",
  "United Bank Limited (UBL)",
  "Zarai Taraqiati Bank Limited (ZTBL)",
  "Industrial and Commercial Bank of China (ICBC) Pakistan",
  "Citibank N.A. Pakistan",
  "Deutsche Bank AG Pakistan",
];

// Platform's receiving account details shown to the student on Step 2.
// Replace these with your real account details (or fetch from an API).
const RECEIVING_ACCOUNTS = {
  easypaisa: {
    type: "mobile",
    accountTitle: "Kanwar Nomani",
    mobileNumber: "0336 3384821",
  },
  jazzcash: {
    type: "mobile",
    accountTitle: "Kanwar Nomani",
    mobileNumber: "0336 3384821",
  },
  bank: {
    type: "bank",
    accountTitle: "Kanwar Nomani",
    accountNumber: "0336 3384821",
    accountIBAN: "PK06 TMFB 0000000037875528",
    bankName: "Easy Paisa",
    branchCode: "",
  },
};

const chosen = "border-teal-700 bg-teal-50 text-teal-900 ring-1 ring-teal-700";
const unchosen = "border-gray-300 bg-white text-gray-800 hover:border-teal-600";

export default function Topup() {
  const navigate = useNavigate();
  const { data } = usePageData(WALLET_URL); // only for the balance; the form works without it
  const [step, setStep] = useState(1);
  const [amount, setAmount] = useState("1000");
  const [method, setMethod] = useState("easypaisa");
  const [form, setForm] = useState({ mobile_number: "", account_name: "", bank_name: "", bank_account_name: "", bank_account_number: "" });
  const [screenshot, setScreenshot] = useState(null);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState(null);
  const [sending, setSending] = useState(false);
  const top = useRef(null);

  const isBank = method === "bank";
  const needed = isBank ? ["bank_name", "bank_account_name", "bank_account_number"] : ["account_name", "mobile_number"];

  const goTo = (next) => {
    setStep(next);
    setErrors({});
    setMessage(null);
    top.current?.scrollIntoView({ block: "start" });
  };
  const bind = (key) => ({
    id: key,
    value: form[key],
    error: errors[key],
    onChange: (e) => {
      setForm({ ...form, [key]: e.target.value });
      setErrors(({ [key]: _, ...rest }) => rest);
    },
  });

  const next = (e) => {
    e.preventDefault();
    if (!(Number(amount) >= 1)) return setErrors({ amount: "Please enter how much you want to add." });
    goTo(2);
  };

  const submit = async (e) => {
    e.preventDefault();
    const missing = Object.fromEntries(needed.filter((key) => !form[key].trim()).map((key) => [key, "Please fill this in."]));
    if (!screenshot) missing.screenshot = "Please add a screenshot of your payment.";
    if (Object.keys(missing).length) {
      setErrors(missing);
      return document.getElementById(Object.keys(missing)[0])?.focus();
    }

    setSending(true);
    setErrors({});
    setMessage(null);
    const body = new FormData();
    body.append("amount", amount);
    body.append("payment_method", method);
    needed.forEach((key) => body.append(key, form[key].trim()));
    body.append("screenshot", screenshot);

    try {
      await post("/api/student/topup-request", body);
      setFlash({ success: `We got your ${rupees(amount)} top-up request. It is added to your balance once our team has checked it, within 24 hours.` });
      navigate("/wallet");
    } catch (err) {
      const fields = err.fields ?? {};
      if (fields.amount) setStep(1);
      setErrors(fields);
      setMessage({ error: Object.keys(fields).length ? "Please correct the fields marked below." : err.message });
      setSending(false);
    }
  };

  return (
    <div ref={top} className="mx-auto max-w-2xl scroll-mt-4">
      {step === 1 ? (
        <Link to="/wallet" className="mb-5 inline-flex items-center gap-1.5 text-sm text-gray-600 hover:text-gray-900">
          <ArrowLeft className="h-4 w-4" /> My wallet
        </Link>
      ) : (
        <button type="button" onClick={() => goTo(1)} disabled={sending} className="mb-5 inline-flex items-center gap-1.5 text-sm text-gray-600 hover:text-gray-900">
          <ArrowLeft className="h-4 w-4" /> Change amount or method
        </button>
      )}
      <h1 className="text-2xl font-semibold text-gray-900 md:text-3xl">{step === 1 ? "Top up your wallet" : `Pay ${rupees(amount)}`}</h1>
      <p className="mb-6 mt-1 text-gray-600">
        {step === 1
          ? data ? `Your balance is ${rupees(data.wallet.balance)}.` : "\u00a0"
          : "Send the money, then tell us about the payment so we can find it."}
      </p>
      <FlashMessage message={message} />

      {step === 1 ? (
        <form onSubmit={next} noValidate className="space-y-8">
          <fieldset>
            <legend className="mb-3 font-medium text-gray-900">Amount</legend>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
              {PRESET_AMOUNTS.map((value) => (
                <button
                  key={value}
                  type="button"
                  aria-pressed={amount === String(value)}
                  onClick={() => { setAmount(String(value)); setErrors({}); }}
                  className={`rounded-lg border py-3 text-sm font-semibold tabular-nums ${amount === String(value) ? chosen : unchosen}`}
                >
                  {rupees(value)}
                </button>
              ))}
            </div>
            <Field
              id="amount"
              className="mt-4"
              label="Or another amount, in rupees"
              inputMode="numeric"
              value={amount}
              error={errors.amount}
              onChange={(e) => { setAmount(e.target.value.replace(/[^\d]/g, "").slice(0, 7)); setErrors({}); }}
            />
          </fieldset>

          <fieldset>
            <legend className="mb-3 font-medium text-gray-900">How will you pay?</legend>
            <div className="grid gap-3 sm:grid-cols-3">
              {Object.entries(PAYMENT_METHODS).map(([id, label]) => (
                <label
                  key={id}
                  className={`flex cursor-pointer items-center gap-3 rounded-lg border p-4 text-sm font-medium has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-teal-600 ${method === id ? chosen : unchosen}`}
                >
                  <input type="radio" name="method" checked={method === id} onChange={() => setMethod(id)} className="h-4 w-4 accent-teal-700" />
                  {label}
                </label>
              ))}
            </div>
            <p className="mt-3 text-sm text-gray-500">KuickPay is coming soon.</p>
          </fieldset>

          <Button type="submit" size="lg" className="w-full">Continue</Button>
        </form>
      ) : (
        <form onSubmit={submit} noValidate className="space-y-8">
          <section>
            <h2 className="mb-3 text-lg font-semibold text-gray-900">1. Send {rupees(amount)} to this account</h2>
            <AccountDetails account={RECEIVING_ACCOUNTS[method]} />
          </section>

          <section>
            <h2 className="mb-3 text-lg font-semibold text-gray-900">2. Tell us about your payment</h2>
            <div className="space-y-4">
              {isBank ? (
                <>
                  <Field id="bank_name" label="Your bank" error={errors.bank_name}>
                    <select {...selectProps(bind("bank_name"))} className={inputClass}>
                      <option value="">Choose your bank</option>
                      {BANK_NAMES.map((name) => (
                        <option key={name}>{name}</option>
                      ))}
                    </select>
                  </Field>
                  <Field label="Name on your account" autoComplete="name" maxLength={255} {...bind("bank_account_name")} />
                  <Field label="Your account number" autoComplete="off" maxLength={100} {...bind("bank_account_number")} />
                </>
              ) : (
                <>
                  <Field label={`Name on your ${PAYMENT_METHODS[method]} account`} autoComplete="name" maxLength={255} {...bind("account_name")} />
                  <Field label="Mobile number you paid from" type="tel" autoComplete="tel" placeholder="03XX XXXXXXX" maxLength={20} {...bind("mobile_number")} />
                </>
              )}
              <ScreenshotField file={screenshot} error={errors.screenshot} onChange={(file, error) => {
                setScreenshot(file);
                setErrors(({ screenshot: _, ...rest }) => (error ? { ...rest, screenshot: error } : rest));
              }} />
            </div>
          </section>

          <div>
            <Button type="submit" size="lg" disabled={sending} className="w-full">
              {sending && <Loader2 className="h-4 w-4 animate-spin" />}
              {sending ? "Sending..." : "Send top-up request"}
            </Button>
            <p className="mt-3 text-center text-sm text-gray-600">Our team checks every payment by hand, within 24 hours.</p>
          </div>
        </form>
      )}
    </div>
  );
}

const selectProps = ({ id, value, error, onChange }) => ({ id, value, onChange, "aria-invalid": Boolean(error), "aria-describedby": error ? `${id}-note` : undefined });

function AccountDetails({ account }) {
  const [copied, setCopied] = useState(null);
  const rows = [
    ["Bank", account.bankName],
    ["Account title", account.accountTitle],
    ["Mobile number", account.mobileNumber, true],
    ["Account number", account.accountNumber, true],
    ["IBAN", account.accountIBAN, true],
    ["Branch code", account.branchCode],
  ].filter(([, value]) => value);

  const copy = async (label, value) => {
    try {
      await copyText(value.replace(/\s/g, "")); // banking apps refuse the spaces
      setCopied(label);
      setTimeout(() => setCopied(null), 2000);
    } catch {
      setCopied(null); // the number can still be selected by hand
    }
  };

  return (
    <dl className="divide-y divide-gray-200 rounded-xl border border-gray-200 bg-white">
      {rows.map(([label, value, canCopy]) => (
        <div key={label} className="flex items-center justify-between gap-3 px-4 py-3">
          <div className="min-w-0">
            <dt className="text-sm text-gray-600">{label}</dt>
            <dd className="mt-0.5 select-all break-words font-medium tabular-nums text-gray-900">{value}</dd>
          </div>
          {canCopy && (
            <Button type="button" size="sm" variant="outline" onClick={() => copy(label, value)} aria-label={`Copy ${label}`}>
              {copied === label ? <Check className="h-4 w-4 text-teal-700" /> : <Copy className="h-4 w-4" />}
              {copied === label ? "Copied" : "Copy"}
            </Button>
          )}
        </div>
      ))}
    </dl>
  );
}

function ScreenshotField({ file, error, onChange }) {
  const [preview, setPreview] = useState(null);
  const [preparing, setPreparing] = useState(false);

  useEffect(() => {
    if (!file) return setPreview(null);
    const url = URL.createObjectURL(file);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);

  const pick = async (e) => {
    const picked = e.target.files?.[0];
    e.target.value = ""; // so the same picture can be chosen again
    if (!picked) return;
    setPreparing(true);
    try {
      onChange(await compressImage(picked));
    } catch (err) {
      onChange(null, err.message);
    } finally {
      setPreparing(false);
    }
  };

  return (
    <div>
      <p className="mb-1.5 text-sm font-medium text-gray-800">Payment screenshot</p>
      <label
        className={`flex cursor-pointer items-center gap-4 rounded-lg border-2 border-dashed p-4 hover:border-teal-600 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-teal-600 ${
          error ? "border-red-600" : "border-gray-300"
        }`}
      >
        <input id="screenshot" type="file" accept="image/*" onChange={pick} className="sr-only" aria-describedby={error ? "screenshot-note" : undefined} />
        {preview ? (
          <img src={preview} alt="Your payment screenshot" className="h-24 w-20 rounded-md border border-gray-200 object-cover object-top" />
        ) : (
          <ImageUp className="h-6 w-6 flex-shrink-0 text-teal-700" />
        )}
        <span className="text-sm font-medium text-teal-800">
          {preparing ? "Preparing picture..." : preview ? "Choose a different picture" : "Choose a picture"}
        </span>
      </label>
      {error && <p id="screenshot-note" className="mt-1.5 text-sm text-red-700">{error}</p>}
    </div>
  );
}
