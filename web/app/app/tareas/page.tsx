"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Confirm, Empty, Field, Icon, Load, Modal, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { date, initials } from "@/lib/format";

type Task = { id: string; brand_id: string | null; brand_name: string | null; title: string; description: string | null; status: string; assignee_id: string | null; assignee_name: string | null; due_on: string | null; overdue: boolean; lock_version: number };
type Lite = { id: string; name: string; color: string | null };
const COLS: [string, string][] = [["todo", "Por hacer"], ["doing", "En curso"], ["review", "En revisión"], ["done", "Hecho"]];

// EQP-01 y EQP-02 · Tablero de tareas del equipo: arrastrar entre columnas (o usar «Mover a» con teclado).
export default function Tareas() {
  const { me } = useSession();
  const q = useApi<{ data: Task[]; mine_open: number }>("/tasks");
  const brands = useApi<{ data: Lite[] }>("/brands");
  // La lista de personas viene con la bandeja: solo nombres del equipo, visibles para quien puede crear contenido.
  const people = useApi<{ people: { id: string; name: string }[] }>("/inbox?status=closed");
  const { run, busy } = useAction();
  const [mine, setMine] = useState(false);
  const [edit, setEdit] = useState<Task | string | null>(null);
  const [drop, setDrop] = useState<Task | null>(null);
  const [over, setOver] = useState<string | null>(null);
  const color = (id: string | null) => brands.data?.data.find((b) => b.id === id)?.color ?? "#94A3B8";
  const move = (t: Task, status: string) => t.status !== status && run(() => api(`/tasks/${t.id}`, { method: "PUT", body: { status, lock_version: t.lock_version } }).then(q.reload), `«${t.title}» pasó a ${COLS.find((c) => c[0] === status)![1]}`);

  return (
    <>
      <PageHead title="Tareas" text="El trabajo del equipo en un tablero. Arrastra las tarjetas entre columnas.">
        <div className="seg" role="group" aria-label="Filtro"><button aria-pressed={!mine} onClick={() => setMine(false)}>Todas</button><button aria-pressed={mine} onClick={() => setMine(true)}>Mis tareas{q.data ? ` (${q.data.mine_open})` : ""}</button></div>
        <button className="btn primary" onClick={() => setEdit("todo")}><Icon name="plus" />Nueva tarea</button>
      </PageHead>
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no hay tareas" text="Crea la primera tarea del equipo." action={<button className="btn primary" onClick={() => setEdit("todo")}>Nueva tarea</button>} /> : null)}>
        {(d) => (
          <div className="kb">
            {COLS.map(([key, label]) => {
              const items = d.data.filter((t) => t.status === key && (!mine || t.assignee_id === me.current!.membership_id));
              return (
                <section className={"kb-col k-" + key + (over === key ? " over" : "")} key={key} aria-label={label}
                  onDragOver={(e) => { e.preventDefault(); setOver(key); }} onDragLeave={(e) => { if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setOver(null); }}
                  onDrop={(e) => { e.preventDefault(); setOver(null); const t = d.data.find((x) => x.id === e.dataTransfer.getData("text/plain")); if (t) void move(t, key); }}>
                  <header><h2><i />{label}<b>{items.length}</b></h2><button className="cal-add" onClick={() => setEdit(key)} aria-label={`Nueva tarea en ${label}`}><Icon name="plus" size={16} /></button></header>
                  {items.length === 0 && <p className="kb-empty">{mine ? "No tienes tareas aquí" : "Sin tareas"}</p>}
                  {items.map((t) => (
                    <article className="kb-card" key={t.id} draggable onDragStart={(e) => e.dataTransfer.setData("text/plain", t.id)}>
                      {t.brand_name && <span className="kb-brand"><i className="bdot" style={{ background: color(t.brand_id) }} />{t.brand_name}</span>}
                      <button className="kb-t" onClick={() => setEdit(t)}><span className="sr-only">Editar </span>{t.title}</button>
                      <div className="kb-meta">{t.due_on ? <span className={t.overdue ? "late" : ""}><Icon name="cal" size={14} />{date(t.due_on + "T12:00:00-05:00").replace(/ \d{4}$/, "")}{t.overdue && ", vencida"}</span> : <span>Sin fecha</span>}{t.assignee_name && <span className="u-av sm" title={t.assignee_name} role="img" aria-label={"Asignada a " + t.assignee_name}>{initials(t.assignee_name)}</span>}</div>
                      <label className="sr-only" htmlFor={"mv-" + t.id}>Mover «{t.title}» a</label>
                      <select className="select" id={"mv-" + t.id} value={t.status} onChange={(e) => void move(t, e.target.value)}>{COLS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}</select>
                    </article>
                  ))}
                </section>
              );
            })}
          </div>
        )}
      </Load>
      {edit && <TaskForm task={typeof edit === "string" ? null : edit} column={typeof edit === "string" ? edit : ""} brands={brands.data?.data ?? []} people={people.data?.people ?? []} me={me.current!.membership_id} onClose={() => setEdit(null)} onDone={() => { setEdit(null); q.reload(); }} onDrop={(t) => { setEdit(null); setDrop(t); }} />}
      {drop && <Confirm title="Eliminar tarea" text={`«${drop.title}» se quitará del tablero. No se puede deshacer.`} action="Sí, eliminar" danger busy={busy} onClose={() => setDrop(null)} onConfirm={async () => { if (await run(() => api("/tasks/" + drop.id, { method: "DELETE" }).then(q.reload), "Tarea eliminada")) setDrop(null); }} />}
    </>
  );
}

function TaskForm({ task, column, brands, people, me, onClose, onDone, onDrop }: { task: Task | null; column: string; brands: Lite[]; people: { id: string; name: string }[]; me: string; onClose: () => void; onDone: () => void; onDrop: (t: Task) => void }) {
  const [f, setF] = useState({ title: task?.title ?? "", description: task?.description ?? "", brand_id: task?.brand_id ?? "", due_on: task?.due_on ?? "", assignee_id: task ? task.assignee_id ?? "" : me });
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  async function save(e: FormEvent) {
    e.preventDefault();
    setError(""); setBusy(true);
    const body = { title: f.title.trim(), description: f.description.trim() || null, brand_id: f.brand_id || null, due_on: f.due_on || null, assignee_id: f.assignee_id || null };
    try {
      if (task) await api("/tasks/" + task.id, { method: "PUT", body: { ...body, lock_version: task.lock_version } });
      else { const t = await api<Task>("/tasks", { body }); if (column !== "todo") await api("/tasks/" + t.id, { method: "PUT", body: { status: column, lock_version: t.lock_version } }); }
      onDone();
    } catch (err) { setError(err instanceof ApiError ? (err.first("title") ?? err.message) : "Ocurrió un error."); setBusy(false); }
  }
  return (
    <Modal title={task ? "Editar tarea" : "Nueva tarea"} onClose={onClose}>
      <form onSubmit={save} noValidate>
        <Field label="Título" id="tk-t" error={error}><input className="input" id="tk-t" value={f.title} onChange={(e) => setF({ ...f, title: e.target.value })} /></Field>
        <Field label="Detalle (opcional)" id="tk-x"><textarea className="input" id="tk-x" rows={3} value={f.description} onChange={(e) => setF({ ...f, description: e.target.value })} /></Field>
        <div className="form-2">
          <Field label="Responsable" id="tk-a"><select className="select" id="tk-a" value={f.assignee_id} onChange={(e) => setF({ ...f, assignee_id: e.target.value })}><option value="">Sin responsable</option>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</select></Field>
          <Field label="Fecha límite (opcional)" id="tk-d"><input className="input" id="tk-d" type="date" value={f.due_on} onChange={(e) => setF({ ...f, due_on: e.target.value })} /></Field>
        </div>
        <Field label="Marca (opcional)" id="tk-b"><select className="select" id="tk-b" value={f.brand_id} onChange={(e) => setF({ ...f, brand_id: e.target.value })}><option value="">Sin marca</option>{brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</select></Field>
        <div className="actions">{task && <button className="btn danger-ghost" type="button" style={{ marginRight: "auto" }} onClick={() => onDrop(task)}>Eliminar</button>}<button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" type="submit" disabled={busy}>{task ? "Guardar cambios" : "Crear tarea"}</button></div>
      </form>
    </Modal>
  );
}
