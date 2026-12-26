"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Empty, Field, Load, Modal, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date, initials } from "@/lib/format";

type Task = { id: string; brand_id: string | null; brand_name: string | null; title: string; status: string; assignee_id: string | null; assignee_name: string | null; due_on: string | null; overdue: boolean; lock_version: number };
const COLS: [string, string][] = [["todo", "Por hacer"], ["doing", "En curso"], ["review", "En revisión"], ["done", "Hecho"]];

// EQP-01 y EQP-02 · Tablero de tareas del equipo: arrastrar entre columnas (o usar «Mover a» con teclado).
export default function Tareas() {
  const { me } = useSession();
  const q = useApi<{ data: Task[]; mine_open: number }>("/tasks");
  const brands = useApi<{ data: { id: string; name: string }[] }>("/brands");
  const { run } = useAction();
  const [mine, setMine] = useState(false);
  const [open, setOpen] = useState(false);
  const [f, setF] = useState({ title: "", brand_id: "", due_on: "" });
  const [error, setError] = useState("");
  const [over, setOver] = useState<string | null>(null);

  const move = (t: Task, status: string) => t.status !== status && run(() => api(`/tasks/${t.id}`, { method: "PUT", body: { status, lock_version: t.lock_version } }).then(q.reload), `«${t.title}» pasó a ${COLS.find((c) => c[0] === status)![1]}`);
  async function create(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { await api("/tasks", { body: { title: f.title.trim(), brand_id: f.brand_id || null, due_on: f.due_on || null, assignee_id: me.current!.membership_id } }); setOpen(false); setF({ title: "", brand_id: "", due_on: "" }); q.reload(); }
    catch (err) { setError(err instanceof ApiError ? (err.first("title") ?? err.message) : "Ocurrió un error."); }
  }

  return (
    <>
      <PageHead title="Tareas" text="El trabajo del equipo en un tablero. Arrastra las tarjetas entre columnas.">
        <div className="seg" role="group" aria-label="Filtro"><button aria-pressed={!mine} onClick={() => setMine(false)}>Todas</button><button aria-pressed={mine} onClick={() => setMine(true)}>Mis tareas{q.data ? ` (${q.data.mine_open})` : ""}</button></div>
        <button className="btn primary" onClick={() => setOpen(true)}>Nueva tarea</button>
      </PageHead>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay tareas" text="Crea la primera tarea del equipo." action={<button className="btn primary" onClick={() => setOpen(true)}>Nueva tarea</button>} /> : null)}>
        {(d) => (
          <div className="kb">
            {COLS.map(([key, label]) => {
              const items = d.data.filter((t) => t.status === key && (!mine || t.assignee_id === me.current!.membership_id));
              return (
                <section className="kb-col" key={key} aria-label={label} style={over === key ? { outline: "2px solid var(--accent)" } : undefined}
                  onDragOver={(e) => { e.preventDefault(); setOver(key); }} onDragLeave={() => setOver(null)}
                  onDrop={(e) => { e.preventDefault(); setOver(null); const t = d.data.find((x) => x.id === e.dataTransfer.getData("text/plain")); if (t) void move(t, key); }}>
                  <header><b>{label}</b><em className="cnt">{items.length}</em></header>
                  {items.map((t) => (
                    <article className="kb-card" key={t.id} draggable onDragStart={(e) => e.dataTransfer.setData("text/plain", t.id)}>
                      <b>{t.title}</b>
                      <div className="kb-meta">{t.brand_name && <span>{t.brand_name}</span>}{t.due_on && <span style={t.overdue ? { color: "#B91C1C", fontWeight: 600 } : undefined}>{date(t.due_on)}{t.overdue ? " · vencida" : ""}</span>}{t.assignee_name && <span className="u-av sm" title={t.assignee_name} aria-label={"Asignada a " + t.assignee_name}>{initials(t.assignee_name)}</span>}</div>
                      <label className="sr-only" htmlFor={"mv-" + t.id}>Mover «{t.title}» a</label>
                      <select className="select" id={"mv-" + t.id} value={t.status} onChange={(e) => void move(t, e.target.value)} style={{ marginTop: 8, minHeight: 36 }}>{COLS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
                    </article>
                  ))}
                </section>
              );
            })}
          </div>
        )}
      </Load>
      {open && (
        <Modal title="Nueva tarea" onClose={() => setOpen(false)}>
          <form onSubmit={create} noValidate>
            <Field label="Título" id="tk-t" error={error}><input className="input" id="tk-t" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></Field>
            <Field label="Marca (opcional)" id="tk-b"><select className="select" id="tk-b" value={f.brand_id} onChange={(e) => setF({ ...f, brand_id: e.target.value })}><option value="">Sin marca</option>{brands.data?.data.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field>
            <Field label="Fecha límite (opcional)" id="tk-d"><input className="input" id="tk-d" type="date" value={f.due_on} onChange={(e) => setF({ ...f, due_on: e.target.value })} /></Field>
            <div className="actions"><button className="btn" type="button" onClick={() => setOpen(false)}>Cancelar</button><button className="btn primary" type="submit">Crear tarea</button></div>
          </form>
        </Modal>
      )}
    </>
  );
}
