"use client";

import { PageHead } from "@/components/shell";
import { Empty, Load, Pill, Plat, useAction, useApi } from "@/components/ui";
import { api } from "@/lib/api";
import { dateTime } from "@/lib/format";

type Row = { id: string; title: string; brand_name: string; platform_code: string; status: string; attempts: number; max_attempts: number; next_retry_at: string | null; last_error: string | null };

// PUB-07 · Cola de publicación y reintentos.
export default function Cola() {
  const q = useApi<{ data: Row[]; retry_minutes: number[]; max_attempts: number }>("/queue");
  const { run, busy } = useAction();
  return (
    <>
      <PageHead title="Cola de reintentos" text="Publicaciones que fallaron y se están reintentando solas, o que necesitan tu atención." />
      <Load q={q} empty={(d) => (d.data.length === 0 ? <Empty title="Nada en la cola" text="Todas las publicaciones salieron bien. Si una falla, aparecerá aquí." /> : null)}>
        {(d) => (
          <section className="panel">
            <p className="fhint">Reintentos automáticos a los {d.retry_minutes.join(", ")} minutos (máximo {d.max_attempts} intentos). Si la red pide esperar, se respeta su tiempo.</p>
            <div className="table-wrap" tabIndex={0} role="region" aria-label="Cola de reintentos">
              <table><thead><tr><th>Publicación</th><th>Red</th><th>Estado</th><th className="r">Intentos</th><th>Próximo intento</th><th>Motivo</th><th /></tr></thead>
                <tbody>{d.data.map((r) => (
                  <tr key={r.id}><td><b>{r.title}</b><br /><small className="faint">{r.brand_name}</small></td><td><Plat code={r.platform_code} small /></td><td><Pill status={r.status} /></td><td className="r num">{r.attempts} de {r.max_attempts}</td><td className="num">{dateTime(r.next_retry_at)}</td><td><small>{r.last_error ?? "—"}</small></td>
                    <td className="r"><button className="btn small" disabled={busy} onClick={() => run(() => api(`/queue/${r.id}/retry`, { method: "POST" }).then(q.reload), "Se volverá a intentar en el próximo minuto")}>Reintentar<span className="sr-only"> {r.title}</span></button></td></tr>
                ))}</tbody></table>
            </div>
          </section>
        )}
      </Load>
    </>
  );
}
