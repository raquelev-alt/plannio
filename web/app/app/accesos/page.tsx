"use client";

import Link from "next/link";
import { PageHead } from "@/components/shell";
import { Empty, Load, Pill, Plat, useApi } from "@/components/ui";
import { date } from "@/lib/format";

const REASON: Record<string, string> = { token_expiring: "El acceso vence pronto", token_expired: "El acceso venció", permission_revoked: "El cliente retiró el permiso", platform_restriction: "Restricción de la plataforma", sync_failing: "La sincronización está fallando" };
type Row = { id: string; brand_id: string; brand_name: string; platform_code: string; platform_name: string; display_name: string; status: string; token_expires_at: string | null; admin_action_reason: string; admin_action_since: string };

// CON-03 · Bandeja de accesos por vencer.
export default function Accesos() {
  const q = useApi<{ data: Row[] }>("/connections/expiring");
  return (
    <>
      <PageHead title="Accesos por vencer" text="Cuentas que necesitan que alguien vuelva a autorizar el acceso. Plannio intenta renovarlas solo antes de avisarte." />
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Todo al día" text="Ninguna cuenta necesita atención." /> : null)}>
        {(d) => (
          <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Accesos por vencer">
            <table><thead><tr><th>Marca</th><th>Cuenta</th><th>Motivo</th><th>Estado</th><th>Vence</th><th /></tr></thead>
              <tbody>{d.data.map((r) => <tr key={r.id}><td><b>{r.brand_name}</b></td><td><Plat code={r.platform_code} small /> {r.display_name}</td><td>{REASON[r.admin_action_reason] ?? r.admin_action_reason}<br /><small className="faint">desde el {date(r.admin_action_since)}</small></td><td><Pill status={r.status} /></td><td className="num">{date(r.token_expires_at)}</td><td className="r"><Link className="btn small" href={"/app/conexiones?marca=" + r.brand_id}>Reconectar<span className="sr-only"> {r.display_name}</span></Link></td></tr>)}</tbody></table>
          </div></section>
        )}
      </Load>
    </>
  );
}
