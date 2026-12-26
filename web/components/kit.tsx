"use client";

import type { CSSProperties, ReactNode } from "react";
import { Delta } from "./metrics";
import { Icon } from "./ui";
import { Spark } from "./charts";
import { compact, initials } from "@/lib/format";

// Piezas que comparten los módulos: así todas las pantallas se leen igual que el calendario.

export const PERIODS = [7, 14, 30, 90];
export function Period({ value, onChange }: { value: number; onChange: (d: number) => void }) {
  return <div className="seg" role="group" aria-label="Periodo">{PERIODS.map((d) => <button key={d} aria-pressed={value === d} onClick={() => onChange(d)}>{d} días</button>)}</div>;
}

/** Color e iniciales de la marca, igual en todas las pantallas. */
export function BrandMark({ name, color, size = 40 }: { name: string; color?: string | null; size?: number }) {
  return <span className="bmark" aria-hidden="true" style={{ "--b": color ?? "#3B5BFD", width: size, height: size, fontSize: Math.round(size * 0.36) } as CSSProperties}>{initials(name)}</span>;
}

/** Indicador. Con `onPick` elige qué muestra el gráfico de abajo. */
export function Kpi({ label, icon, value, change, days, spark, pressed, onPick, children }: { label: string; icon: string; value: number | string | null | undefined; change?: number | null; days?: number; spark?: (number | null)[]; pressed?: boolean; onPick?: () => void; children?: ReactNode }) {
  const body = (
    <>
      <span className="k-label"><i><Icon name={icon} size={17} /></i>{label}</span>
      <span className="k-row"><b className="k-val">{typeof value === "string" ? value : compact(value)}</b>{spark && <Spark values={spark} />}</span>
      {change !== undefined && <span className="k-foot">{change === null ? <span className="faint">Sin periodo anterior para comparar</span> : <><Delta v={change} /><span className="faint">frente a los {days} días anteriores</span></>}</span>}
      {children && <span className="k-foot">{children}</span>}
    </>
  );
  return onPick ? <button className="kpi pick" aria-pressed={pressed} onClick={onPick}>{body}</button> : <div className="kpi">{body}</div>;
}

export function Panel({ title, action, children, span, className }: { title: ReactNode; action?: ReactNode; children: ReactNode; span?: boolean; className?: string }) {
  return <section className={"panel" + (span ? " span-2" : "") + (className ? " " + className : "")}><div className="panel-h"><h2 className="grow">{title}</h2>{action}</div>{children}</section>;
}

/** Pestañas con contador (filtros por estado), como en el calendario. */
export function Tabs<T extends string>({ label, value, onChange, items }: { label: string; value: T; onChange: (v: T) => void; items: [T, string, number?][] }) {
  return <div className="tabs" role="group" aria-label={label}>{items.map(([k, t, n]) => <button key={k} aria-pressed={value === k} onClick={() => onChange(k)}>{t}{n !== undefined && <b>{n}</b>}</button>)}</div>;
}

export function SearchBox({ label, value, onChange }: { label: string; value: string; onChange: (v: string) => void }) {
  return <label className="sbox"><Icon name="search" size={17} /><input type="search" placeholder={label} aria-label={label} value={value} onChange={(e) => onChange(e.target.value)} /></label>;
}
