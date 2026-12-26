"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useCallback, useEffect, useMemo, useState } from "react";
import { CsvImport } from "@/components/calendar/csv-import";
import { DatesPanel } from "@/components/calendar/dates-panel";
import { DayView, ListView, MonthView, WeekView, type Drag } from "@/components/calendar/views";
import { ContentDetail } from "@/components/content-detail";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, ErrorState, Icon, NoPermission, Skeleton, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { addDays, addMonths, dayLabel, dayLong, monthDays, monthLabel, toCards, toInstant, today, weekStart, type CalendarDate, type Item } from "@/lib/calendar";
import { PLATFORM, STATUS, dayKey, time } from "@/lib/format";
import { useLive } from "@/lib/use-live";

const VIEWS = [["mes", "Mes"], ["semana", "Semana"], ["dia", "Día"], ["lista", "Lista"]] as const;
type View = (typeof VIEWS)[number][0];
const NETS = ["instagram", "facebook", "tiktok", "linkedin", "youtube", "google_business"];
// Cada opción del filtro reúne los estados que para la agencia son lo mismo.
const STATES: [string, string, string][] = [
  ["draft", "Borrador", "draft"], ["pending_approval", "En aprobación", "pending_approval"], ["changes_requested", "Cambios pedidos", "changes_requested"], ["scheduled", "Programado", "scheduled"],
  ["published", "Publicado", "published,partially_published,publishing"], ["failed", "Con error", "failed,partially_published"], ["cancelled", "Cancelado", "cancelled"],
];
const VISIBLE = "draft,pending_approval,changes_requested,scheduled,publishing,published,partially_published,failed";
type State = { view: View; day: string; marca: string; cliente: string; red: string; campana: string; estado: string; abrir: string };
type Brand = { id: string; name: string; client_id: string | null; client_name: string | null };

/** El estado de la pantalla vive en la dirección: se puede compartir, volver atrás y recargar sin perder los filtros. */
function readUrl(): State {
  const p = new URLSearchParams(window.location.search), v = p.get("vista"), d = p.get("fecha") ?? "";
  const small = window.matchMedia("(max-width: 860px)").matches;
  return { view: VIEWS.some((x) => x[0] === v) ? (v as View) : small ? "dia" : "mes", day: /^\d{4}-\d{2}-\d{2}$/.test(d) ? d : today(), marca: p.get("marca") ?? "", cliente: p.get("cliente") ?? "", red: p.get("red") ?? "", campana: p.get("campana") ?? "", estado: p.get("estado") ?? "", abrir: p.get("abrir") ?? "" };
}

// PUB-04 · Calendario editorial del prototipo v16: mes, semana, día y lista; arrastrar para reprogramar.
export default function Calendario() {
  const [s, setS] = useState<State | null>(null);
  useEffect(() => { setS(readUrl()); const back = () => setS(readUrl()); window.addEventListener("popstate", back); return () => window.removeEventListener("popstate", back); }, []);
  const set = useCallback((patch: Partial<State>) => setS((old) => {
    const n = { ...old!, ...patch };
    const p = new URLSearchParams({ vista: n.view, fecha: n.day });
    for (const k of ["marca", "cliente", "red", "campana", "estado", "abrir"] as const) if (n[k]) p.set(k, n[k]);
    window.history.replaceState(null, "", "?" + p);
    return n;
  }), []);
  return s ? <Board s={s} set={set} /> : <Skeleton />;
}

function Board({ s, set }: { s: State; set: (p: Partial<State>) => void }) {
  const { can } = useSession();
  const router = useRouter();
  const toast = useToast();
  const create = can("content.create");
  const [drag, setDrag] = useState<Drag | null>(null);
  const [csv, setCsv] = useState(false);
  const [showFilters, setShowFilters] = useState(false);

  const [from, to] = useMemo(() => {
    const days = s.view === "semana" ? [weekStart(s.day), addDays(weekStart(s.day), 6)] : s.view === "dia" ? [s.day, s.day] : s.view === "lista" ? [s.day.slice(0, 7) + "-01", addDays(addMonths(s.day, 1), -1)] : [monthDays(s.day)[0]!, monthDays(s.day).at(-1)!];
    return [days[0]!, addDays(days[1]!, 1)];
  }, [s.view, s.day]);
  const params = new URLSearchParams({ from: toInstant(from, "00:00"), to: toInstant(to, "00:00"), undated: "1", status: STATES.find((x) => x[0] === s.estado)?.[2] ?? VISIBLE });
  for (const [k, v] of [["brand_id", s.marca], ["client_id", s.cliente], ["platform", s.red], ["campaign_id", s.campana]] as const) if (v) params.set(k, v);
  const q = useLive<{ data: Item[] }>("/content?" + params);
  const brands = useApi<{ data: Brand[] }>("/brands");
  const camps = useApi<{ data: { id: string; name: string; brand_name: string }[] }>("/campaigns" + (s.marca ? "?brand_id=" + s.marca : ""));
  const dates = useApi<{ data: CalendarDate[] }>(`/calendar/dates?from=${from}&to=${to}${s.marca ? "&brand_id=" + s.marca : ""}`);

  const items = q.data?.data ?? [];
  const cards = toCards(items, s.red || undefined);
  const undated = items.filter((i) => i.scheduled_at === null);
  const clients = [...new Map((brands.data?.data ?? []).filter((b) => b.client_id).map((b) => [b.client_id!, b.client_name!])).entries()];
  const active = [s.marca, s.cliente, s.red, s.campana, s.estado].filter(Boolean).length;

  async function move(it: Item, at: string, undoAt: string | null) {
    const shift = it.scheduled_at ? new Date(at).getTime() - new Date(it.scheduled_at).getTime() : 0;
    q.mutate((d) => ({ data: d.data.map((x) => (x.id !== it.id ? x : { ...x, scheduled_at: at, variants: x.variants.map((v) => ({ ...v, scheduled_at: v.scheduled_at ? new Date(new Date(v.scheduled_at).getTime() + shift).toISOString() : at })) })) }));
    try {
      await api(`/content/${it.id}/move`, { body: { scheduled_at: at } });
      toast(`Reprogramada para el ${dayLabel(dayKey(at, it.timezone))} a las ${time(at, it.timezone)}`, undoAt && new Date(undoAt) > new Date() ? { undo: () => { void move({ ...it, scheduled_at: at }, undoAt, null); } } : undefined);
    } catch (e) { toast(e instanceof ApiError ? e.message : "No pudimos moverla. Inténtalo de nuevo.", { bad: true }); }
    void q.reload();
  }
  function drop(day: string, hour?: string) {
    if (!drag) return;
    const { item, card } = drag;
    setDrag(null);
    if (card && card.day === day && (!hour || card.time.slice(0, 2) === hour.slice(0, 2))) return;
    const hhmm = hour ? hour.slice(0, 3) + (card?.time.slice(3) ?? "00") : card?.time ?? "19:00";
    const target = toInstant(day, hhmm, item.timezone);
    if (new Date(target) <= new Date()) return toast(`Las ${hhmm} de hoy ya pasaron. Elige otra hora desde el detalle.`, { bad: true });
    // La API recibe la fecha de la primera red: si se arrastró la tarjeta de otra, se traslada la misma diferencia.
    const lead = card && item.scheduled_at ? new Date(card.at).getTime() - new Date(item.scheduled_at).getTime() : 0;
    const at = new Date(new Date(target).getTime() - lead).toISOString();
    if (new Date(at) <= new Date()) return toast("Otra red de esta publicación quedaría en el pasado. Cambia sus horas desde Editar.", { bad: true });
    void move(item, at, item.scheduled_at);
  }
  const nav = (n: number) => set({ day: s.view === "semana" ? addDays(s.day, 7 * n) : s.view === "dia" ? addDays(s.day, n) : addMonths(s.day, n) });
  const unit = s.view === "semana" ? "semana" : s.view === "dia" ? "día" : "mes";
  const title = s.view === "semana" ? `Semana del ${dayLabel(weekStart(s.day))} al ${dayLabel(addDays(weekStart(s.day), 6))}` : s.view === "dia" ? dayLong(s.day).replace(/^./, (c) => c.toUpperCase()) : monthLabel(s.day);
  const newUrl = (day?: string, hour?: string) => "/app/publicar" + (day || s.marca ? "?" + new URLSearchParams({ ...(day ? { fecha: day } : {}), ...(hour ? { hora: hour } : {}), ...(s.marca ? { marca: s.marca } : {}) }) : "");
  const view = { day: s.day, cards, dates: dates.data?.data ?? [], canCreate: create, drag, setDrag, onOpen: (id: string) => set({ abrir: id }), onNew: (d: string, h?: string) => router.push(newUrl(d, h)), onDrop: drop, onWeek: (d: string) => set({ view: "semana", day: d }), onDay: (d: string) => set({ view: "dia", day: d }) };
  const Filter = ({ name, value, all, options, onChange }: { name: string; value: string; all: string; options: [string, string][]; onChange: (v: string) => void }) => (
    <select className="select" aria-label={name} value={value} onChange={(e) => onChange(e.target.value)}><option value="">{all}</option>{options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select>
  );

  return (
    <>
      <PageHead title="Calendario de publicaciones" text={create ? "Arrastra una publicación a otro día para reprogramarla, o toca el + de un día para crear una nueva." : "Abre una publicación para ver su detalle, su historial y su aprobación."}>
        {create && <button className="btn" onClick={() => setCsv(true)}><Icon name="upload" size={16} />Importar CSV</button>}
        {create && <Link className="btn primary" href={newUrl()}><Icon name="cal" size={16} />Nueva publicación</Link>}
      </PageHead>
      <div className="toolbar cal-bar">
        <div className="seg" role="group" aria-label="Vista">{VIEWS.map(([k, l]) => <button key={k} aria-pressed={s.view === k} onClick={() => set({ view: k })}>{l}</button>)}</div>
        <div className="cal-nav"><button className="iconbtn" aria-label={`${unit === "semana" ? "Semana" : unit === "día" ? "Día" : "Mes"} anterior`} onClick={() => nav(-1)}>‹</button><b className="cal-title" aria-live="polite">{title}</b><button className="iconbtn" aria-label={`${unit === "semana" ? "Semana" : unit === "día" ? "Día" : "Mes"} siguiente`} onClick={() => nav(1)}>›</button>
          <button className="btn small" onClick={() => set({ day: today() })}>Hoy</button></div>
        <button className="btn cal-fbtn" aria-expanded={showFilters} aria-controls="cal-filters" onClick={() => setShowFilters((v) => !v)}><Icon name="filter" size={16} />Filtros{active > 0 && ` · ${active}`}</button>
        <div className={"cal-filters" + (showFilters ? " open" : "")} id="cal-filters" role="group" aria-label="Filtros">
          {Filter({ name: "Filtrar por marca", value: s.marca, all: "Todas las marcas", options: (brands.data?.data ?? []).filter((b) => !s.cliente || b.client_id === s.cliente).map((b) => [b.id, b.name]), onChange: (v) => set({ marca: v, campana: "" }) })}
          {clients.length > 0 && Filter({ name: "Filtrar por cliente", value: s.cliente, all: "Todos los clientes", options: clients, onChange: (v) => set({ cliente: v, marca: "", campana: "" }) })}
          {Filter({ name: "Filtrar por red", value: s.red, all: "Todas las redes", options: NETS.map((n) => [n, PLATFORM[n]![2]]), onChange: (v) => set({ red: v }) })}
          {Filter({ name: "Filtrar por campaña", value: s.campana, all: "Todas las campañas", options: (camps.data?.data ?? []).map((c) => [c.id, s.marca ? c.name : `${c.name} · ${c.brand_name}`]), onChange: (v) => set({ campana: v }) })}
          {Filter({ name: "Filtrar por estado", value: s.estado, all: "Todos los estados", options: STATES.map(([v, l]) => [v, l]), onChange: (v) => set({ estado: v }) })}
          {active > 0 && <button className="btn small ghost" onClick={() => set({ marca: "", cliente: "", red: "", campana: "", estado: "" })}>Limpiar</button>}
        </div>
      </div>
      <div className="chips" aria-label="Colores del calendario" role="group">
        {["draft", "pending_approval", "scheduled", "published", "failed"].map((k) => <span className={"pill " + STATUS[k]![1]} key={k}><span className="dot" />{STATUS[k]![0]}</span>)}<span className="pill cal-fcp">Fecha comercial</span>
      </div>
      {undated.length > 0 && s.view !== "lista" && (
        <section className="undated" aria-label="Borradores sin fecha"><b>Sin fecha</b>
          {undated.map((it) => <button key={it.id} className="tagchip" draggable={it.can.move} onDragStart={(e) => { e.dataTransfer.setData("text/plain", it.id); setDrag({ item: it }); }} onDragEnd={() => setDrag(null)} onClick={() => set({ abrir: it.id })}><i className="bdot" style={{ background: it.brand_color ?? "#3B5BFD" }} /> {it.title}</button>)}
        </section>
      )}
      {q.error ? (q.error.status === 403 ? <NoPermission /> : <ErrorState message={q.error.message} onRetry={q.reload} />) : !q.data ? <Skeleton /> : s.view === "mes" ? <MonthView {...view} /> : s.view === "semana" ? <WeekView {...view} /> : s.view === "dia" ? <DayView {...view} />
        : items.length === 0 ? <Empty title={active ? "No hay publicaciones con estos filtros" : "No hay publicaciones en este mes"} text={active ? "Prueba con otros filtros o cambia de mes." : "Crea una publicación o cambia de mes."} action={create ? <Link className="btn primary" href={newUrl()}>Nueva publicación</Link> : undefined} /> : <ListView items={items} onOpen={view.onOpen} />}
      <DatesPanel brand={s.marca} canCreate={create} />
      {s.abrir && <ContentDetail id={s.abrir} onClose={() => set({ abrir: "" })} onChange={q.reload} onOpen={(id) => set({ abrir: id })} />}
      {csv && <CsvImport brandName={brands.data?.data.find((b) => b.id === s.marca)?.name ?? brands.data?.data[0]?.name ?? "Mi marca"} canSchedule={can("content.schedule")} onClose={() => setCsv(false)} onDone={q.reload} />}
    </>
  );
}
