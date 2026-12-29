"use client";

import { useEffect, useId, useMemo, useRef, useState, type KeyboardEvent, type PointerEvent, type ReactNode } from "react";
import { addDays } from "@/lib/calendar";
import { compact, date, num } from "@/lib/format";

export type SeriesRow = { common_code: string; metric_on: string; value: number };
type Pair = { day: string; now: number | null; before: number | null };

/** Empareja cada día del periodo con el mismo día del periodo anterior. Un día sin dato queda vacío, no en cero. */
export function pair(rows: SeriesRow[], code: string, days: number): Pair[] {
  const own = rows.filter((r) => r.common_code === code), by = new Map(own.map((r) => [r.metric_on.slice(0, 10), r.value]));
  const last = own.reduce((m, r) => (r.metric_on.slice(0, 10) > m ? r.metric_on.slice(0, 10) : m), "");
  if (!last) return [];
  return Array.from({ length: days }, (_, i) => { const day = addDays(last, i - days + 1); return { day, now: by.get(day) ?? null, before: by.get(addDays(day, -days)) ?? null }; });
}

const line = (vals: (number | null)[], x: (i: number) => number, y: (v: number) => number) => {
  let d = "", pen = false;
  vals.forEach((v, i) => { if (v === null) { pen = false; return; } d += `${pen ? "L" : "M"}${x(i).toFixed(1)} ${y(v).toFixed(1)}`; pen = true; });
  return d;
};
/** Tope del eje en un número redondo, con tres divisiones. */
function ticks(max: number): number[] {
  const raw = max / 3, p = 10 ** Math.floor(Math.log10(raw || 1)), step = raw <= 1 ? 1 : [1, 2, 2.5, 5, 10].map((k) => k * p).find((k) => k >= raw) ?? p;
  return [0, step, step * 2, step * 3];
}
const short = (day: string) => date(day + "T12:00:00-05:00").replace(/ \d{4}$/, "");

export function Spark({ values }: { values: (number | null)[] }) {
  const own = values.filter((v): v is number => v !== null);
  if (own.length < 2) return null;
  const max = Math.max(...own), min = Math.min(...own), x = (i: number) => 2 + (i / (values.length - 1)) * 116, y = (v: number) => 34 - ((v - min) / (max - min || 1)) * 30;
  return <svg className="spark" viewBox="0 0 120 38" aria-hidden="true"><path d={line(values, x, y)} /></svg>;
}

/** Evolución diaria de un indicador frente al periodo anterior: una sola escala, valor exacto al pasar el puntero o con las flechas, y tabla. */
export function Trend({ rows, code, days, label, height = 260 }: { rows: SeriesRow[]; code: string; days: number; label: string; height?: number }) {
  const data = useMemo(() => pair(rows, code, days), [rows, code, days]);
  const box = useRef<HTMLDivElement>(null);
  const [w, setW] = useState(720);
  const [at, setAt] = useState<number | null>(null);
  const [table, setTable] = useState(false);
  const id = useId();
  useEffect(() => {
    const el = box.current;
    if (!el) return;
    const ro = new ResizeObserver(([e]) => setW(Math.max(260, Math.round(e!.contentRect.width))));
    ro.observe(el);
    return () => ro.disconnect();
  }, [table, data.length]);
  if (data.length === 0) return <p className="muted no-data">Aún no hay datos para este periodo.</p>;
  const left = 50, right = 12, top = 12, bottom = 28;
  const steps = ticks(Math.max(1, ...data.flatMap((d) => [d.now ?? 0, d.before ?? 0]))), max = steps[3]!;
  const x = (i: number) => left + (i / Math.max(1, data.length - 1)) * (w - left - right), y = (v: number) => top + (1 - v / max) * (height - top - bottom);
  const cur = line(data.map((d) => d.now), x, y), every = Math.max(1, Math.ceil(data.length / Math.max(2, Math.floor((w - left) / 92))));
  const lastI = data.length - 1, sel = at === null ? null : data[at]!;
  const move = (e: PointerEvent<SVGSVGElement>) => { const r = e.currentTarget.getBoundingClientRect(); setAt(Math.min(lastI, Math.max(0, Math.round(((e.clientX - r.left - left) / (w - left - right)) * lastI)))); };
  const key = (e: KeyboardEvent) => { const step = e.key === "ArrowRight" ? 1 : e.key === "ArrowLeft" ? -1 : 0; if (step) { e.preventDefault(); setAt((v) => Math.min(lastI, Math.max(0, (v ?? lastI + (step < 0 ? 1 : -1)) + step))); } if (e.key === "Escape") setAt(null); };
  return (
    <div className="trend">
      <div className="tr-legend"><span><i className="now" />Este periodo</span><span><i className="before" />{days} días anteriores</span><button className="btn small ghost" aria-expanded={table} aria-controls={id} onClick={() => setTable(!table)}>{table ? "Ver gráfico" : "Ver tabla"}</button></div>
      <div id={id}>
        {table ? (
          <div className="table-wrap tr-table" tabIndex={0} role="region" aria-label={`${label} por día`}>
            <table><thead><tr><th>Día</th><th className="r">{label}</th><th className="r">{days} días antes</th></tr></thead><tbody>{data.map((d) => <tr key={d.day}><td>{short(d.day)}</td><td className="r num">{num(d.now)}</td><td className="r num">{num(d.before)}</td></tr>)}</tbody></table>
          </div>
        ) : (
          <div className="tr-box" ref={box}>
            <svg width={w} height={height} role="img" tabIndex={0} aria-label={`${label} por día en los últimos ${days} días, comparado con los ${days} anteriores. Usa las flechas para recorrerlo o abre la tabla.`} onPointerMove={move} onPointerLeave={() => setAt(null)} onKeyDown={key} onBlur={() => setAt(null)}>
              {steps.map((s) => <g key={s}><line className="tr-grid" x1={left} x2={w - right} y1={y(s)} y2={y(s)} /><text x={left - 10} y={y(s) + 4} textAnchor="end">{compact(s)}</text></g>)}
              {data.map((d, i) => (lastI - i) % every === 0 && <text key={d.day} x={x(i)} y={height - 6} textAnchor={i === lastI ? "end" : i === 0 ? "start" : "middle"}>{short(d.day)}</text>)}
              <path className="tr-area" d={cur && `${cur}L${x(lastI).toFixed(1)} ${y(0)}L${x(Math.max(0, data.findIndex((d) => d.now !== null))).toFixed(1)} ${y(0)}Z`} />
              <path className="tr-before" d={line(data.map((d) => d.before), x, y)} /><path className="tr-now" d={cur} />
              {sel && <><line className="tr-cross" x1={x(at!)} x2={x(at!)} y1={top} y2={height - bottom} />{sel.before !== null && <circle className="b" cx={x(at!)} cy={y(sel.before)} r={4.5} />}{sel.now !== null && <circle cx={x(at!)} cy={y(sel.now)} r={5} />}</>}
            </svg>
            {sel && <div className="tr-tip" role="status" style={x(at!) > w / 2 ? { right: w - x(at!) + 14 } : { left: x(at!) + 14 }}><b>{short(sel.day)}</b><span><i className="now" />{num(sel.now)}</span><span><i className="before" />{num(sel.before)} <small>{short(addDays(sel.day, -days))}</small></span></div>}
          </div>
        )}
      </div>
    </div>
  );
}

/** Comparación entre pocas categorías: barra horizontal con su valor al final. */
export function Bars({ rows, empty = "Aún no hay datos para este periodo." }: { rows: { key: string; name: ReactNode; value: number | null; note?: ReactNode }[]; empty?: string }) {
  const own = rows.filter((r) => r.value !== null).sort((a, b) => b.value! - a.value!), max = Math.max(1, ...own.map((r) => r.value!));
  if (own.length === 0) return <p className="muted no-data">{empty}</p>;
  return <ul className="bars">{own.map((r) => <li key={r.key} title={num(r.value)}><span className="ba-n">{r.name}</span><b>{compact(r.value)}</b><span className="ba-t"><i style={{ width: `${Math.max(1, (r.value! / max) * 100)}%` }} /></span>{r.note && <small>{r.note}</small>}</li>)}</ul>;
}

/** Una sola serie por día o por semana: columnas para cantidades y línea para saldos (seguidores). Valor exacto al pasar el puntero y en la tabla. */
export function Series({ rows, name, kind = "cols", format = num, height = 200, empty = "Aún no hay datos para este periodo." }: { rows: { day: string; value: number | null }[]; name: string; kind?: "cols" | "line"; format?: (v: number | null) => string; height?: number; empty?: string }) {
  const box = useRef<HTMLDivElement>(null);
  const [w, setW] = useState(640);
  const [at, setAt] = useState<number | null>(null);
  const [table, setTable] = useState(false);
  const own = rows.map((r) => r.value).filter((v): v is number => v !== null);
  useEffect(() => {
    const el = box.current;
    if (!el) return;
    const ro = new ResizeObserver(([e]) => setW(Math.max(240, Math.round(e!.contentRect.width))));
    ro.observe(el);
    return () => ro.disconnect();
  }, [table, own.length]);
  if (own.length === 0 || (kind === "cols" && own.every((v) => v === 0))) return <p className="muted no-data">{empty}</p>;
  const left = 52, right = 8, top = 12, bottom = 26, n = rows.length;
  // En una línea de saldo el eje no parte de cero (se vería plana): los extremos van rotulados.
  const lo = kind === "line" ? Math.min(...own) : 0, hi = Math.max(...own), pad = kind === "line" ? Math.max(1, (hi - lo) * 0.15) : 0;
  const steps = kind === "line" ? [lo - pad, (lo + hi) / 2, hi + pad] : ticks(Math.max(1, hi)), min = steps[0]!, max = steps[steps.length - 1]!;
  const slot = (w - left - right) / n, x = (i: number) => left + slot * (i + 0.5), y = (v: number) => top + (1 - (v - min) / (max - min || 1)) * (height - top - bottom);
  const bar = Math.min(28, Math.max(2, slot - 2)), every = Math.max(1, Math.ceil(n / Math.max(2, Math.floor((w - left) / 84)))), sel = at === null ? null : rows[at];
  const move = (e: PointerEvent<SVGSVGElement>) => setAt(Math.min(n - 1, Math.max(0, Math.floor((e.clientX - e.currentTarget.getBoundingClientRect().left - left) / slot))));
  const key = (e: KeyboardEvent) => { const s = e.key === "ArrowRight" ? 1 : e.key === "ArrowLeft" ? -1 : 0; if (s) { e.preventDefault(); setAt((v) => Math.min(n - 1, Math.max(0, (v ?? (s > 0 ? -1 : n)) + s))); } if (e.key === "Escape") setAt(null); };
  return (
    <div className="ser">
      <button type="button" className="btn small ghost ser-t" aria-expanded={table} onClick={() => setTable(!table)}>{table ? "Ver gráfico" : "Ver tabla"}</button>
      {table ? <div className="table-wrap tr-table" tabIndex={0} role="region" aria-label={name}><table><thead><tr><th>Fecha</th><th className="r">{name}</th></tr></thead><tbody>{rows.map((r) => <tr key={r.day}><td>{short(r.day)}</td><td className="r num">{format(r.value)}</td></tr>)}</tbody></table></div> : (
        <div className="tr-box" ref={box}>
          <svg width={w} height={height} role="img" tabIndex={0} aria-label={`${name}. Usa las flechas para recorrerlo o abre la tabla.`} onPointerMove={move} onPointerLeave={() => setAt(null)} onKeyDown={key} onBlur={() => setAt(null)}>
            {steps.map((s) => <g key={s}><line className="tr-grid" x1={left} x2={w - right} y1={y(s)} y2={y(s)} /><text x={left - 8} y={y(s) + 4} textAnchor="end">{compact(Math.round(s))}</text></g>)}
            {rows.map((r, i) => (n - 1 - i) % every === 0 && <text key={r.day} x={x(i)} y={height - 6} textAnchor={i === n - 1 && n > 4 ? "end" : i === 0 && n > 4 ? "start" : "middle"}>{short(r.day)}</text>)}
            {kind === "cols" ? rows.map((r, i) => r.value ? <path key={r.day} className={"ser-c" + (at === i ? " on" : "")} d={`M${x(i) - bar / 2} ${y(0)}V${Math.min(y(0), y(r.value) + Math.min(4, bar / 2))}q0 ${-Math.min(4, bar / 2)} ${Math.min(4, bar / 2)} ${-Math.min(4, bar / 2)}h${bar - 2 * Math.min(4, bar / 2)}q${Math.min(4, bar / 2)} 0 ${Math.min(4, bar / 2)} ${Math.min(4, bar / 2)}V${y(0)}Z`} /> : null)
              : <><path className="tr-now" d={line(rows.map((r) => r.value), x, y)} />{rows.map((r, i) => r.value !== null && (n < 15 || at === i) && <circle key={r.day} cx={x(i)} cy={y(r.value)} r={4.5} />)}</>}
          </svg>
          {sel && <div className="tr-tip" role="status" style={x(at!) > w / 2 ? { right: w - x(at!) + 14 } : { left: x(at!) + 14 }}><b>{short(sel.day)}</b><span>{format(sel.value)}</span></div>}
        </div>
      )}
    </div>
  );
}
