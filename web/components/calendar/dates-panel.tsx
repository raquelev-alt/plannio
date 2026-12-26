"use client";

import Link from "next/link";
import { useApi } from "@/components/ui";
import { KIND, addDays, dayLabel, daysBetween, today, type CalendarDate } from "@/lib/calendar";

const MONTHS = ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Setiembre", "Octubre", "Noviembre", "Diciembre"];

/** PUB-04 · Próximas fechas comerciales (diez semanas) con «Crear publicación» para la víspera. */
export function DatesPanel({ brand, canCreate }: { brand: string; canCreate: boolean }) {
  const t = today();
  const q = useApi<{ data: CalendarDate[]; unconfirmed: { id: string; name: string; kind: string; month_hint: number; idea_hint: string | null }[] }>(`/calendar/dates?from=${t}&to=${addDays(t, 71)}${brand ? "&brand_id=" + brand : ""}`);
  if (!q.data) return null;
  const eve = (d: string) => (daysBetween(t, d) > 1 ? addDays(d, -1) : d);
  const Kind = ({ k }: { k: string }) => <span className={"pill " + (KIND[k]?.[1] ?? "neutral")}>{KIND[k]?.[0] ?? k}</span>;
  return (
    <section className="panel" style={{ marginTop: 16 }} aria-labelledby="fc-h">
      <div className="panel-h"><h2 className="grow" id="fc-h">Próximas fechas comerciales</h2><small>Perú · próximas 10 semanas</small></div>
      <div className="fechas">
        {q.data.data.map((f) => {
          const n = daysBetween(t, f.date_on);
          const params = new URLSearchParams({ fecha: eve(f.date_on), texto: f.idea_hint ? `${f.name}: ${f.idea_hint}` : f.name, ...(f.source === "commercial" ? { fecha_comercial: f.id } : {}), ...(brand ? { marca: brand } : {}) });
          return (
            <div className="fecha" key={f.id + f.date_on}>
              <div className="fecha-h"><b>{f.name}</b><Kind k={f.kind} /></div>
              <span className="num muted">{dayLabel(f.date_on)} · {n === 0 ? "hoy" : n === 1 ? "mañana" : `en ${n} días`}</span>
              {f.idea_hint && <small>{f.idea_hint}</small>}
              {canCreate && <Link className="btn small" href={"/app/publicar?" + params}>Crear publicación<span className="sr-only"> para {f.name}</span></Link>}
            </div>
          );
        })}
        {q.data.unconfirmed.map((f) => (
          <div className="fecha" key={f.id}><div className="fecha-h"><b>{f.name}</b><Kind k={f.kind} /></div><span className="muted">{MONTHS[f.month_hint - 1]} · fecha por confirmar</span>{f.idea_hint && <small>{f.idea_hint}</small>}</div>
        ))}
      </div>
    </section>
  );
}
