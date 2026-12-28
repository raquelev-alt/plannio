// FUN-06 · Formatos de Perú (es-PE). Las fechas se guardan en UTC y se muestran en la zona de la marca (America/Lima por defecto).
const TZ = "America/Lima";

export const num = (v: number | string | null | undefined, digits = 0) =>
  v === null || v === undefined || v === "" ? "—" : new Intl.NumberFormat("es-PE", { maximumFractionDigits: digits, minimumFractionDigits: digits }).format(Number(v));

export const soles = (v: number | string | null | undefined, digits = 2) =>
  v === null || v === undefined || v === "" ? "—" : "S/ " + new Intl.NumberFormat("es-PE", { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(Number(v));

export function compact(v: number | string | null | undefined): string {
  if (v === null || v === undefined || v === "") return "—";
  const n = Number(v);
  if (Math.abs(n) >= 1_000_000) return num(n / 1_000_000, 1) + " M";
  if (Math.abs(n) >= 10_000) return num(Math.round(n / 1000)) + " mil";
  return num(n);
}

export const pct = (v: number | null | undefined) => (v === null || v === undefined ? "" : (v > 0 ? "+" : "") + num(v, 1) + "%");

export function date(v: string | null | undefined, tz = TZ): string {
  if (!v) return "—";
  return new Intl.DateTimeFormat("es-PE", { day: "numeric", month: "short", year: "numeric", timeZone: tz }).format(new Date(v)).replace(/\./g, "");
}

export function dateTime(v: string | null | undefined, tz = TZ): string {
  if (!v) return "—";
  return new Intl.DateTimeFormat("es-PE", { weekday: "short", day: "numeric", month: "short", hour: "2-digit", minute: "2-digit", hour12: false, timeZone: tz }).format(new Date(v)).replace(/\./g, "");
}

export const time = (v: string, tz = TZ) => new Intl.DateTimeFormat("es-PE", { hour: "2-digit", minute: "2-digit", hour12: false, timeZone: tz }).format(new Date(v));

/** Día (AAAA-MM-DD) de una fecha en la zona indicada. */
export const dayKey = (v: string | Date, tz = TZ) => new Intl.DateTimeFormat("en-CA", { timeZone: tz, year: "numeric", month: "2-digit", day: "2-digit" }).format(new Date(v));

export const initials = (name: string) => name.split(/\s+/).map((w) => w.replace(/^[^\p{L}\p{N}]+/u, "")).filter(Boolean).slice(0, 2).map((w) => w[0]!.toUpperCase()).join("");

export const STATUS: Record<string, [string, string]> = {
  draft: ["Borrador", "neutral"], pending_approval: ["En aprobación", "warn"], changes_requested: ["Cambios pedidos", "warn"], scheduled: ["Programado", "good"],
  publishing: ["En proceso", "ink"], published: ["Publicado", "ink"], partially_published: ["Publicado en parte", "warn"], failed: ["Falló", "bad"], cancelled: ["Cancelado", "neutral"],
  retrying: ["Reintentando", "warn"], connected: ["Conectada", "good"], expiring: ["Por vencer", "warn"], expired: ["Vencida", "bad"], revoked: ["Desconectada", "neutral"],
  error: ["Con error", "bad"], pending: ["Pendiente", "warn"], active: ["Activa", "good"], trial: ["En prueba", "ink"], trialing: ["En prueba", "ink"], past_due: ["Pago vencido", "warn"],
  suspended: ["Suspendida", "bad"], invited: ["Invitado", "warn"], disabled: ["Desactivado", "neutral"], answered: ["Respondida", "good"], sent: ["Enviado", "good"],
  confirmed: ["Confirmada", "good"], attended: ["Asistió", "good"], no_show: ["No asistió", "bad"],
};

export const PLATFORM: Record<string, [string, string, string]> = {
  facebook: ["FB", "#1464D2", "Facebook"], instagram: ["IG", "#C82A60", "Instagram"], tiktok: ["TT", "#111111", "TikTok"], linkedin: ["IN", "#0A66C2", "LinkedIn"],
  youtube: ["YT", "#C4161C", "YouTube"], google_business: ["GB", "#1E7B34", "Google Business"], meta_ads: ["MA", "#334155", "Meta Ads"], google_ads: ["GA", "#334155", "Google Ads"],
  ga4: ["G4", "#B45309", "Google Analytics"], search_console: ["SC", "#475569", "Search Console"], canva: ["CA", "#6D28D9", "Canva"],
};
