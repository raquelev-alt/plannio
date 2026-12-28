import { PLATFORM } from "./format";

export type Problem = { code: string; message: string } | null;
export type AccountState = "connected" | "expiring" | "disconnected" | "error" | "missing_permissions" | "reconnect";
export type Account = {
  id: string; platform_code: string; platform_name: string; kind: string; supports_publish: boolean; display_name: string; handle: string | null; picture: string | null; status: string; state: AccountState;
  connected_at: string | null; token_expires_at: string | null; last_synced_at: string | null; last_error: string | null; auto_renews: boolean; is_sample: boolean;
  permissions: string[]; missing: { scope: string; label: string; kind: string }[]; publish_blocker: Problem;
};
export type Network = { platform: string; name: string; group: string; configured: boolean; permissions: { label: string; kind: string }[] };
export type Connections = { accounts: Account[]; networks: Network[]; demo: boolean; can_manage: boolean; can_request: boolean };
export type Candidate = { key: string; platform: string; name: string; handle: string | null; picture: string | null; currency: string | null; already: boolean; other_brand: string | boolean | null; missing: { label: string; kind: string }[] | string[] };
export type Exchange = { pending: string; brand_id: string; group: string; demo: boolean; problems: { platform: string; message: string }[]; accounts: Candidate[] };

export const STATE: Record<AccountState, [string, string]> = {
  connected: ["Conectada", "good"], expiring: ["Por vencer", "warn"], disconnected: ["Desconectada", "neutral"], error: ["Error de autorización", "bad"], missing_permissions: ["Permisos insuficientes", "warn"], reconnect: ["Requiere reconexión", "bad"],
};
/** Qué se puede hacer en cada red, en una línea. */
export const NET: Record<string, string> = {
  facebook: "Publica en tus páginas y mide su alcance.", instagram: "Fotos, carruseles, reels e historias en cuentas de empresa o creador.", tiktok: "Publica videos y fotos, y revisa su rendimiento.", linkedin: "Publica en la página de empresa.",
  youtube: "Sube videos y Shorts a tu canal.", google_business: "Novedades y reseñas de tu local.", meta_ads: "Campañas, gasto y resultados en Meta.", google_ads: "Campañas, gasto y resultados en Google.", ga4: "Visitas y conversiones de tu sitio web.",
};
export const SECTIONS: [string, string[]][] = [["Redes sociales", ["facebook", "instagram", "tiktok", "linkedin", "youtube", "google_business"]], ["Anuncios y analítica", ["meta_ads", "google_ads", "ga4"]]];
/** Nombre de la pantalla de autorización que se abre. */
export const PROVIDER: Record<string, string> = { meta: "Facebook", google: "Google", tiktok: "TikTok", linkedin: "LinkedIn" };
export const nameOf = (code: string) => PLATFORM[code]?.[2] ?? code;
export const list = (names: string[]) => (names.length < 2 ? names.join("") : names.slice(0, -1).join(", ") + " y " + names[names.length - 1]);

/** Lo que hay que recordar mientras la persona está en la pantalla de la red. No guarda ningún permiso ni clave. */
export type Trip = { mode: "app"; brand: string; back?: string } | { mode: "link"; token: string };
const KEY = "pln_autorizacion";
export const saveTrip = (t: Trip) => sessionStorage.setItem(KEY, JSON.stringify(t));
export function readTrip(): Trip | null { try { return JSON.parse(sessionStorage.getItem(KEY) ?? "null") as Trip | null; } catch { return null; } }
export const clearTrip = () => sessionStorage.removeItem(KEY);
