"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Field, Load, Modal, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { dateTime, soles } from "@/lib/format";

type Plan = { code: string; name: string; price_monthly: string; included_brands: number; extra_brand_price: string; max_users: number | null; is_visible: boolean; subscriptions: number };
type Hist = { plan_code: string; field: string; old_value: string | null; new_value: string | null; applies_to: string; changed_at: string; changed_by: string };
const FIELD: Record<string, string> = { price_monthly: "Precio mensual", included_brands: "Marcas incluidas", extra_brand_price: "Marca adicional", max_users: "Usuarios" };

// PLA-02 · Planes y precios, con historial de cada cambio.
export default function Planes() {
  const { staffCan } = useSession();
  const q = useApi<{ data: Plan[]; history: Hist[] }>("/console/plans");
  const { run, busy } = useAction();
  const [edit, setEdit] = useState<Plan | null>(null);
  const [f, setF] = useState({ price_monthly: "", included_brands: "", extra_brand_price: "", max_users: "", applies_to: "new_only" });
  const open = (p: Plan) => { setEdit(p); setF({ price_monthly: String(Number(p.price_monthly)), included_brands: String(p.included_brands), extra_brand_price: String(Number(p.extra_brand_price)), max_users: p.max_users === null ? "" : String(p.max_users), applies_to: "new_only" }); };
  const save = (e: FormEvent) => { e.preventDefault(); void run(() => api("/console/plans/" + edit!.code, { method: "PUT", body: { price_monthly: Number(f.price_monthly), included_brands: Number(f.included_brands), extra_brand_price: Number(f.extra_brand_price), max_users: f.max_users === "" ? null : Number(f.max_users), is_visible: edit!.is_visible, applies_to: f.applies_to } }).then(() => { setEdit(null); q.reload(); }), "Plan actualizado"); };
  return (
    <>
      <PageHead title="Planes y precios" text="Lo que se publica en el sitio y se aplica a las agencias. Cada cambio queda en el historial." />
      <Load q={q}>
        {(d) => (
          <div className="stack">
            <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Planes">
              <table><thead><tr><th>Plan</th><th className="r">Precio mensual</th><th className="r">Marcas</th><th className="r">Usuarios</th><th className="r">Marca adicional</th><th className="r">Agencias</th><th /></tr></thead>
                <tbody>{d.data.map((p) => <tr key={p.code}><td><b>{p.name}</b></td><td className="r num">{soles(p.price_monthly, 0)}</td><td className="r num">{p.included_brands}</td><td className="r num">{p.max_users ?? "Ilimitados"}</td><td className="r num">{soles(p.extra_brand_price, 0)}</td><td className="r num">{p.subscriptions}</td><td className="r">{staffCan("plans.edit") && <button className="btn small" onClick={() => open(p)}>Editar<span className="sr-only"> {p.name}</span></button>}</td></tr>)}</tbody></table>
            </div></section>
            <section className="panel"><div className="panel-h"><h2 className="grow">Historial de cambios</h2></div>
              {d.history.length === 0 ? <p className="muted">Sin cambios registrados.</p> : <div className="table-wrap" tabIndex={0} role="region" aria-label="Historial de cambios"><table><thead><tr><th>Fecha</th><th>Plan</th><th>Campo</th><th>Antes</th><th>Después</th><th>Aplica a</th><th>Quién</th></tr></thead><tbody>{d.history.map((h, i) => <tr key={i}><td className="num">{dateTime(h.changed_at)}</td><td>{h.plan_code}</td><td>{FIELD[h.field] ?? h.field}</td><td className="num">{h.old_value ?? "—"}</td><td className="num">{h.new_value ?? "—"}</td><td>{h.applies_to === "new_only" ? "Solo agencias nuevas" : "Todas las suscripciones"}</td><td>{h.changed_by}</td></tr>)}</tbody></table></div>}
            </section>
          </div>
        )}
      </Load>
      {edit && (
        <Modal title={`Editar plan ${edit.name}`} onClose={() => setEdit(null)}>
          <form onSubmit={save} noValidate>
            <Field label="Precio mensual (S/)" id="pl-p"><input className="input" id="pl-p" type="number" min="0" value={f.price_monthly} onChange={(e) => setF({ ...f, price_monthly: e.target.value })} /></Field>
            <Field label="Marcas incluidas" id="pl-b"><input className="input" id="pl-b" type="number" min="1" value={f.included_brands} onChange={(e) => setF({ ...f, included_brands: e.target.value })} /></Field>
            <Field label="Usuarios (vacío = ilimitados)" id="pl-u"><input className="input" id="pl-u" type="number" min="1" value={f.max_users} onChange={(e) => setF({ ...f, max_users: e.target.value })} /></Field>
            <Field label="Precio de la marca adicional (S/)" id="pl-e"><input className="input" id="pl-e" type="number" min="0" value={f.extra_brand_price} onChange={(e) => setF({ ...f, extra_brand_price: e.target.value })} /></Field>
            <Field label="¿A quién aplica el cambio?" id="pl-a" hint="Si aplica a las suscripciones vigentes, corresponde avisar con 30 días de anticipación."><select className="select" id="pl-a" value={f.applies_to} onChange={(e) => setF({ ...f, applies_to: e.target.value })}><option value="new_only">Solo agencias nuevas</option><option value="all_subscriptions">Todas las suscripciones</option></select></Field>
            <div className="actions"><button className="btn" type="button" onClick={() => setEdit(null)}>Cancelar</button><button className="btn primary" disabled={busy}>Guardar cambios</button></div>
          </form>
        </Modal>
      )}
    </>
  );
}
