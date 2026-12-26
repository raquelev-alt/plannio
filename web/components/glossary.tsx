"use client";

import { PageHead } from "@/components/shell";
import { Load, Plat, useApi } from "@/components/ui";

type Def = { code: string; platform_code: string; common_code: string | null; name: string; description: string | null; comparability_note: string | null; data_delay_hours: number | null };

// MET-05 · Glosario de métricas: qué mide cada una, por qué no se comparan tal cual entre redes y cuánto tarda el dato.
export function Glossary() {
  const q = useApi<{ data: Def[] }>("/glossary");
  return (
    <>
      <PageHead title="Glosario de métricas" text="Qué mide cada indicador y por qué no se compara tal cual entre redes." />
      <Load q={q}>
        {(d) => {
          const groups = new Map<string, Def[]>();
          d.data.filter((x) => x.common_code && x.description).forEach((x) => groups.set(x.common_code!, [...(groups.get(x.common_code!) ?? []), x]));
          return (
            <div className="stack">
              {Array.from(groups.values()).map((defs) => (
                <section className="panel" key={defs[0]!.common_code}>
                  <div className="panel-h"><h2 className="grow">{defs[0]!.name}</h2><span className="plat-row">{defs.map((x) => <Plat key={x.code} code={x.platform_code} small />)}</span></div>
                  <p>{defs[0]!.description}</p>
                  {defs[0]!.comparability_note && <p className="muted"><b>Al comparar entre redes:</b> {defs[0]!.comparability_note}</p>}
                  <p className="fhint">El dato llega con un retraso de {Math.min(...defs.map((x) => x.data_delay_hours ?? 24))} a {Math.max(...defs.map((x) => x.data_delay_hours ?? 24))} horas, según la red.</p>
                </section>
              ))}
            </div>
          );
        }}
      </Load>
    </>
  );
}

