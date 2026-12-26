"use client";

import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Blocked } from "@/components/console-tables";
import { Empty, Load, Pill, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { dateTime } from "@/lib/format";

type B = { id: string; code: string; start_at: string; status: string; lead_name: string | null; company: string | null; email: string; advisor: string };
type A = { id: string; name: string; start_time: string; end_time: string; is_active: boolean; google_connected: boolean };

// MKT-01 · Agenda de demostraciones propia: asesores, horarios y citas.
export default function Agenda() {
  const { staffCan } = useSession();
  const q = useApi<{ settings: { duration_min: number; buffer_min: number; timezone: string }; advisors: A[]; bookings: B[]; google: { note: string } }>("/console/agenda");
  const { run } = useAction();
  return (
    <>
      <PageHead title="Agenda de demos" text="Citas reservadas desde el sitio y disponibilidad de los asesores." />
      <Load q={q}>
        {(d) => (
          <div className="stack">
            <Blocked>{d.google.note}</Blocked>
            <section className="panel"><div className="panel-h"><h2 className="grow">Asesores</h2><span className="faint">Citas de {d.settings.duration_min} min · {d.settings.buffer_min} min entre citas · {d.settings.timezone}</span></div>
              {d.advisors.length === 0 ? <p className="muted">Aún no hay asesores configurados: el sitio no ofrecerá horarios.</p> : <ul>{d.advisors.map((a) => <li key={a.id}><b>{a.name}</b> · {a.start_time.slice(0, 5)} a {a.end_time.slice(0, 5)} · {a.is_active ? "activo" : "inactivo"} · Google Calendar {a.google_connected ? "conectado" : "sin conectar"}</li>)}</ul>}
            </section>
            {d.bookings.length === 0 ? <Empty title="Sin citas" text="Las demostraciones reservadas aparecerán aquí." /> : (
              <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Citas">
                <table><thead><tr><th>Código</th><th>Fecha y hora</th><th>Persona</th><th>Asesor</th><th>Estado</th></tr></thead>
                  <tbody>{d.bookings.map((b) => <tr key={b.id}><td className="num">{b.code}</td><td className="num">{dateTime(b.start_at)}</td><td><b>{b.lead_name ?? "—"}</b><br /><small className="faint">{b.company ?? b.email}</small></td><td>{b.advisor}</td>
                    <td>{staffCan("agenda.manage") ? <select className="select" aria-label={`Estado de la cita ${b.code}`} value={b.status} onChange={(e) => run(() => api("/console/agenda/bookings/" + b.id, { method: "PUT", body: { status: e.target.value } }).then(q.reload), "Cita actualizada")}><option value="confirmed">Confirmada</option><option value="attended">Asistió</option><option value="no_show">No asistió</option><option value="cancelled">Cancelada</option></select> : <Pill status={b.status} />}</td></tr>)}</tbody></table>
              </div></section>
            )}
          </div>
        )}
      </Load>
    </>
  );
}
