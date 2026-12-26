"use client";

import { ConsoleList } from "@/components/console-tables";
import { ROLE_NAMES } from "@/components/shell";
import { dateTime } from "@/lib/format";

type A = { id: number; action: string; subject_type: string; subject_id: string | null; actor_role: string; occurred_at: string; actor: string };

// PLA-01 · Auditoría de la consola (solo inserción): quién cambió qué y cuándo.
export default function Auditoria() {
  return <ConsoleList<A, { data: A[] }> path="/console/audit" title="Auditoría" text="Cada cambio hecho desde la consola. No se puede editar ni borrar." emptyText="Aún no hay cambios registrados."
    pick={(d) => d.data} head={["Fecha", "Persona", "Rol", "Acción", "Sobre"]}
    row={(a) => <tr key={a.id}><td className="num">{dateTime(a.occurred_at)}</td><td><b>{a.actor}</b></td><td>{ROLE_NAMES[a.actor_role] ?? a.actor_role}</td><td className="num">{a.action}</td><td className="num">{a.subject_type}{a.subject_id ? " · " + a.subject_id.slice(0, 18) : ""}</td></tr>} />;
}
