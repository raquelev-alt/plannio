import { connection } from "next/server";
import type { Site } from "./site";

const API = process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000";
const FRESH_MS = 60_000;

// Lo último que respondió la API, en memoria del servidor web. Estas páginas nunca se fijan al construir la imagen
// (la API todavía no existe en ese momento): se piden en cada visita y, si la API falla un instante, se muestra lo último conocido.
const memory = new Map<string, { at: number; data: unknown }>();

export async function getPublic<T>(path: string): Promise<T | null> {
  await connection();
  const known = memory.get(path);
  if (known && Date.now() - known.at < FRESH_MS) return known.data as T;
  for (let attempt = 1; attempt <= 2; attempt++) {
    try {
      const r = await fetch(`${API}/api/public/${path}`, { headers: { Accept: "application/json" }, cache: "no-store", signal: AbortSignal.timeout(8000) });
      if (r.status === 404) return null;
      if (r.ok) {
        const data = (await r.json()) as T;
        memory.set(path, { at: Date.now(), data });
        return data;
      }
      console.error(`[sitio] La API respondió ${r.status} en /api/public/${path}`);
    } catch (e) {
      console.error(`[sitio] No se pudo leer ${API}/api/public/${path}: ${e instanceof Error ? e.message : "error"}`);
    }
    if (attempt === 1) await new Promise((ok) => setTimeout(ok, 400));
  }
  return known ? (known.data as T) : null;
}

export const getSite = (): Promise<Site | null> => getPublic<Site>("site");
