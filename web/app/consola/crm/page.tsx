"use client";

import { ConsoleList, Blocked } from "@/components/console-tables";
import { Pill } from "@/components/ui";
import { dateTime } from "@/lib/format";

type E = { id: number; event_id: string; event: string; status: string; attempts: number; next_attempt_at: string; last_response_code: number | null; created_at: string };
type D = { settings: { is_enabled: boolean; name: string; mode: string; has_token: boolean; has_secret: boolean }; outbox: E[]; blocked: string };

// CRM-01 · Conexión con el CRM: Plannio solo envía eventos (outbox con reintentos e id único). El seguimiento vive en el CRM.
export default function Crm() {
  return <ConsoleList<E, D> path="/console/crm" title="Conexión con el CRM" text="Eventos que Plannio envía al CRM de la empresa. Aquí no hay estados de seguimiento comercial." emptyText="Aún no hay eventos en la cola."
    pick={(d) => d.outbox} head={["Evento", "Identificador único", "Estado", "Intentos", "Próximo intento", "Respuesta", "Creado"]}
    before={(d) => <><Blocked>{d.blocked}</Blocked><p className="notice"><span>Conexión {d.settings.is_enabled ? "activada" : "apagada"} · modo {d.settings.mode === "api" ? "API" : "webhook"} · token {d.settings.has_token ? "cargado" : "sin cargar"} · firma HMAC {d.settings.has_secret ? "configurada" : "sin configurar"}. Con la conexión apagada, los eventos esperan en la cola: no se pierden. Reintentos a 1, 3, 9, 27 y 81 minutos (máximo 5).</span></p></>}
    row={(e) => <tr key={e.id}><td><b>{e.event}</b></td><td className="num"><small>{e.event_id}</small></td><td><Pill status={e.status} label={{ pending: "En cola", sent: "Enviado", retrying: "Reintentando", failed: "Falló" }[e.status]} /></td><td className="num">{e.attempts} de 5</td><td className="num">{e.status === "sent" ? "—" : dateTime(e.next_attempt_at)}</td><td className="num">{e.last_response_code ?? "—"}</td><td className="num">{dateTime(e.created_at)}</td></tr>} />;
}
