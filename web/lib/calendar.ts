// PUB-04 · Fechas del calendario. Un «día» es siempre AAAA-MM-DD en la zona horaria de la marca; las horas se guardan en UTC.
import { dayKey, time } from "./format";

export const HOME_TZ = "America/Lima";
export const DOW = ["Lun", "Mar", "Mié", "Jue", "Vie", "Sáb", "Dom"];

const utc = (day: string) => new Date(day + "T00:00:00Z");
export const addDays = (day: string, n: number) => { const d = utc(day); d.setUTCDate(d.getUTCDate() + n); return d.toISOString().slice(0, 10); };
export const addMonths = (day: string, n: number) => { const d = utc(day.slice(0, 7) + "-01"); d.setUTCMonth(d.getUTCMonth() + n); return d.toISOString().slice(0, 10); };
/** 0 = lunes … 6 = domingo */
export const dow = (day: string) => (utc(day).getUTCDay() + 6) % 7;
export const weekStart = (day: string) => addDays(day, -dow(day));
export const daysBetween = (a: string, b: string) => Math.round((utc(b).getTime() - utc(a).getTime()) / 86_400_000);
export const today = (tz = HOME_TZ) => dayKey(new Date(), tz);

/** Semanas completas que cubren el mes: cinco o seis, según el mes (como en el prototipo). */
export function monthDays(day: string): string[] {
  const first = day.slice(0, 7) + "-01", start = weekStart(first), last = addDays(addMonths(first, 1), -1);
  return Array.from({ length: (Math.floor(daysBetween(start, last) / 7) + 1) * 7 }, (_, i) => addDays(start, i));
}

/** Convierte un día y una hora de la zona de la marca al instante exacto. */
export function toInstant(day: string, hhmm: string, tz = HOME_TZ): string {
  const wanted = new Date(`${day}T${hhmm}:00Z`).getTime();
  let at = wanted;
  // Dos pasadas bastan también en los días con cambio de horario.
  for (let i = 0; i < 2; i++) {
    const shown = new Date(`${dayKey(new Date(at), tz)}T${time(new Date(at).toISOString(), tz)}:00Z`).getTime();
    at += wanted - shown;
  }
  return new Date(at).toISOString();
}

const fmt = (o: Intl.DateTimeFormatOptions) => { const f = new Intl.DateTimeFormat("es-PE", { ...o, timeZone: "UTC" }); return (day: string) => f.format(utc(day)).replace(/\./g, ""); };
/** «lun 2 nov» */
export const dayLabel = (day: string) => fmt({ weekday: "short", day: "numeric", month: "short" })(day).replace(",", "");
export const dayLong = (day: string) => fmt({ weekday: "long", day: "numeric", month: "long", year: "numeric" })(day);
export const monthLabel = (day: string) => { const t = fmt({ month: "long" })(day); return t.charAt(0).toUpperCase() + t.slice(1) + " " + day.slice(0, 4); };

export type Can = Record<"edit" | "move" | "schedule" | "cancel" | "delete" | "duplicate" | "request_approval" | "remind" | "decide" | "restore", boolean>;
export type Item = {
  id: string; brand_id: string; brand_name: string; brand_color: string | null; timezone: string; client_id: string | null; client_name: string | null; title: string; base_text: string; status: string;
  scheduled_at: string | null; created_at: string; campaign_id: string | null; campaign_name: string | null; repeats: "weekly" | "monthly" | null; thumb: { id: string; kind: "image" | "video"; name: string } | null; can: Can;
  variants: { id: string; platform: string; format: string; status: string; scheduled_at: string | null; attempts: number }[];
};
/** Una tarjeta: las redes de una publicación que salen a la misma hora. Si cada red tiene su hora, hay una tarjeta por hora. */
export type Card = { key: string; item: Item; at: string; day: string; time: string; platforms: string[]; status: string };

export function toCards(items: Item[], platform?: string): Card[] {
  const out: Card[] = [];
  for (const item of items) {
    const groups = new Map<string, Item["variants"]>();
    for (const v of item.variants) {
      if (v.scheduled_at === null || (platform && v.platform !== platform)) continue;
      groups.set(v.scheduled_at, [...(groups.get(v.scheduled_at) ?? []), v]);
    }
    for (const [at, vs] of groups) {
      out.push({ key: item.id + at, item, at, day: dayKey(at, item.timezone), time: time(at, item.timezone), platforms: vs.map((v) => v.platform), status: item.status });
    }
  }
  return out.sort((a, b) => (a.day + a.time).localeCompare(b.day + b.time) || a.item.title.localeCompare(b.item.title));
}

export type CalendarDate = { id: string; name: string; kind: "holiday" | "commercial" | "custom"; date_on: string; idea_hint: string | null; source: "commercial" | "custom" };
export const KIND: Record<string, [string, string]> = { holiday: ["Feriado", "neutral"], commercial: ["Comercial", "accent"], custom: ["Propia", "accent"] };

/** Clase de color del prototipo para cada estado. */
export const TONE: Record<string, string> = {
  draft: "draft", pending_approval: "wait", changes_requested: "wait", scheduled: "ok", publishing: "pub", published: "pub", partially_published: "wait", failed: "fail", cancelled: "draft",
};
