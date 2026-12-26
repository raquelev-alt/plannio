"use client";

import Link from "next/link";
import { Icon, useApi } from "@/components/ui";
import { KIND, addDays, dayLabel, daysBetween, today, type CalendarDate } from "@/lib/calendar";

const MONTHS = ["Enero", "Febrero", "Marzo", "Abril", "Mayo", "Junio", "Julio", "Agosto", "Setiembre", "Octubre", "Noviembre", "Diciembre"];

/** PUB-04 · Próximas fechas comerciales (diez semanas) con «Crear publicación» para la víspera. */
export function DatesPanel({ brand, canCreate }: { brand: string; canCreate: boolean }) {
  const t = today();
  const q = useApi<{ data: CalendarDate[]; unconfirmed: { id: string; name: string; kind: string; month_hint: number; idea_hint: string | null }[] }>(`/calendar/dates?from=${t}&to=${addDays(t, 71)}${brand ? "&brand_id=" + brand : ""}`);
  if (!q.data) return null;
  const eve = (d: string) => (daysBetween(t, d) > 1 ? addDays(d, -1) : d);
  const Kind = ({ k }: { k: string }) => <span className={"pill " + (KIND[k]?.[1] ?? "neutral")}>{KIND[k]?.[0] ?? k}</span>;
  const Leaf = ({ on, month }: { on?: string; month: number }) => <span className="leaf" aria-hidden="true"><small>{MONTHS[month - 1]!.slice(0, 3)}</small><b>{on ? Number(on.slice(8)) : "?"}</b></span>;
  return (
    <section className="dates" aria-labelledby="fc-h">
      <header><h2 id="fc-h">Próximas fechas comerciales</h2><small>Perú, próximas 10 semanas</small></header>
      <div className="dates-g">
        {q.data.data.map((f) => {
          const n = daysBetween(t, f.date_on);
          const params = new URLSearchParams({ fecha: eve(f.date_on), texto: f.idea_hint ? `${f.name}: ${f.idea_hint}` : f.name, ...(f.source === "commercial" ? { fecha_comercial: f.id } : {}), ...(brand ? { marca: brand } : {}) });
          return (
            <article className="date" key={f.id + f.date_on}>
              <Leaf on={f.date_on} month={Number(f.date_on.slice(5, 7))} />
              <div><h3>{f.name}</h3><p className="date-w"><span className="sr-only">{dayLabel(f.date_on)}, </span>{n === 0 ? "Es hoy" : n === 1 ? "Es mañana" : `Faltan ${n} días`} <Kind k={f.kind} /></p>{f.idea_hint && <p>{f.idea_hint}</p>}
                {canCreate && <Link className="date-a" href={"/app/publicar?" + params}><Icon name="plus" size={14} />Crear publicación<span className="sr-only"> para {f.name}</span></Link>}</div>
            </article>
          );
        })}
        {q.data.unconfirmed.map((f) => (
          <article className="date" key={f.id}><Leaf month={f.month_hint} /><div><h3>{f.name}</h3><p className="date-w">Fecha por confirmar <Kind k={f.kind} /></p>{f.idea_hint && <p>{f.idea_hint}</p>}</div></article>
        ))}
      </div>
    </section>
  );
}
