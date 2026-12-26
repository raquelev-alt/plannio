"use client";

import { useRef } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Icon, Load, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { date, num } from "@/lib/format";

type Asset = { id: string; brand_name: string; name: string; kind: string; width: number | null; height: number | null; created_at: string; size_bytes: number };

// MED-01..03 · Biblioteca de medios: subir, explorar por marca y eliminar con «Deshacer».
export default function Biblioteca() {
  const { can } = useSession();
  const { brands, id: brand, choose } = useBrand(true);
  const q = useApi<{ data: Asset[] }>(brand ? "/media" + (brand !== "all" ? "?brand_id=" + brand : "") : null);
  const { run, busy } = useAction();
  const input = useRef<HTMLInputElement>(null);
  const target = brand !== "all" ? brand : brands[0]?.id;

  function upload(file: File) {
    const form = new FormData();
    form.append("brand_id", target!);
    form.append("file", file);
    void run(() => api("/media", { form }).then(q.reload), `«${file.name}» se subió a la biblioteca`);
  }
  const remove = (a: Asset) => run(() => api(`/media/${a.id}`, { method: "DELETE" }).then(q.reload), `«${a.name}» se eliminó`, () => { void api(`/media/${a.id}/restore`, { method: "POST" }).then(q.reload); });

  return (
    <>
      <PageHead title="Biblioteca" text="Imágenes y videos de tus marcas, listos para usar en publicaciones.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}
        {can("media.import") && target && (
          <>
            <input ref={input} type="file" accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime" hidden onChange={(e) => { const f = e.target.files?.[0]; if (f) upload(f); e.target.value = ""; }} aria-label="Elegir archivo para subir" />
            <button className="btn primary" disabled={busy} onClick={() => input.current?.click()}><Icon name="plus" />Subir archivo</button>
          </>
        )}
      </PageHead>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="La biblioteca está vacía" text="Sube imágenes (JPG, PNG, WebP) o videos (MP4, MOV) de hasta 50 MB." /> : null)}>
        {(d) => (
          <div className="top-grid four">
            {d.data.map((a) => (
              <figure className="top-card" key={a.id}>
                {a.kind === "image"
                  // eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con permisos por marca
                  ? <img src={`/api/media/${a.id}/file`} alt={a.name} loading="lazy" style={{ width: "100%", aspectRatio: "4/3", objectFit: "cover", borderRadius: "12px 12px 0 0" }} />
                  : <div className="top-art" style={{ display: "grid", placeItems: "center", aspectRatio: "4/3" }}><Icon name="image" size={32} /></div>}
                <figcaption><b>{a.name}</b><small>{a.brand_name} · {date(a.created_at)} · {num(a.size_bytes / 1024)} KB{a.width ? ` · ${a.width}×${a.height}` : ""}</small>
                  {can("media.import") && <button className="btn small ghost" onClick={() => remove(a)}>Eliminar<span className="sr-only"> {a.name}</span></button>}
                </figcaption>
              </figure>
            ))}
          </div>
        )}
      </Load>
    </>
  );
}
