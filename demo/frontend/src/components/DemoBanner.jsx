import Link from "next/link";

/**
 * The public demo's always-visible explanation. It is intentionally part of
 * the demo copy only (this folder), not of the product itself: a real
 * installation should never show a read-only notice.
 */
export default function DemoBanner({ compact = false }) {
  return (
    <div className="relative z-40 border-b border-amber-300/20 bg-[linear-gradient(90deg,rgba(245,158,11,0.16),rgba(245,158,11,0.05)_45%,rgba(99,102,241,0.10))]">
      <div
        className={`mx-auto flex max-w-7xl flex-wrap items-center gap-x-3 gap-y-1 px-4 text-[12px] leading-5 text-amber-50/90 ${
          compact ? "py-2" : "py-2.5"
        }`}
      >
        <span className="inline-flex items-center gap-1.5 rounded-full border border-amber-300/35 bg-amber-300/10 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-[0.14em] text-amber-200">
          <span className="size-1.5 rounded-full bg-amber-300" aria-hidden="true" />
          Live demo
        </span>

        <p className="min-w-0">
          <span className="font-semibold text-amber-200">Read-only demo.</span>{" "}
          Explore every screen with the sample data — changes are disabled and
          the demo resets every night.
        </p>

        <Link
          href="/login"
          className="ml-auto shrink-0 font-medium text-amber-200 underline decoration-amber-300/40 underline-offset-2 transition hover:text-amber-100"
        >
          Demo accounts
        </Link>
      </div>
    </div>
  );
}
