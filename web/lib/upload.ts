"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { api } from "./api";

export type Uploaded = { id: string; name: string; kind: "image" | "video"; width?: number | null; height?: number | null; duration?: number | null; mime_type?: string | null; size_bytes?: number };
export type Pending = { key: string; name: string; kind: "image" | "video"; url: string; progress: number };
export type Rejected = { key: string; name: string; why: string };

/** Mismo límite que la API (PLANNIO_MEDIA_MAX_MB): aquí solo evita esperar una subida que se va a rechazar. */
export const MAX_MB = 200;
export const ACCEPT = "image/jpeg,image/png,image/webp,video/mp4,video/quicktime,video/webm,.jpg,.jpeg,.png,.webp,.mp4,.mov,.webm";
export const FORMATS = "JPG, PNG, WebP, MP4, MOV o WebM";
const KIND: Record<string, "image" | "video"> = { jpg: "image", jpeg: "image", png: "image", webp: "image", mp4: "video", mov: "video", webm: "video" };
const kindOf = (f: File) => KIND[f.name.split(".").pop()?.toLowerCase() ?? ""];

/** Medidas y duración leídas en el navegador: sirven cuando el servidor no puede leerlas. */
function facts(url: string, kind: "image" | "video"): Promise<Record<string, string>> {
  return new Promise((done) => {
    const t = setTimeout(() => done({}), 4000), end = (r: Record<string, string>) => { clearTimeout(t); done(r); };
    if (kind === "image") { const i = new Image(); i.onload = () => end({ width: String(i.naturalWidth), height: String(i.naturalHeight) }); i.onerror = () => end({}); i.src = url; return; }
    const v = document.createElement("video");
    v.preload = "metadata"; v.muted = true;
    v.onloadedmetadata = () => end({ ...(v.videoWidth ? { width: String(v.videoWidth), height: String(v.videoHeight) } : {}), ...(Number.isFinite(v.duration) ? { duration: v.duration.toFixed(2) } : {}) });
    v.onerror = () => end({});
    v.src = url;
  });
}

function send(form: FormData, onProgress: (p: number) => void): Promise<Uploaded> {
  // fetch no informa el avance de la subida; XMLHttpRequest sí.
  return new Promise((ok, no) => {
    const x = new XMLHttpRequest(), t = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
    x.open("POST", "/api/media");
    x.setRequestHeader("Accept", "application/json");
    x.setRequestHeader("X-Requested-With", "XMLHttpRequest");
    if (t) x.setRequestHeader("X-XSRF-TOKEN", decodeURIComponent(t[1]!));
    x.upload.onprogress = (e) => e.lengthComputable && onProgress(e.loaded / e.total);
    x.onerror = () => no(new Error("Se cortó la conexión mientras se subía. Inténtalo de nuevo."));
    x.onload = () => {
      let d: { message?: string } | null = null;
      try { d = JSON.parse(x.responseText); } catch { /* el servidor no respondió en JSON */ }
      if (x.status >= 200 && x.status < 300 && d) ok(d as Uploaded);
      else no(new Error(d?.message ?? (x.status === 413 ? `El archivo supera los ${MAX_MB} MB.` : "No se pudo guardar el archivo. Inténtalo de nuevo.")));
    };
    x.send(form);
  });
}

/** Subida de varios archivos, uno tras otro, con miniatura inmediata, avance y el motivo exacto si uno se rechaza. */
export function useUploads(onDone: (m: Uploaded) => void) {
  const [pending, setPending] = useState<Pending[]>([]);
  const [rejected, setRejected] = useState<Rejected[]>([]);
  const done = useRef(onDone);
  useEffect(() => { done.current = onDone; });
  const add = useCallback(async (list: FileList | File[] | null, brand: string): Promise<number> => {
    const files = Array.from(list ?? []);
    if (files.length === 0) return 0;
    const bad: Rejected[] = [], good: { f: File; p: Pending }[] = [];
    files.forEach((f, i) => {
      const kind = kindOf(f), key = `${Date.now()}-${i}-${f.name}`;
      if (!kind) bad.push({ key, name: f.name, why: `No es un formato admitido. Usa ${FORMATS}.` });
      else if (f.size === 0) bad.push({ key, name: f.name, why: "El archivo está vacío." });
      else if (f.size > MAX_MB * 1_048_576) bad.push({ key, name: f.name, why: `Pesa más de ${MAX_MB} MB.` });
      else good.push({ f, p: { key, name: f.name, kind, url: URL.createObjectURL(f), progress: 0 } });
    });
    setRejected(bad);
    setPending((s) => [...s, ...good.map((g) => g.p)]);
    await api("/me").catch(() => {}); // Deja lista la cookie de formularios antes de subir.
    let n = 0;
    for (const { f, p } of good) {
      const form = new FormData();
      form.append("brand_id", brand);
      for (const [k, v] of Object.entries(await facts(p.url, p.kind))) form.append(k, v);
      form.append("file", f);
      try { done.current(await send(form, (v) => setPending((s) => s.map((x) => (x.key === p.key ? { ...x, progress: v } : x))))); n++; }
      catch (e) { setRejected((s) => [...s, { key: p.key, name: f.name, why: e instanceof Error ? e.message : "No se pudo subir." }]); }
      setPending((s) => s.filter((x) => x.key !== p.key));
      URL.revokeObjectURL(p.url);
    }
    return n;
  }, []);
  return { pending, rejected, add, clear: () => setRejected([]) };
}
