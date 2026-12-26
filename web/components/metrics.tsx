import { pct } from "@/lib/format";

export type Summary = {
  days: number; demo_data: boolean;
  todo: { pending_approval: number; failed: number | null; expiring: number | null; drafts: number | null };
  totals: Record<string, number | null>;
  series: { common_code: string; metric_on: string; value: number }[];
  brands: { id: string; name: string; color: string | null; sector: string | null; platforms: string[]; metrics: Record<string, number | null> }[];
  alerts: { id: string; brand_name: string; severity: string; title: string; detail: string | null }[];
};

export function Delta({ v }: { v: number | null | undefined }) {
  if (v === null || v === undefined) return null;
  return <span className={"k-delta " + (v >= 0 ? "up" : "down")}>{pct(v)}</span>;
}

