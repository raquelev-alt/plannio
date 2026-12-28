"use client";

import { useEffect, useRef, useState } from "react";
import { MediaThumb, Player, UploadErrors, Uploading, clock, fileUrl, typeOf } from "@/components/media-ui";
import { Empty, Icon, Load, Modal, useApi } from "@/components/ui";
import { ACCEPT, MAX_MB, useUploads } from "@/lib/upload";
import type { Media } from "./model";

/** Diseño: subir archivos, elegir de la biblioteca, ordenar, ver y quitar. */
export function MediaPanel({ brand, media, canUpload, onChange }: { brand: string; media: Media[]; canUpload: boolean; onChange: (m: Media[]) => void }) {
  const input = useRef<HTMLInputElement>(null);
  const [lib, setLib] = useState(false);
  const [see, setSee] = useState<Media | null>(null);
  // La subida termina después: hay que sumar a la lista del momento, no a la que había al empezar.
  const now = useRef(media);
  useEffect(() => { now.current = media; }, [media]);
  const up = useUploads((m) => { now.current = [...now.current, m]; onChange(now.current); });
  const busy = up.pending.length > 0;
  const take = (l: FileList | null) => { void up.add(l, brand); };
  const swap = (i: number) => { const n = [...media]; [n[i - 1], n[i]] = [n[i]!, n[i - 1]!]; onChange(n); };
  const [over, setOver] = useState(false);
  return (
    <section className={"ed-card ed-media" + (over ? " over" : "")} aria-labelledby="ed-media-h"
      onDragOver={(e) => { if (canUpload && e.dataTransfer.types.includes("Files")) { e.preventDefault(); setOver(true); } }}
      onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setOver(false); }}
      onDrop={(e) => { if (!canUpload || !e.dataTransfer.files.length) return; e.preventDefault(); setOver(false); take(e.dataTransfer.files); }}>
      <header><h3 id="ed-media-h">Fotos y videos</h3>{media.length > 0 && <small>{media.length} {media.length === 1 ? "archivo" : "archivos"}</small>}</header>
      <UploadErrors items={up.rejected} onClose={up.clear} />
      {(media.length > 0 || busy) && (
        <ol className="mt-list">{media.map((m, i) => (
          <li key={m.id}><button type="button" className="mthumb mt-see" onClick={() => setSee(m)} aria-label={`Ver ${m.name}${m.duration ? `, ${clock(m.duration)}` : ""}`}><MediaThumb m={m} /></button><small title={m.name}>{m.name}</small><small>{[typeOf(m.mime_type, m.name), clock(m.duration)].filter(Boolean).join(", ")}</small>
            <button type="button" className="mt-x" onClick={() => onChange(media.filter((x) => x.id !== m.id))} aria-label={`Quitar ${m.name}`}><Icon name="x" size={14} /></button>
            {i > 0 && <button type="button" className="mt-mv" onClick={() => swap(i)} aria-label={`Mover ${m.name} antes`}><Icon name="left" size={14} /></button>}</li>
        ))}<Uploading items={up.pending} /></ol>
      )}
      {canUpload && (
        <label className="mt-drop"><Icon name="upload" size={24} /><b>{media.length ? "Agregar más" : "Agregar fotos o videos"}</b><small>o arrástralos y suéltalos aquí</small><small>JPG, PNG, WebP, MP4, MOV y WebM, hasta {MAX_MB} MB</small>
          <input ref={input} type="file" className="sr-only" multiple accept={ACCEPT} onChange={(e) => { take(e.target.files); e.target.value = ""; }} /></label>
      )}
      <button type="button" className="btn mt-lib" onClick={() => setLib(true)}><Icon name="book" size={16} />Elegir de la biblioteca</button>
      {lib && <Library brand={brand} media={media} onClose={() => setLib(false)} onPick={(m) => { onChange(m); setLib(false); }} />}
      {see && <Modal title={see.name} onClose={() => setSee(null)} wide><div className="lb-big">{see.kind === "video" ? <Player m={see} /> : (
        // eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con la sesión
        <img src={fileUrl(see.id)} alt={see.name} />)}</div></Modal>}
    </section>
  );
}

function Library({ brand, media, onClose, onPick }: { brand: string; media: Media[]; onClose: () => void; onPick: (m: Media[]) => void }) {
  const q = useApi<{ data: Media[] }>("/media?brand_id=" + brand);
  const [sel, setSel] = useState<Media[]>(media);
  return (
    <Modal title="Elegir de la biblioteca" onClose={onClose} wide>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="La biblioteca está vacía" text="Los archivos que subas para esta marca aparecerán aquí." /> : null)}>
        {(d) => <div className="lib-pick">{d.data.map((m) => { const n = sel.findIndex((x) => x.id === m.id); return <button type="button" key={m.id} aria-pressed={n >= 0} onClick={() => setSel((s) => (n >= 0 ? s.filter((x) => x.id !== m.id) : [...s, m]))}><span className="mthumb"><MediaThumb m={m} />{n >= 0 && <em>{n + 1}</em>}</span><small>{m.name}</small></button>; })}</div>}
      </Load>
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button type="button" className="btn primary" onClick={() => onPick(sel)}>Usar {sel.length === 1 ? "1 archivo" : `${sel.length} archivos`}</button></div>
    </Modal>
  );
}
