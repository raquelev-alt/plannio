"use client";

import Link from "next/link";
import { useEffect, useMemo, useState } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { ContentDetail } from "@/components/content-detail";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Load, Pill, Plat, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { STATUS, dateTime, dayKey, time } from "@/lib/format";

type Item = { id: string; brand_name: string; brand_color: string | null; title: string; status: string; scheduled_at: string | null; created_at: string; variants: { platform: string }[] };
const DOW = ["lun", "mar", "mié", "jue", "vie", "sáb", "dom"];

// PUB-04 · Calendario mes y lista, con arrastrar para reprogramar (o el selector «Mover a» con teclado).
export default function Calendario() {
  const { can } = useSession();
  const { brands, id: brand, choose } = useBrand(true);
  const [month, setMonth] = useState(() => { const d = new Date(); return new Date(Date.UTC(d.getFullYear(), d.getMonth(), 1)); });
  const [view, setView] = useState<"mes" | "lista">("mes");
  const [open, setOpen] = useState<string | null>(null);
  const [over, setOver] = useState<string | null>(null);
  const { run } = useAction();
  useEffect(() => { const a = new URLSearchParams(window.location.search).get("abrir"); if (a) setOpen(a); if (window.matchMedia("(max-width: 860px)").matches) setView("lista"); }, []);

  const from = new Date(month); from.setUTCDate(from.getUTCDate() - 7);
  const to = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 8));
  const q = useApi<{ data: Item[] }>(brand ? `/content?from=${from.toISOString()}&to=${to.toISOString()}${brand !== "all" ? "&brand_id=" + brand : ""}` : null);

  const cells = useMemo(() => {
    const first = new Date(month);
    const offset = (first.getUTCDay() + 6) % 7;
    const start = new Date(first); start.setUTCDate(1 - offset);
    return Array.from({ length: 42 }, (_, i) => { const d = new Date(start); d.setUTCDate(start.getUTCDate() + i); return d; });
  }, [month]);
  const byDay = useMemo(() => {
    const m = new Map<string, Item[]>();
    (q.data?.data ?? []).forEach((it) => { const k = dayKey(it.scheduled_at ?? it.created_at); m.set(k, [...(m.get(k) ?? []), it]); });
    return m;
  }, [q.data]);
  const today = dayKey(new Date());

  function move(it: Item, day: string) {
    const hhmm = it.scheduled_at ? time(it.scheduled_at) : "10:00";
    // El día elegido se interpreta en la zona de la marca (America/Lima, UTC−5).
    const at = new Date(`${day}T${hhmm}:00-05:00`).toISOString();
    void run(() => api(`/content/${it.id}/move`, { body: { scheduled_at: at } }).then(q.reload), `«${it.title}» se movió al ${dateTime(at)}`, it.scheduled_at ? () => { void api(`/content/${it.id}/move`, { body: { scheduled_at: it.scheduled_at } }).then(q.reload); } : undefined);
  }
  const title = new Intl.DateTimeFormat("es-PE", { month: "long", year: "numeric", timeZone: "UTC" }).format(month);
  const shift = (n: number) => setMonth(new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + n, 1)));

  return (
    <>
      <PageHead title="Calendario de publicaciones" text="Arrastra una publicación a otro día para reprogramarla, o ábrela para ver su detalle.">
        {can("content.create") && <Link className="btn primary" href="/app/publicar">Nueva publicación</Link>}
      </PageHead>
      <div className="toolbar">
        <div className="seg" role="group" aria-label="Vista"><button aria-pressed={view === "mes"} onClick={() => setView("mes")}>Mes</button><button aria-pressed={view === "lista"} onClick={() => setView("lista")}>Lista</button></div>
        <button className="iconbtn" aria-label="Mes anterior" onClick={() => shift(-1)}>‹</button><b className="cal-title">{title.charAt(0).toUpperCase() + title.slice(1)}</b><button className="iconbtn" aria-label="Mes siguiente" onClick={() => shift(1)}>›</button>
        <span className="grow" />
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} all />}
      </div>
      <Load q={q} empty={(d) => (view === "lista" && d.data.length === 0 ? <Empty title="No hay publicaciones en este mes" text="Crea una publicación o cambia de mes." action={can("content.create") ? <Link className="btn primary" href="/app/publicar">Nueva publicación</Link> : undefined} /> : null)}>
        {(d) => view === "lista" ? (
          <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Publicaciones">
            <table><thead><tr><th>Publicación</th><th>Marca</th><th>Redes</th><th>Fecha</th><th>Estado</th><th /></tr></thead>
              <tbody>{d.data.map((it) => <tr key={it.id}><td><b>{it.title}</b></td><td>{it.brand_name}</td><td><span className="plat-row">{it.variants.map((v, i) => <Plat key={i} code={v.platform} small />)}</span></td><td className="num">{dateTime(it.scheduled_at)}</td><td><Pill status={it.status} /></td><td className="r"><button className="btn small" onClick={() => setOpen(it.id)}>Abrir<span className="sr-only"> {it.title}</span></button></td></tr>)}</tbody></table>
          </div></section>
        ) : (
          <>
            <div className="cal-grid" aria-hidden="true">{DOW.map((x) => <div className="cal-dow" key={x}>{x}</div>)}</div>
            <div className="cal-grid">
              {cells.map((c) => {
                const k = c.toISOString().slice(0, 10);
                const out = c.getUTCMonth() !== month.getUTCMonth();
                const items = byDay.get(k) ?? [];
                return (
                  <div key={k} className={"cal-cell" + (out ? " out" : "") + (k === today ? " is-today" : "") + (over === k ? " over" : "")}
                    onDragOver={(e) => { if (k >= today) { e.preventDefault(); setOver(k); } }} onDragLeave={() => setOver(null)}
                    onDrop={(e) => { e.preventDefault(); setOver(null); const it = d.data.find((x) => x.id === e.dataTransfer.getData("text/plain")); if (it && k >= today) move(it, k); }}>
                    <span className="d">{c.getUTCDate()}</span>
                    {items.map((it) => (
                      <button key={it.id} className="cal-item" style={{ borderLeftColor: it.brand_color ?? "#3B5BFD" }} draggable={can("content.schedule") && ["draft", "scheduled", "pending_approval", "changes_requested"].includes(it.status)}
                        onDragStart={(e) => e.dataTransfer.setData("text/plain", it.id)} onClick={() => setOpen(it.id)} title={`${it.title} · ${STATUS[it.status]?.[0] ?? it.status}`}>
                        {it.scheduled_at ? time(it.scheduled_at) + " " : ""}{it.title}<span className="sr-only"> · {it.brand_name} · {STATUS[it.status]?.[0]}</span>
                      </button>
                    ))}
                  </div>
                );
              })}
            </div>
            <p className="fhint" style={{ marginTop: 8 }}>Horas en la zona de la marca (America/Lima). Con teclado, usa la vista Lista y abre la publicación para reprogramarla.</p>
          </>
        )}
      </Load>
      {open && <ContentDetail id={open} onClose={() => setOpen(null)} onChange={q.reload} />}
    </>
  );
}
