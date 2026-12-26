"use client";

import { useRef, useState } from "react";
import { Empty, Icon, Load, Modal, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import type { Media } from "./model";

const Tile = ({ m }: { m: Media }) => (m.kind === "video" ? <span className="mt-video"><Icon name="play" size={20} /></span>
  // eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con la sesión
  : <img src={`/api/media/${m.id}/file`} alt="" loading="lazy" />);

/** Diseño: subir archivos, elegir de la biblioteca, ordenar y quitar. */
export function MediaPanel({ brand, media, canUpload, onChange }: { brand: string; media: Media[]; canUpload: boolean; onChange: (m: Media[]) => void }) {
  const toast = useToast();
  const input = useRef<HTMLInputElement>(null);
  const [busy, setBusy] = useState(false);
  const [lib, setLib] = useState(false);
  async function upload(files: FileList | null) {
    if (!files?.length) return;
    setBusy(true);
    let next = media;
    for (const f of Array.from(files)) {
      const form = new FormData();
      form.append("brand_id", brand); form.append("file", f);
      try { const m = await api<Media>("/media", { form }); next = [...next, m]; onChange(next); } catch (e) { toast(`${f.name}: ${e instanceof ApiError ? e.message : "no se pudo subir"}`, { bad: true }); }
    }
    setBusy(false);
    if (input.current) input.current.value = "";
  }
  const swap = (i: number) => { const n = [...media]; [n[i - 1], n[i]] = [n[i]!, n[i - 1]!]; onChange(n); };
  const [over, setOver] = useState(false);
  return (
    <section className={"ed-card ed-media" + (over ? " over" : "")} aria-labelledby="ed-media-h"
      onDragOver={(e) => { if (canUpload && e.dataTransfer.types.includes("Files")) { e.preventDefault(); setOver(true); } }}
      onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setOver(false); }}
      onDrop={(e) => { if (!canUpload || !e.dataTransfer.files.length) return; e.preventDefault(); setOver(false); void upload(e.dataTransfer.files); }}>
      <header><h3 id="ed-media-h">Imágenes y videos</h3>{media.length > 0 && <small>{media.length} {media.length === 1 ? "archivo" : "archivos"}</small>}</header>
      {media.length > 0 && (
        <ol className="mt-list">{media.map((m, i) => (
          <li key={m.id}><div className="mthumb"><Tile m={m} /></div><small title={m.name}>{m.name}</small>
            <button type="button" className="mt-x" onClick={() => onChange(media.filter((x) => x.id !== m.id))} aria-label={`Quitar ${m.name}`}><Icon name="x" size={14} /></button>
            {i > 0 && <button type="button" className="mt-mv" onClick={() => swap(i)} aria-label={`Mover ${m.name} antes`}><Icon name="left" size={14} /></button>}</li>
        ))}</ol>
      )}
      {canUpload && (
        <label className="mt-drop"><Icon name={busy ? "refresh" : "image"} size={24} /><b>{busy ? "Subiendo…" : "Agregar imágenes o videos"}</b><small>o arrástralos y suéltalos aquí</small>
          <input ref={input} type="file" className="sr-only" multiple disabled={busy} accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" onChange={(e) => void upload(e.target.files)} /></label>
      )}
      <button type="button" className="btn mt-lib" onClick={() => setLib(true)}><Icon name="book" size={16} />Elegir de la biblioteca</button>
      {lib && <Library brand={brand} media={media} onClose={() => setLib(false)} onPick={(m) => { onChange(m); setLib(false); }} />}
    </section>
  );
}

function Library({ brand, media, onClose, onPick }: { brand: string; media: Media[]; onClose: () => void; onPick: (m: Media[]) => void }) {
  const q = useApi<{ data: Media[] }>("/media?brand_id=" + brand);
  const [sel, setSel] = useState<Media[]>(media);
  return (
    <Modal title="Elegir de la biblioteca" onClose={onClose} wide>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="La biblioteca está vacía" text="Los archivos que subas para esta marca aparecerán aquí." /> : null)}>
        {(d) => <div className="lib-pick">{d.data.map((m) => { const n = sel.findIndex((x) => x.id === m.id); return <button type="button" key={m.id} aria-pressed={n >= 0} onClick={() => setSel((s) => (n >= 0 ? s.filter((x) => x.id !== m.id) : [...s, m]))}><span className="mthumb"><Tile m={m} />{n >= 0 && <em>{n + 1}</em>}</span><small>{m.name}</small></button>; })}</div>}
      </Load>
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button type="button" className="btn primary" onClick={() => onPick(sel)}>Usar {sel.length === 1 ? "1 archivo" : `${sel.length} archivos`}</button></div>
    </Modal>
  );
}
