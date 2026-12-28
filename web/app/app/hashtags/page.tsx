"use client";

import { useState } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { Panel, SearchBox } from "@/components/kit";
import { Delta } from "@/components/metrics";
import { PageHead } from "@/components/shell";
import { Confirm, DemoFlag, Empty, Field, Icon, Load, Modal, Plat, useAction, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date, num } from "@/lib/format";

type Tag = { tag: string; uses: number; planned: number; last_used: string | null; platforms: string[]; enough_data: boolean; avg_interactions: number | null; avg_reach: number | null; vs_average: number | null };
type Set = { id: string; name: string; tags: string[]; updated_at: string };
type Data = { data: Tag[]; groups: { tags: string[]; uses: number }[]; posts: number; measured: number; average_interactions: number | null; min_uses: number; days: number; collections: Set[]; demo_data: boolean; can_edit: boolean };
const LONG: [number, string][] = [[30, "30 días"], [90, "90 días"], [180, "6 meses"], [365, "1 año"]];

// CRE-05 · Hashtags de las publicaciones propias. No muestra tendencias externas: ninguna API oficial las entrega.
export default function Hashtags() {
  const { brands, id: brand, choose, q: bq } = useBrand();
  const [days, setDays] = useState(90);
  const [find, setFind] = useState("");
  const [sel, setSel] = useState<string[]>([]);
  const [edit, setEdit] = useState<{ id?: string; name: string; tags: string[] } | null>(null);
  const [del, setDel] = useState<Set | null>(null);
  const q = useApi<Data>(brand ? `/hashtags?brand_id=${brand}&days=${days}` : null);
  const { run, busy } = useAction();
  const toast = useToast();
  const copy = (tags: string[]) => void navigator.clipboard.writeText(tags.join(" ")).then(() => toast("Hashtags copiados"), () => toast("El navegador no permitió copiar", { bad: true }));
  return (
    <>
      <PageHead title="Hashtags" text="Cuáles usas, con qué frecuencia y cuáles acompañan a tus mejores publicaciones.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={(v) => { choose(v); setSel([]); }} />}
        <div className="seg" role="group" aria-label="Periodo">{LONG.map(([d, l]) => <button key={d} aria-pressed={days === d} onClick={() => setDays(d)}>{l}</button>)}</div>
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca para analizar sus hashtags." /> : null)}>{() => <Load q={q}>
        {(d) => {
          const rows = d.data.filter((t) => t.tag.toLowerCase().includes(find.trim().toLowerCase()));
          return (
            <div className="stack">
              {d.demo_data && <p className="notice"><DemoFlag>Cuentas de ejemplo</DemoFlag><span>Estos resultados incluyen cuentas de ejemplo. Al conectar las redes reales se analizarán las publicaciones propias.</span></p>}
              <div className="grid cols-3 hs">
                <Panel span title={`${d.data.length} ${d.data.length === 1 ? "hashtag" : "hashtags"} en ${num(d.posts)} publicaciones`} action={<SearchBox label="Buscar hashtag" value={find} onChange={setFind} />}>
                  {rows.length === 0 ? <p className="muted no-data">{find ? `Ningún hashtag contiene «${find}».` : "Las publicaciones de este periodo no llevan hashtags."}</p> : (
                    <div className="table-wrap" tabIndex={0} role="region" aria-label="Hashtags usados"><table><thead><tr>{d.can_edit && <th><span className="sr-only">Elegir</span></th>}<th>Hashtag</th><th>Redes</th><th className="r">Usos</th><th className="r">Interacciones promedio</th><th className="r">Frente a tu promedio</th></tr></thead>
                      <tbody>{rows.map((t) => <tr key={t.tag}>{d.can_edit && <td><input type="checkbox" aria-label={`Elegir ${t.tag}`} checked={sel.includes(t.tag)} onChange={(e) => setSel(e.target.checked ? [...sel, t.tag] : sel.filter((x) => x !== t.tag))} /></td>}
                        <td><b>{t.tag}</b><br /><small className="faint">{t.last_used ? `Último uso: ${date(t.last_used)}` : "Aún sin publicar"}{t.planned > 0 && `. En ${t.planned} por publicar`}</small></td><td><span className="plat-row">{t.platforms.map((p) => <Plat key={p} code={p} small />)}</span></td><td className="r num">{t.uses}</td>
                        {t.enough_data ? <><td className="r num">{num(t.avg_interactions)}</td><td className="r">{t.vs_average === null ? "—" : <Delta v={t.vs_average} />}</td></> : <td className="r faint" colSpan={2}>Faltan usos para compararlo</td>}</tr>)}</tbody></table></div>
                  )}
                  <p className="fhint">Se compara un hashtag cuando tiene al menos {d.min_uses} publicaciones medidas. Que acompañe a buenos resultados no significa que los cause.{d.average_interactions !== null && ` Tu promedio es de ${num(d.average_interactions)} interacciones en ${num(d.measured)} publicaciones.`}</p>
                </Panel>
                <div className="stack">
                  <Panel title="Colecciones" action={d.can_edit && <button className="btn small" onClick={() => setEdit({ name: "", tags: [] })}><Icon name="plus" size={14} />Nueva</button>}>
                    {d.collections.length === 0 ? <p className="muted" style={{ margin: 0 }}>Guarda grupos de hashtags para insertarlos al escribir una publicación.</p> : <ul className="hs-sets">{d.collections.map((s) => <li key={s.id}><b>{s.name}</b><p>{s.tags.join(" ")}</p><div className="row-actions"><button className="btn small" onClick={() => copy(s.tags)}><Icon name="copy" size={14} />Copiar<span className="sr-only"> {s.name}</span></button>{d.can_edit && <><button className="btn small" onClick={() => setEdit({ id: s.id, name: s.name, tags: s.tags })}>Editar<span className="sr-only"> {s.name}</span></button><button className="btn small ghost" onClick={() => setDel(s)}>Eliminar<span className="sr-only"> {s.name}</span></button></>}</div></li>)}</ul>}
                  </Panel>
                  {d.groups.length > 0 && <Panel title="Suelen ir juntos"><ul className="hs-sets">{d.groups.map((g) => <li key={g.tags.join()}><p>{g.tags.join(" ")}</p><small className="faint">Juntos en {g.uses} publicaciones</small></li>)}</ul></Panel>}
                </div>
              </div>
              {sel.length > 0 && <div className="hs-bar" role="region" aria-label="Hashtags elegidos"><b>{sel.length} {sel.length === 1 ? "elegido" : "elegidos"}</b><button className="btn small" onClick={() => copy(sel)}><Icon name="copy" size={14} />Copiar</button><button className="btn small primary" onClick={() => setEdit({ name: "", tags: sel })}>Guardar como colección</button><button className="btn small ghost" onClick={() => setSel([])}>Quitar selección</button></div>}
            </div>
          );
        }}
      </Load>}</Load>
      {edit && <Edit brand={brand} start={edit} onClose={() => setEdit(null)} onDone={() => { setEdit(null); setSel([]); q.reload(); toast("Colección guardada"); }} />}
      {del && <Confirm title={`Eliminar «${del.name}»`} text="La colección dejará de aparecer al escribir publicaciones. Los hashtags ya publicados no cambian." action="Sí, eliminar" danger busy={busy} onClose={() => setDel(null)} onConfirm={async () => { if (await run(() => api(`/hashtag-sets/${del.id}`, { method: "DELETE" }).then(q.reload), "Colección eliminada")) setDel(null); }} />}
    </>
  );
}

function Edit({ brand, start, onClose, onDone }: { brand: string; start: { id?: string; name: string; tags: string[] }; onClose: () => void; onDone: () => void }) {
  const [name, setName] = useState(start.name);
  const [text, setText] = useState(start.tags.join(" "));
  const [error, setError] = useState("");
  async function save() {
    const tags = [...new Set(text.split(/[\s,]+/).filter(Boolean).map((t) => (t.startsWith("#") ? t : "#" + t)))];
    if (!name.trim()) return setError("Ponle un nombre a la colección.");
    if (tags.length === 0) return setError("Escribe al menos un hashtag.");
    if (tags.some((t) => !/^#[\p{L}\p{N}_]{1,80}$/u.test(t))) return setError("Usa solo letras, números y guion bajo.");
    try { await api(start.id ? `/hashtag-sets/${start.id}` : `/brands/${brand}/hashtag-sets`, { method: start.id ? "PUT" : "POST", body: { name: name.trim(), tags } }); onDone(); }
    catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error."); }
  }
  return (
    <Modal title={start.id ? "Editar colección" : "Nueva colección"} onClose={onClose}><form onSubmit={(e) => { e.preventDefault(); void save(); }}>
      <Field label="Nombre" id="hs-n"><input className="input" id="hs-n" value={name} maxLength={60} onChange={(e) => setName(e.target.value)} /></Field>
      <Field label="Hashtags" id="hs-t" hint="Separados por espacios o comas"><textarea className="input" id="hs-t" rows={4} value={text} onChange={(e) => setText(e.target.value)} /></Field>
      <p className="form-err" role="alert" hidden={!error}>{error}</p>
      <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary">Guardar</button></div>
    </form></Modal>
  );
}
