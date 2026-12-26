"use client";

import type { ReactNode } from "react";
import { PageHead } from "./shell";
import { BlockedFlag, Empty, Load, useApi } from "./ui";

/** Listado de solo lectura de la consola con sus tres estados (carga, vacío, error). */
export function ConsoleList<T, D>({ path, title, text, pick, head, row, emptyText, before }: { path: string; title: string; text: string; pick: (d: D) => T[]; head: string[]; row: (r: T, i: number) => ReactNode; emptyText: string; before?: (d: D) => ReactNode }) {
  const q = useApi<D>(path);
  return (
    <>
      <PageHead title={title} text={text} />
      <Load q={q}>
        {(d) => (
          <div className="stack">
            {before?.(d)}
            {pick(d).length === 0 ? <Empty title="Sin registros" text={emptyText} /> : (
              <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label={title}>
                <table><thead><tr>{head.map((h) => <th key={h}>{h}</th>)}</tr></thead><tbody>{pick(d).map(row)}</tbody></table>
              </div></section>
            )}
          </div>
        )}
      </Load>
    </>
  );
}

export function Blocked({ children }: { children: ReactNode }) {
  return <p className="notice warn"><BlockedFlag>Bloqueado</BlockedFlag><span>{children}</span></p>;
}
