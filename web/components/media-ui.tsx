"use client";

import { useState } from "react";
import { Icon } from "./ui";
import type { Pending, Rejected } from "@/lib/upload";

export const fileUrl = (id: string) => `/api/media/${id}/file`;
export const clock = (s: number | null | undefined) => (s == null ? "" : `${Math.floor(Math.round(s) / 60)}:${String(Math.round(s) % 60).padStart(2, "0")}`);
/** Tipo de archivo como lo conoce la gente: MP4, MOV, JPG… */
export const typeOf = (mime: string | null | undefined, name = "") => ({ "image/jpeg": "JPG", "image/png": "PNG", "image/webp": "WebP", "video/mp4": "MP4", "video/quicktime": "MOV", "video/webm": "WebM" })[mime ?? ""] ?? name.split(".").pop()?.toUpperCase() ?? "";

/** Primer cuadro real del video, sin descargarlo entero. Si el navegador no sabe leer ese formato, queda el símbolo de video. */
export function VideoThumb({ id, src, duration }: { id?: string; src?: string; duration?: number | null }) {
  const [bad, setBad] = useState(false);
  return (
    <span className="vt" aria-hidden="true">
      {!bad && <video src={(src ?? fileUrl(id!)) + "#t=0.1"} muted playsInline preload="metadata" tabIndex={-1} onError={() => setBad(true)} />}
      <i><Icon name="play" size={16} /></i>{duration ? <em>{clock(duration)}</em> : null}
    </span>
  );
}

export function MediaThumb({ m }: { m: { id: string; name: string; kind: "image" | "video"; duration?: number | null } }) {
  // eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con la sesión
  return m.kind === "video" ? <VideoThumb id={m.id} duration={m.duration} /> : <img src={fileUrl(m.id)} alt="" loading="lazy" />;
}

/** Reproductor con controles. Explica qué pasa cuando el navegador no puede abrir el formato (por ejemplo, un MOV con HEVC). */
export function Player({ m }: { m: { id: string; name: string } }) {
  const [bad, setBad] = useState(false);
  if (bad) return <div className="vp-bad"><Icon name="alert" size={24} /><b>Tu navegador no puede reproducir este video</b><small>El archivo está guardado y se puede publicar. Para verlo aquí, súbelo como MP4 (H.264).</small><a className="btn small" href={fileUrl(m.id)} download={m.name}><Icon name="download" size={14} />Descargar</a></div>;
  return <video key={m.id} src={fileUrl(m.id)} controls playsInline preload="metadata" aria-label={m.name} onError={() => setBad(true)} />;
}

export function Uploading({ items }: { items: Pending[] }) {
  return <>{items.map((p) => (
    <li key={p.key} className="up"><div className="mthumb">{p.kind === "video" ? <VideoThumb src={p.url} /> : (
      // eslint-disable-next-line @next/next/no-img-element -- vista local del archivo que se está subiendo
      <img src={p.url} alt="" />)}<span className="up-bar" role="progressbar" aria-label={`Subiendo ${p.name}`} aria-valuemin={0} aria-valuemax={100} aria-valuenow={Math.round(p.progress * 100)}><i style={{ width: `${Math.max(4, p.progress * 100)}%` }} /></span></div><small>{p.progress >= 1 ? "Guardando…" : `Subiendo ${Math.round(p.progress * 100)}%`}</small></li>
  ))}</>;
}

export function UploadErrors({ items, onClose }: { items: Rejected[]; onClose: () => void }) {
  if (items.length === 0) return null;
  return <div className="up-err" role="alert"><Icon name="alert" size={18} /><ul>{items.map((r) => <li key={r.key}><b>{r.name}.</b> {r.why}</li>)}</ul><button type="button" className="iconbtn" aria-label="Cerrar aviso" onClick={onClose}><Icon name="x" size={16} /></button></div>;
}
