// PUB-01/02/03 · Modelo del editor de publicaciones: qué se edita y qué se envía a la API.
import { addDays, today, toInstant } from "@/lib/calendar";
import { dayKey, time } from "@/lib/format";
import type { Detail } from "@/components/content-detail";

export type Account = { id: string; platform_code: string; display_name: string; handle?: string | null; status: string; is_sample?: boolean; publish_blocker?: { code: string; message: string } | null };
export type Format = { platform_code: string; format: string; name: string; text_limit: number | null; supports_publish: boolean };
export type Media = { id: string; name: string; kind: "image" | "video"; duration?: number | null; mime_type?: string | null };
/** Formatos que todavía no se pueden enviar por la API de la red: no se ofrecen. */
export const NOT_YET = ["li_carousel", "gbp_offer", "gbp_event"];
export type TikTok = { privacy_level: string; allow_comment: boolean; allow_duet: boolean; allow_stitch: boolean; commercial: boolean; commercial_your_brand: boolean; commercial_branded_content: boolean; consent: boolean };
export type Mode = "now" | "schedule" | "draft";
export type Draft = {
  id: string | null; lock: number; status: string; brand: string; title: string; text: string; first: string; accounts: string[]; formats: Record<string, string>; texts: Record<string, string>; media: Media[];
  mode: Mode; same: boolean; date: string; time: string; per: Record<string, { date: string; time: string }>; approval: boolean; ai: boolean; cta: string; ctaUrl: string; campaign: string; commercialDate: string | null;
  repeat: "" | "weekly" | "monthly"; until: string; tiktok: TikTok;
};
export const NO_TIKTOK: TikTok = { privacy_level: "", allow_comment: false, allow_duet: false, allow_stitch: false, commercial: false, commercial_your_brand: false, commercial_branded_content: false, consent: false };
export const CTAS: [string, string][] = [["", "Sin botón"], ["book", "Reservar"], ["call", "Llamar"], ["learn_more", "Más información"], ["order", "Comprar"], ["sign_up", "Registrarse"], ["get_offer", "Ver oferta"]];
export const PRIVACY: [string, string, string][] = [["PUBLIC_TO_EVERYONE", "Todos", "todos"], ["MUTUAL_FOLLOW_FRIENDS", "Amigos", "amigos"], ["FOLLOWER_OF_CREATOR", "Seguidores", "seguidores"], ["SELF_ONLY", "Solo yo", "solo la cuenta"]];
export const VIDEO_ONLY = ["reel", "yt_short", "yt_video"];
const NEEDS_MEDIA = ["instagram", "tiktok", "youtube"];

export function blank(brand: string, p: URLSearchParams): Draft {
  const day = p.get("fecha"), hour = p.get("hora");
  return {
    id: null, lock: 0, status: "", brand, title: "", text: p.get("texto") ?? "", first: "", accounts: [], formats: {}, texts: {}, media: [], mode: "schedule", same: true,
    date: day && /^\d{4}-\d{2}-\d{2}$/.test(day) && day >= today() ? day : addDays(today(), 3), time: hour && /^\d{2}:\d{2}$/.test(hour) ? hour : "19:00", per: {}, approval: true, ai: false, cta: "", ctaUrl: "", campaign: "",
    commercialDate: p.get("fecha_comercial"), repeat: "", until: "", tiktok: NO_TIKTOK,
  };
}

export function fromDetail(d: Detail): Draft {
  const on = d.variants.filter((v) => v.status !== "cancelled" || d.status === "cancelled");
  const firstAt = on.map((v) => v.scheduled_at).filter(Boolean).sort()[0] ?? null;
  const tz = d.timezone, tt = on.find((v) => v.tiktok)?.tiktok, gb = on.find((v) => v.platform_code === "google_business");
  return {
    id: d.id, lock: d.lock_version, status: d.status, brand: d.brand_id, title: d.title, text: d.base_text, first: d.first_comment ?? "", accounts: on.map((v) => v.social_account_id), formats: Object.fromEntries(on.map((v) => [v.social_account_id, v.format])),
    texts: Object.fromEntries(on.filter((v) => v.text_override !== null).map((v) => [v.social_account_id, v.text_override!])), media: d.media, mode: d.status === "draft" && !firstAt ? "draft" : "schedule",
    same: new Set(on.map((v) => v.scheduled_at)).size <= 1, date: firstAt ? dayKey(firstAt, tz) : "", time: firstAt ? time(firstAt, tz) : "19:00",
    per: Object.fromEntries(on.filter((v) => v.scheduled_at).map((v) => [v.social_account_id, { date: dayKey(v.scheduled_at!, tz), time: time(v.scheduled_at!, tz) }])), approval: d.approval_required, ai: d.ai_generated,
    cta: gb?.cta_type ?? "", ctaUrl: gb?.cta_url ?? "", campaign: d.campaign?.id ?? "", commercialDate: d.commercial_date_id, repeat: d.recurrence?.frequency ?? "", until: d.recurrence?.until_on ?? "",
    tiktok: tt ? { ...tt, commercial: tt.commercial_your_brand || tt.commercial_branded_content } : NO_TIKTOK,
  };
}

export const textFor = (d: Draft, account: string) => d.texts[account] ?? d.text;
export const whenFor = (d: Draft, account: string) => (d.same ? { date: d.date, time: d.time } : d.per[account] ?? { date: d.date, time: d.time });

/** Lo que la red rechazaría por sus archivos (las mismas reglas que revisa la API). Es un aviso: el borrador se puede guardar igual. */
export function mediaWarnings(d: Draft, chosen: Account[], names: Record<string, string>): string[] {
  const out: string[] = [], n = d.media.length, videos = d.media.filter((m) => m.kind === "video"), secs = videos[0]?.duration ?? null;
  for (const a of chosen) {
    const p = a.platform_code, f = d.formats[a.id] ?? "", name = names[p] ?? p, say = (t: string) => out.push(`${name}: ${t}`);
    if (NOT_YET.includes(f)) say("ese formato todavía no se puede enviar desde Plannio. Elige otro en el paso 2.");
    else if (n === 0 && NEEDS_MEDIA.includes(p)) out.push(`${name} no publica solo texto: agrega ${VIDEO_ONLY.includes(f) ? "un video" : "una imagen o un video"}.`);
    else if (VIDEO_ONLY.includes(f) && videos.length === 0) out.push(`El formato elegido en ${name} necesita un video.`);
    else if (VIDEO_ONLY.includes(f) && n > 1) say("ese formato lleva un solo video, sin otros archivos.");
    else if (f === "carousel" && n < 2) out.push(`El carrusel de ${name} necesita al menos dos archivos.`);
    else if (f === "story" && n !== 1) say("una historia lleva una sola foto o video.");
    else if (p === "instagram" && n > 10) say("admite hasta 10 archivos.");
    else if (["facebook", "linkedin", "tiktok"].includes(p) && videos.length > 0 && n > 1) say("no mezcla un video con otros archivos en la misma publicación.");
    else if (p === "google_business" && videos.length > 0) say("solo admite fotos.");
    else if (p === "google_business" && !textFor(d, a.id).trim()) say("escribe el texto de la novedad.");
    else if (secs !== null && ((f === "yt_short" && secs > 180) || (f === "story" && secs > 60) || (p === "facebook" && f === "reel" && (secs < 3 || secs > 90)) || (p === "instagram" && (secs < 3 || secs > 900)))) say(f === "yt_short" ? "un Short dura 3 minutos como máximo." : f === "story" ? "el video de una historia dura 60 segundos como máximo." : p === "facebook" ? "un reel dura entre 3 y 90 segundos." : "el video debe durar entre 3 segundos y 15 minutos.");
  }
  return out;
}

/** Pasos del creador. Cada motivo de error sabe en qué paso se corrige. */
export type Step = 1 | 2 | 3 | 4;
export const STEPS: [Step, string][] = [[1, "Contenido"], [2, "Adaptar por red"], [3, "Programación"], [4, "Confirmación"]];
export const stepOf = (why: string): Step => (/^(TikTok|El texto supera|Google)/.test(why) ? 2 : /fecha/i.test(why) ? 3 : 1);

/** Primer motivo por el que no se puede guardar, programar o publicar; null si todo está listo. */
export function problem(d: Draft, chosen: Account[], limits: Record<string, number | null>, names: Record<string, string>, tz: string): string | null {
  if (!d.text.trim() && d.media.length === 0 && !d.title.trim()) return "Agrega un diseño o un texto antes de guardar.";
  const tt = chosen.some((a) => a.platform_code === "tiktok");
  // TikTok obliga a guardar estas opciones junto con la publicación, también en borrador.
  if (tt && !d.tiktok.privacy_level) return "TikTok: elige quién puede ver el video.";
  if (tt && d.tiktok.commercial && !d.tiktok.commercial_your_brand && !d.tiktok.commercial_branded_content) return "TikTok: indica si el contenido promociona tu marca o es contenido de marca.";
  if (tt && !d.tiktok.consent) return "TikTok: falta aceptar la declaración de contenido.";
  const over = chosen.filter((a) => { const l = limits[a.platform_code]; return l != null && [...textFor(d, a.id)].length > l; });
  if (over.length > 0) return `El texto supera el límite en ${over.map((a) => names[a.platform_code]).join(" y ")}. Acórtalo en su pestaña.`;
  if (chosen.some((a) => a.platform_code === "google_business") && d.cta && d.cta !== "call" && !/^https?:\/\/\S+\.\S+/.test(d.ctaUrl)) return "Google Business: escribe el enlace del botón, con https://";
  if (d.mode === "draft") return null;
  if (chosen.length === 0) return "Elige al menos una red.";
  if (d.mode === "schedule") for (const a of chosen) {
    const w = whenFor(d, a.id);
    if (!w.date || !w.time) return "Elige la fecha y la hora.";
    if (new Date(toInstant(w.date, w.time, tz)) <= new Date()) return "Elige una fecha y hora futuras.";
  }
  return null;
}

export function payload(d: Draft, chosen: Account[], tz: string) {
  const { commercial, ...tiktok } = d.tiktok;
  return {
    brand_id: d.brand, title: (d.title.trim() || d.text.trim().split("\n")[0] || d.media[0]?.name || "Publicación").slice(0, 80), base_text: d.text, first_comment: d.first.trim() || null, approval_required: d.approval && d.mode !== "now", ai_generated: d.ai, same_schedule: d.same,
    commercial_date_id: d.commercialDate, campaign_id: d.campaign || null, recurrence: d.repeat && d.mode === "schedule" ? { frequency: d.repeat, until_on: d.until || null } : null, media_asset_ids: d.media.map((m) => m.id),
    ...(d.id ? { lock_version: d.lock } : {}),
    variants: chosen.map((a) => {
      const w = whenFor(d, a.id);
      return {
        social_account_id: a.id, format: d.formats[a.id], text_override: d.texts[a.id] ?? null, scheduled_at: d.mode !== "now" && w.date && w.time ? toInstant(w.date, w.time, tz) : null,
        ...(a.platform_code === "google_business" ? { cta_type: d.cta || null, cta_url: d.cta && d.cta !== "call" ? d.ctaUrl : null } : {}),
        ...(a.platform_code === "tiktok" ? { tiktok: { ...tiktok, commercial_your_brand: commercial && tiktok.commercial_your_brand, commercial_branded_content: commercial && tiktok.commercial_branded_content } } : {}),
      };
    }),
  };
}
