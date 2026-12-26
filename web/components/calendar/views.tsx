"use client";

import { useEffect, useRef, useState, type DragEvent, type ReactNode } from "react";
import { Icon, Pill, Plat } from "@/components/ui";
import { DOW, addDays, dayLabel, dayLong, monthDays, today, weekStart, type CalendarDate, type Card, type Item } from "@/lib/calendar";
import { dateTime } from "@/lib/format";
import { PostCard } from "./card";

export type Drag = { item: Item; card?: Card };
export type ViewProps = {
  day: string; cards: Card[]; dates: CalendarDate[]; canCreate: boolean; drag: Drag | null; setDrag: (d: Drag | null) => void;
  onOpen: (id: string) => void; onNew: (day: string, time?: string) => void; onDrop: (day: string, time?: string) => void; onWeek: (day: string) => void; onDay: (day: string) => void;
};

/** Celda que recibe publicaciones arrastradas. Los días pasados no las aceptan. */
function Cell({ day, time, className, p, children, label }: { day: string; time?: string; className: string; p: ViewProps; children: ReactNode; label?: string }) {
  const [over, setOver] = useState(false);
  const open = p.drag !== null && day >= today();
  return (
    <div className={className + (over && open ? " drop" : "")} data-day={day} data-time={time} role={label ? "group" : undefined} aria-label={label}
      onDragOver={(e) => { if (open) { e.preventDefault(); setOver(true); } }}
      onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setOver(false); }}
      onDrop={(e) => { e.preventDefault(); setOver(false); if (open) p.onDrop(day, time); }}>
      {children}
    </div>
  );
}

const start = (p: ViewProps) => (card: Card, e: DragEvent) => { e.dataTransfer.setData("text/plain", card.item.id); e.dataTransfer.effectAllowed = "move"; p.setDrag({ item: card.item, card }); };
const Add = ({ p, day, time }: { p: ViewProps; day: string; time?: string }) => (p.canCreate ? <button type="button" className="add" onClick={() => p.onNew(day, time)} aria-label={`Crear publicación el ${dayLabel(day)}${time ? " a las " + time : ""}`}>+</button> : null);
const Fc = ({ d }: { d: CalendarDate }) => <span className="fc" title={d.idea_hint ? `${d.name}: ${d.idea_hint}` : d.name}>{d.name}</span>;
const Cards = ({ p, cards }: { p: ViewProps; cards: Card[] }) => <>{cards.map((c) => <PostCard key={c.key} card={c} onOpen={p.onOpen} onDragStart={start(p)} onDragEnd={() => p.setDrag(null)} dragging={p.drag?.card?.key === c.key} />)}</>;

/** En pantallas angostas el mes y la semana se desplazan de lado: empiezan en el día elegido, no siempre en lunes. */
function useStartAt(day: string) {
  const box = useRef<HTMLDivElement>(null);
  useEffect(() => { const el = box.current, cell = el?.querySelector<HTMLElement>(`[data-day="${day}"]`); if (el && cell && el.scrollWidth > el.clientWidth) el.scrollLeft = cell.offsetLeft - 8; }, [day]);
  return box;
}

export function MonthView(p: ViewProps) {
  const month = p.day.slice(0, 7), box = useStartAt(p.day);
  return (
    <div className="scroll-x" ref={box} tabIndex={0} role="region" aria-label="Calendario del mes">
      <div className="month">
        {DOW.map((d) => <div className="mhead" key={d}>{d}</div>)}
        {monthDays(p.day).map((k) => {
          const cards = p.cards.filter((c) => c.day === k), fc = p.dates.filter((d) => d.date_on === k);
          return (
            <Cell key={k} day={k} p={p} label={dayLong(k)} className={"mday" + (k.slice(0, 7) !== month ? " out" : "") + (k === today() ? " today" : "")}>
              <header><button type="button" className="day-n" onClick={() => p.onDay(k)} aria-label={`Ver el ${dayLabel(k)}`}>{Number(k.slice(8))}</button>{fc[0] && <Fc d={fc[0]} />}<Add p={p} day={k} /></header>
              <Cards p={p} cards={cards.slice(0, 3)} />
              {cards.length > 3 && <button type="button" className="more" onClick={() => p.onWeek(k)}>+{cards.length - 3} más<span className="sr-only"> el {dayLabel(k)}</span></button>}
            </Cell>
          );
        })}
      </div>
    </div>
  );
}

export function WeekView(p: ViewProps) {
  const first = weekStart(p.day), box = useStartAt(p.day);
  return (
    <div className="scroll-x" ref={box} tabIndex={0} role="region" aria-label="Calendario de la semana">
      <div className="cal">
        {DOW.map((d, i) => {
          const k = addDays(first, i);
          return (
            <Cell key={k} day={k} p={p} label={dayLong(k)} className={"cal-day" + (k === today() ? " today" : "")}>
              <header><span>{d}</span><button type="button" className="day-n" onClick={() => p.onDay(k)} aria-label={`Ver el ${dayLabel(k)}`}>{Number(k.slice(8))}</button><Add p={p} day={k} /></header>
              {p.dates.filter((x) => x.date_on === k).map((x) => <Fc key={x.id} d={x} />)}
              <Cards p={p} cards={p.cards.filter((c) => c.day === k)} />
            </Cell>
          );
        })}
      </div>
    </div>
  );
}

/** Día por horas. De 6:00 a 23:00; las horas de la madrugada aparecen solo si tienen publicaciones. */
export function DayView(p: ViewProps) {
  const cards = p.cards.filter((c) => c.day === p.day), fc = p.dates.filter((d) => d.date_on === p.day);
  const hours = Array.from({ length: 24 }, (_, h) => h).filter((h) => h >= 6 || cards.some((c) => Number(c.time.slice(0, 2)) === h));
  const box = useRef<HTMLDivElement>(null);
  const firstHour = cards[0]?.time.slice(0, 2);
  // Lleva la vista a la primera publicación del día, sin mover el resto de la página.
  useEffect(() => { const row = firstHour ? box.current?.querySelector<HTMLElement>(`[data-time="${firstHour}:00"]`) : null; if (box.current) box.current.scrollTop = row ? Math.max(0, row.offsetTop - 12) : 0; }, [p.day, firstHour]);
  return (
    <div className="day-view">
      {fc.length > 0 && <div className="day-fc">{fc.map((d) => <span key={d.id}><Fc d={d} />{d.idea_hint && <small className="muted"> {d.idea_hint}</small>}</span>)}</div>}
      <div className="day-hours" ref={box} tabIndex={0} role="region" aria-label={`Publicaciones del ${dayLong(p.day)}`}>
        {hours.map((h) => {
          const hh = String(h).padStart(2, "0") + ":00";
          return (
            <Cell key={h} day={p.day} time={hh} p={p} className="day-row">
              <span className="day-h">{hh}</span>
              <div className="day-slots"><Cards p={p} cards={cards.filter((c) => Number(c.time.slice(0, 2)) === h)} /></div>
              <Add p={p} day={p.day} time={hh} />
            </Cell>
          );
        })}
      </div>
    </div>
  );
}

export function ListView({ items, onOpen }: { items: Item[]; onOpen: (id: string) => void }) {
  return (
    <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Publicaciones">
      <table><thead><tr><th>Publicación</th><th>Marca</th><th>Redes</th><th>Fecha</th><th>Campaña</th><th>Estado</th><th><span className="sr-only">Acciones</span></th></tr></thead>
        <tbody>{items.map((it) => (
          <tr key={it.id}><td><b>{it.title}</b>{it.repeats && <small className="faint"> <Icon name="repeat" size={11} /> {it.repeats === "weekly" ? "semanal" : "mensual"}</small>}</td><td>{it.brand_name}{it.client_name && <><br /><small className="faint">{it.client_name}</small></>}</td>
            <td><span className="plat-row">{it.variants.map((v) => <Plat key={v.id} code={v.platform} small />)}</span></td><td className="num">{it.scheduled_at ? dateTime(it.scheduled_at, it.timezone) : "Sin fecha"}</td><td>{it.campaign_name ?? "—"}</td><td><Pill status={it.status} /></td>
            <td className="r"><button className="btn small" onClick={() => onOpen(it.id)}>Abrir<span className="sr-only"> {it.title}</span></button></td></tr>
        ))}</tbody></table>
    </div></section>
  );
}
