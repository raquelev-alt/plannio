"use client";

import { useEffect, useRef, useState, type DragEvent, type ReactNode } from "react";
import { Icon, Pill, Plat } from "@/components/ui";
import { DOW, addDays, dayLabel, dayLong, monthDays, today, weekStart, type CalendarDate, type Card, type Item } from "@/lib/calendar";
import { dateTime } from "@/lib/format";
import { PostCard, Thumb } from "./card";

export type Drag = { item: Item; card?: Card };
export type ViewProps = {
  day: string; cards: Card[]; dates: CalendarDate[]; canCreate: boolean; drag: Drag | null; setDrag: (d: Drag | null) => void;
  onOpen: (id: string) => void; onNew: (day: string, time?: string) => void; onDrop: (day: string, time?: string) => void; onWeek: (day: string) => void; onDay: (day: string) => void; onPick: (day: string) => void;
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
const Add = ({ p, day, time }: { p: ViewProps; day: string; time?: string }) => (p.canCreate ? <button type="button" className="cal-add" onClick={() => p.onNew(day, time)} aria-label={`Crear publicación el ${dayLabel(day)}${time ? " a las " + time : ""}`}><Icon name="plus" size={15} /></button> : null);
const Fc = ({ d }: { d: CalendarDate }) => <span className="cal-fc" title={d.idea_hint ? `${d.name}: ${d.idea_hint}` : d.name}><Icon name="flag" size={11} /><span>{d.name}</span></span>;
const Cards = ({ p, cards, look }: { p: ViewProps; cards: Card[]; look: "compact" | "cover" | "row" }) => <>{cards.map((c) => <PostCard key={c.key} card={c} look={look} onOpen={p.onOpen} onDragStart={start(p)} onDragEnd={() => p.setDrag(null)} dragging={p.drag?.card?.key === c.key} />)}</>;
const tone = (k: string) => (k === today() ? " is-today" : k < today() ? " is-past" : "");

/** El celular no muestra una versión reducida de la cuadrícula: muestra el mes completo y, debajo, el día elegido. */
export function useSmall() {
  const [small, setSmall] = useState(false);
  useEffect(() => { const m = window.matchMedia("(max-width: 640px)"), f = () => setSmall(m.matches); f(); m.addEventListener("change", f); return () => m.removeEventListener("change", f); }, []);
  return small;
}

export function MonthView(p: ViewProps) {
  const small = useSmall();
  const month = p.day.slice(0, 7);
  if (small) return <PocketMonth {...p} />;
  return (
    <div className="cal-month" role="region" aria-label="Calendario del mes">
      {DOW.map((d) => <div className="cal-dow" key={d}>{d}</div>)}
      {monthDays(p.day).map((k) => {
        const cards = p.cards.filter((c) => c.day === k), fc = p.dates.filter((d) => d.date_on === k);
        return (
          <Cell key={k} day={k} p={p} label={dayLong(k)} className={"cday" + (k.slice(0, 7) !== month ? " out" : "") + tone(k)}>
            <header><button type="button" className="day-n" onClick={() => p.onDay(k)} aria-label={`Ver el ${dayLabel(k)}`}>{Number(k.slice(8))}</button><Add p={p} day={k} /></header>
            {fc[0] && <Fc d={fc[0]} />}
            <Cards p={p} cards={cards.slice(0, 3)} look="compact" />
            {cards.length > 3 && <button type="button" className="cal-more" onClick={() => p.onWeek(k)}>Ver {cards.length - 3} más<span className="sr-only"> el {dayLabel(k)}</span></button>}
          </Cell>
        );
      })}
    </div>
  );
}

function PocketMonth(p: ViewProps) {
  const month = p.day.slice(0, 7);
  const cards = p.cards.filter((c) => c.day === p.day), fc = p.dates.filter((d) => d.date_on === p.day);
  return (
    <div className="pocket" role="region" aria-label="Calendario del mes">
      <div className="pk-grid">
        {DOW.map((d) => <span className="cal-dow" key={d} aria-hidden="true">{d[0]}</span>)}
        {monthDays(p.day).map((k) => {
          const list = p.cards.filter((c) => c.day === k), n = list.length;
          return (
            <button type="button" key={k} data-day={k} className={"pk-day" + (k.slice(0, 7) !== month ? " out" : "") + tone(k)} aria-pressed={k === p.day} onClick={() => p.onPick(k)}>
              <span className="sr-only">{dayLong(k)}, {n === 0 ? "sin publicaciones" : n === 1 ? "1 publicación" : n + " publicaciones"}{p.dates.some((d) => d.date_on === k) && ", fecha comercial"}</span>
              <span aria-hidden="true" className={"pk-n" + (p.dates.some((d) => d.date_on === k) ? " has-fc" : "")}>{Number(k.slice(8))}</span>
              {list[0] && <span className="pk-th" aria-hidden="true"><Thumb thumb={list[0].item.thumb} color={list[0].item.brand_color} brand={list[0].item.brand_name} />{n > 1 && <em>+{n - 1}</em>}</span>}
            </button>
          );
        })}
      </div>
      <div className="pk-list">
        <header><h3>{dayLong(p.day)}</h3>{p.canCreate && <button type="button" className="btn small soft" onClick={() => p.onNew(p.day)}><Icon name="plus" size={14} />Crear<span className="sr-only"> publicación el {dayLabel(p.day)}</span></button>}</header>
        {fc.map((d) => <Fc key={d.id} d={d} />)}
        {cards.length === 0 && <p className="pk-none">No hay publicaciones este día.</p>}
        <Cards p={p} cards={cards} look="row" />
      </div>
    </div>
  );
}

export function WeekView(p: ViewProps) {
  const first = weekStart(p.day), small = useSmall();
  return (
    <div className="cal-week" role="region" aria-label="Calendario de la semana">
      {DOW.map((d, i) => {
        const k = addDays(first, i), cards = p.cards.filter((c) => c.day === k);
        return (
          <Cell key={k} day={k} p={p} label={dayLong(k)} className={"wday" + (cards.length === 0 ? " none" : "") + tone(k)}>
            <header><button type="button" className="day-n" onClick={() => p.onDay(k)} aria-label={`Ver el ${dayLabel(k)}`}><small>{d}</small>{" "}{Number(k.slice(8))}</button><Add p={p} day={k} /></header>
            {p.dates.filter((x) => x.date_on === k).map((x) => <Fc key={x.id} d={x} />)}
            <Cards p={p} cards={cards} look={small ? "row" : "cover"} />
          </Cell>
        );
      })}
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
  useEffect(() => { const row = firstHour ? box.current?.querySelector<HTMLElement>(`[data-time="${firstHour}:00"]`) : null; if (box.current) box.current.scrollTop = row ? Math.max(0, row.offsetTop - 60) : 0; }, [p.day, firstHour]);
  return (
    <div className="day-view">
      {fc.length > 0 && <div className="day-fc">{fc.map((d) => <span key={d.id}><Fc d={d} />{d.idea_hint && <small>{d.idea_hint}</small>}</span>)}</div>}
      <div className="day-hours" ref={box} tabIndex={0} role="region" aria-label={`Publicaciones del ${dayLong(p.day)}`}>
        {hours.map((h) => {
          const hh = String(h).padStart(2, "0") + ":00", list = cards.filter((c) => Number(c.time.slice(0, 2)) === h);
          return (
            <Cell key={h} day={p.day} time={hh} p={p} className={"day-row" + (list.length > 0 ? " full" : "")}>
              <span className="day-h">{hh}</span>
              <div className="day-slots"><Cards p={p} cards={list} look="row" /></div>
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
    <div className="cal-list table-wrap" tabIndex={0} role="region" aria-label="Publicaciones">
      <table><thead><tr><th>Publicación</th><th>Redes</th><th>Fecha</th><th>Campaña</th><th>Estado</th><th><span className="sr-only">Acciones</span></th></tr></thead>
        <tbody>{items.map((it) => (
          <tr key={it.id}><td><div className="cl-post"><span className="cl-th" aria-hidden="true"><Thumb thumb={it.thumb} color={it.brand_color} brand={it.brand_name} /></span><div><b>{it.title}</b><small>{it.brand_name}{it.client_name && `, ${it.client_name}`}{it.repeats && <> <Icon name="repeat" size={11} /> {it.repeats === "weekly" ? "semanal" : "mensual"}</>}</small></div></div></td>
            <td><span className="pc-nets">{it.variants.map((v) => <Plat key={v.id} code={v.platform} small />)}</span></td><td className="num">{it.scheduled_at ? dateTime(it.scheduled_at, it.timezone) : "Sin fecha"}</td><td>{it.campaign_name ?? "—"}</td><td><Pill status={it.status} /></td>
            <td className="r"><button className="btn small" onClick={() => onOpen(it.id)}>Abrir<span className="sr-only"> {it.title}</span></button></td></tr>
        ))}</tbody></table>
    </div>
  );
}
