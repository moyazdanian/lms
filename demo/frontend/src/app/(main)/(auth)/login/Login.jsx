"use client";

import { useState } from "react";
import { Input } from "@/components/ui/input";
import { Button } from "@/components/ui/button";
import { Eye, EyeOff, GraduationCap, Presentation, ShieldCheck, ArrowUpRight, Copy } from "lucide-react";
import Link from "next/link";
import { Formik } from "formik";
import {
  emailSchema,
  passwordSchema,
  YupObject,
} from "@/utilities/validation/ValidationSchema";
import { Spinner } from "@/components/ui/shadcn-io/spinner";
import { useLogin } from "@/hooks/useLogin";
import { GoogleButton } from "@/components/auth/GoogleButton";

const DEMO_PASSWORD = "Demo1234!";

const DEMO_ACCOUNTS = [
  {
    role: "Student",
    name: "Jordan Blake",
    email: "jordan@skillforge.demo",
    description: "Enrolled courses, progress, a certificate and a wishlist.",
    icon: GraduationCap,
    accent: "text-sky-300 bg-sky-400/10 ring-sky-400/25",
  },
  {
    role: "Instructor",
    name: "Marcus Reed",
    email: "marcus@skillforge.demo",
    description: "Teaching dashboard, sales, students and payouts.",
    icon: Presentation,
    accent: "text-violet-300 bg-violet-400/10 ring-violet-400/25",
  },
  {
    role: "Admin",
    name: "Ava Mitchell",
    email: "admin@skillforge.demo",
    description: "The Filament admin panel. Read-only in this demo.",
    icon: ShieldCheck,
    accent: "text-amber-300 bg-amber-400/10 ring-amber-400/25",
    href: "/admin",
    hrefLabel: "Open admin panel",
  },
];

export default function Login() {
  const loginMutation = useLogin();
  const [showPassword, setShowPassword] = useState(false);
  const [prefill, setPrefill] = useState({ email: "", password: "" });
  const [selectedRole, setSelectedRole] = useState(null);

  const fillAccount = (account) => {
    setPrefill({ email: account.email, password: DEMO_PASSWORD });
    setSelectedRole(account.role);
  };

  return (
    <div className="flex min-h-screen items-center justify-center px-4 py-10">
      <div className="grid w-full max-w-5xl gap-6 lg:grid-cols-[minmax(0,1fr)_390px]">
        <div className="w-full max-w-md justify-self-center rounded-2xl bg-white p-6 shadow-2xl dark:bg-gray-950 dark:shadow-gray-600 lg:justify-self-end">
          <h1 className="mb-2 text-center text-2xl font-semibold">Login</h1>
          <p className="mb-5 text-center text-sm text-gray-500 dark:text-gray-400">
            Welcome back to the SkillForge demo.
          </p>

          <Formik
            initialValues={{ email: prefill.email, password: prefill.password }}
            enableReinitialize
            validationSchema={YupObject({
              email: emailSchema,
              password: passwordSchema,
            })}
            onSubmit={(values, { setErrors }) => {
              try {
                loginMutation.mutate({
                  email: values.email,
                  password: values.password,
                });
              } catch (err) {
                if (err.status === 422 && err.data?.errors) {
                  setErrors(err.data.errors);
                }
              }
            }}
          >
            {({ errors, touched, handleSubmit, getFieldProps }) => (
              <form className="space-y-4" onSubmit={handleSubmit} noValidate>
                <Input
                  type="text"
                  name="email"
                  placeholder="Email"
                  {...getFieldProps("email")}
                />
                {errors.email && touched.email ? (
                  <div className="flex items-center gap-2 rounded-lg px-3 py-1 text-sm text-red-700 shadow-sm animate-shake">
                    <svg
                      className="h-4 w-4 text-red-500"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="2"
                      viewBox="0 0 24 24"
                    >
                      <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                      />
                    </svg>
                    {errors.email}
                  </div>
                ) : null}
                <div className="relative">
                  <Input
                    type={showPassword ? "text" : "password"}
                    name="password"
                    placeholder="Password"
                    className="pr-10"
                    {...getFieldProps("password")}
                  />
                  <button
                    type="button"
                    aria-label={showPassword ? "Hide password" : "Show password"}
                    aria-pressed={showPassword}
                    onClick={() => setShowPassword((visible) => !visible)}
                    className="absolute inset-y-0 right-0 flex items-center px-3 text-gray-500 hover:text-gray-700 dark:hover:text-gray-300"
                  >
                    {showPassword ? (
                      <EyeOff className="h-6 w-6" aria-hidden="true" />
                    ) : (
                      <Eye className="h-6 w-6" aria-hidden="true" />
                    )}
                  </button>
                </div>
                {errors.password && touched.password ? (
                  <div className="flex items-center gap-2 rounded-lg px-3 py-1 text-sm text-red-700 shadow-sm animate-shake">
                    <svg
                      className="h-4 w-4 text-red-500"
                      fill="none"
                      stroke="currentColor"
                      strokeWidth="2"
                      viewBox="0 0 24 24"
                    >
                      <path
                        strokeLinecap="round"
                        strokeLinejoin="round"
                        d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                      />
                    </svg>
                    {errors.password}
                  </div>
                ) : null}
                <Button type="submit" className="w-full">
                  {loginMutation.isPending ? <Spinner /> : "Login"}
                </Button>
              </form>
            )}
          </Formik>

          <div className="mt-4 text-center text-sm">
            <Link
              href="/forgot-password"
              className="text-blue-600 hover:underline"
            >
              Forgot password?
            </Link>
          </div>

          <div className="my-4 flex items-center gap-3">
            <div className="h-px flex-1 bg-gray-200 dark:bg-gray-800" />
            <span className="text-xs uppercase tracking-wide text-gray-400">
              or
            </span>
            <div className="h-px flex-1 bg-gray-200 dark:bg-gray-800" />
          </div>

          <GoogleButton />

          <div className="mt-6 text-center text-sm">
            Don’t have an account?{" "}
            <Link href="/register" className="text-blue-600 hover:underline">
              Register
            </Link>
          </div>
        </div>

        <aside className="w-full rounded-2xl border border-white/10 bg-gray-950/90 p-6 shadow-2xl">
          <div className="mb-5">
            <p className="mb-1 text-[11px] font-semibold uppercase tracking-[0.18em] text-amber-300">
              Read-only demo
            </p>
            <h2 className="text-xl font-semibold text-white">Try a demo account</h2>
            <p className="mt-2 text-sm leading-6 text-gray-400">
              Pick a role to fill the login form. Every account uses the same
              password, and the demo data is restored nightly.
            </p>
          </div>

          <div className="space-y-2.5">
            {DEMO_ACCOUNTS.map((account) => {
              const Icon = account.icon;
              const selected = selectedRole === account.role;

              return (
                <div
                  key={account.role}
                  className={`rounded-xl border p-3 transition ${
                    selected
                      ? "border-amber-300/50 bg-amber-300/[0.07]"
                      : "border-white/10 bg-white/[0.03] hover:border-white/20"
                  }`}
                >
                  <button
                    type="button"
                    onClick={() => fillAccount(account)}
                    className="flex w-full items-start gap-3 text-left"
                  >
                    <span
                      className={`mt-0.5 inline-flex size-9 shrink-0 items-center justify-center rounded-lg ring-1 ${account.accent}`}
                    >
                      <Icon className="size-4" aria-hidden="true" />
                    </span>
                    <span className="min-w-0 flex-1">
                      <span className="flex items-center gap-2">
                        <span className="text-sm font-semibold text-white">
                          {account.role}
                        </span>
                        <span className="truncate text-xs text-gray-500">
                          {account.name}
                        </span>
                      </span>
                      <span className="mt-0.5 block truncate text-xs text-gray-400">
                        {account.email}
                      </span>
                      <span className="mt-1 block text-[11px] leading-4 text-gray-500">
                        {account.description}
                      </span>
                    </span>
                    <Copy className="mt-1 size-3.5 shrink-0 text-gray-500" aria-hidden="true" />
                  </button>

                  {account.href ? (
                    <a
                      href={account.href}
                      className="mt-2 inline-flex items-center gap-1 pl-12 text-xs font-medium text-amber-300 hover:text-amber-200"
                    >
                      {account.hrefLabel}
                      <ArrowUpRight className="size-3.5" aria-hidden="true" />
                    </a>
                  ) : null}
                </div>
              );
            })}
          </div>

          <div className="mt-5 rounded-xl border border-white/10 bg-black/30 p-3">
            <div className="flex items-center justify-between gap-3">
              <span className="text-[11px] uppercase tracking-wide text-gray-500">
                Password for all accounts
              </span>
              <code className="rounded bg-white/10 px-2 py-1 text-xs font-semibold text-amber-200">
                {DEMO_PASSWORD}
              </code>
            </div>
            <p className="mt-2 text-[11px] leading-4 text-gray-500">
              {selectedRole
                ? `${selectedRole} credentials filled — press Login to continue.`
                : "Click an account card to fill the form."}
            </p>
          </div>

          <p className="mt-4 text-[11px] leading-4 text-gray-500">
            This is a shared demo: do not enter personal information. Actions
            that would change the product are disabled and every night the
            database is rebuilt from the original seed data.
          </p>
        </aside>
      </div>
    </div>
  );
}
