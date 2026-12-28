"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { Player, UploadErrors, VideoThumb, clock, typeOf } from "@/components/media-ui";
import { SearchBox, Tabs } from "@/components/kit";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Icon, Load, Modal, useAction, useApi, useToast } from "@/components/ui";
import { api } from "@/lib/api";
import { date, num } from "@/lib/format";
import { ACCEPT, MAX_MB, useUploads } from "@/lib/upload";

type Asset = { id: string; brand_id: string; brand_name: string; name: string; kind: "image" | "video"; width: number | null; height: number | null; duration: number | null; mime_type: string | null; created_at: string; size_bytes: number; used_in: number };
type Kind = "all" | "image" | "video";
const size = (b: number) => (b >= 1_048_576 ? num(b / 1_048_576, 1) + " MB" : num(Math.max(1, b / 1024)) + " KB");
const uses = (n: number) => (n === 0 ? "Sin usar" : n === 1 ? "En 1 publicación" : `En ${n} publicaciones`);

function Art({ a, full }: { a: Asset; full?: boolean }) {
  // eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con permisos por marca
  if (a.kind === "image") return <img src={`/api/media/${a.id}/file`} alt={full ? a.name : ""} loading="lazy" />;
  return full ? <Player m={a} /> : <VideoThumb id={a.id} duration={a.duration} />;
}

// MED-01..03 · Biblioteca: buscar, subir (también arrastrando), ver dónde se usa, publicar y eliminar con «Deshacer».
export default function Biblioteca() {
  const { can } = useSession();
  const toast = useToast();
  const { brands, id: brand, choose, q: bq } = useBrand(true);
  const [kind, setKind] = useState<Kind>("all");
  const [text, setText] = useState("");
  const [find, setFind] = useState("");
  useEffect(() => { const t = setTimeout(() => setFind(text.trim()), 250); return () => clearTimeout(t); }, [text]);
  const q = useApi<{ data: Asset[] }>(brand ? "/media?" + new URLSearchParams({ ...(brand !== "all" ? { brand_id: brand } : {}), ...(find ? { q: find } : {}) }) : null);
  const { run } = useAction();
  const input = useRef<HTMLInputElement>(null);
  const [batch, setBatch] = useState(0);
  const uploads = useUploads(() => q.reload());
  const [over, setOver] = useState(false);
  const [open, setOpen] = useState<Asset | null>(null);
  const [wait, setWait] = useState<File[] | null>(null);
  const may = can("media.import") && brands.length > 0;

  async function upload(files: File[], to: string) {
    setWait(null);
    setBatch(files.length);
    const done = await uploads.add(files, to);
    setBatch(0);
    if (done) toast(done === 1 && files.length === 1 ? `«${files[0]!.name}» se subió a la biblioteca` : done === 1 ? "1 archivo se subió a la biblioteca" : `${done} archivos se subieron a la biblioteca`);
  }
  // Con «Todas las marcas» hay que decir a cuál pertenece el archivo: no se elige por la persona.
  const take = (l: FileList | null) => { const files = Array.from(l ?? []); if (!files.length || !may) return; if (brand !== "all") void upload(files, brand); else if (brands.length === 1) void upload(files, brands[0]!.id); else setWait(files); };
  const remove = (a: Asset) => { setOpen(null); void run(() => api(`/media/${a.id}`, { method: "DELETE" }).then(q.reload), `«${a.name}» se eliminó`, () => { void api(`/media/${a.id}/restore`, { method: "POST" }).then(q.reload); }); };

  return (
    <div className={"lb" + (over ? " over" : "")} onDragOver={(e) => { if (may && e.dataTransfer.types.includes("Files")) { e.preventDefault(); setOver(true); } }} onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setOver(false); }}
      onDrop={(e) => { if (!may || !e.dataTransfer.files.length) return; e.preventDefault(); setOver(false); take(e.dataTransfer.files); }}>
      <PageHead title="Biblioteca" text="Imágenes y videos de tus marcas, listos para usar en publicaciones.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}
        {may && <><input ref={input} type="file" multiple accept={ACCEPT} hidden onChange={(e) => { take(e.target.files); e.target.value = ""; }} aria-label="Elegir archivos para subir" />
          <button className="btn primary" disabled={batch > 0} onClick={() => input.current?.click()}><Icon name="upload" size={17} />{batch ? `Subiendo ${Math.min(batch, batch - uploads.pending.length + 1)} de ${batch}${uploads.pending[0] ? ` (${Math.round(uploads.pending[0].progress * 100)}%)` : ""}` : "Subir archivos"}</button></>}
      </PageHead>
      <UploadErrors items={uploads.rejected} onClose={uploads.clear} />
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Los archivos se guardan por marca. Crea la primera para empezar." /> : null)}>{() => <Load q={q}>
        {(d) => {
          const rows = d.data.filter((a) => kind === "all" || a.kind === kind), n = (k: Kind) => (k === "all" ? d.data.length : d.data.filter((a) => a.kind === k).length);
          return (
            <>
              <div className="bar-top"><Tabs label="Tipo de archivo" value={kind} onChange={setKind} items={[["all", "Todo", n("all")], ["image", "Imágenes", n("image")], ["video", "Videos", n("video")]]} /><SearchBox label="Buscar por nombre" value={text} onChange={setText} /></div>
              {rows.length === 0 ? <Empty title={find ? `Sin resultados para «${find}»` : kind === "video" ? "Aún no hay videos" : "La biblioteca está vacía"} text={find ? "Prueba con otra palabra o cambia de marca." : `Sube o arrastra imágenes (JPG, PNG, WebP) y videos (MP4, MOV, WebM) de hasta ${MAX_MB} MB.`} action={may && !find ? <button className="btn primary" onClick={() => input.current?.click()}>Elegir archivos</button> : undefined} /> : (
                <ul className="lb-grid">{rows.map((a) => (
                  <li key={a.id}><button className="lb-i" onClick={() => setOpen(a)}><span className="lb-art"><Art a={a} />{a.kind === "video" && <em>{typeOf(a.mime_type, a.name)}</em>}</span><b>{a.name}</b><small>{a.brand_name}</small><small className={a.used_in ? "used" : ""}>{uses(a.used_in)}</small></button></li>
                ))}</ul>
              )}
            </>
          );
        }}
      </Load>}</Load>
      {over && <div className="lb-drop" aria-hidden="true"><span><Icon name="upload" size={32} /><b>Suelta los archivos para subirlos</b></span></div>}
      {wait && (
        <Modal title="¿De qué marca son?" onClose={() => setWait(null)}>
          <p className="muted" style={{ margin: 0 }}>{wait.length === 1 ? `«${wait[0]!.name}» se guardará` : `Los ${wait.length} archivos se guardarán`} en la biblioteca de la marca que elijas.</p>
          <div className="lb-brands">{brands.map((b) => <button className="btn" key={b.id} onClick={() => upload(wait, b.id)}><i className="bdot" style={{ background: b.color ?? "#3B5BFD" }} />{b.name}</button>)}</div>
        </Modal>
      )}
      {open && (
        <Modal title={open.name} onClose={() => setOpen(null)} wide>
          <div className="lb-view"><div className="lb-big"><Art a={open} full /></div>
            <div><dl><dt>Marca</dt><dd>{open.brand_name}</dd><dt>Uso</dt><dd>{uses(open.used_in)}</dd>{open.width && <><dt>Medidas</dt><dd>{open.width} × {open.height} px</dd></>}{open.duration ? <><dt>Duración</dt><dd>{clock(open.duration)}</dd></> : null}<dt>Tipo</dt><dd>{open.kind === "video" ? "Video" : "Foto"} {typeOf(open.mime_type, open.name)}</dd><dt>Peso</dt><dd>{size(open.size_bytes)}</dd><dt>Agregado</dt><dd>{date(open.created_at)}</dd></dl>
              <div className="lb-do">{can("content.create") && <Link className="btn primary" href={`/app/publicar?marca=${open.brand_id}&medio=${open.id}`}><Icon name="edit" size={16} />Crear publicación</Link>}
                <a className="btn" href={`/api/media/${open.id}/file`} download={open.name}><Icon name="download" size={16} />Descargar</a>
                {can("media.import") && <button className="btn danger-ghost" onClick={() => remove(open)}><Icon name="trash" size={16} />Eliminar<span className="sr-only"> {open.name}</span></button>}</div>
            </div></div>
        </Modal>
      )}
    </div>
  );
}
