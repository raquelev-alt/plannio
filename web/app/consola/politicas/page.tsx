"use client";

import { ConsoleList } from "@/components/console-tables";
import { Pill } from "@/components/ui";
import { date } from "@/lib/format";

type L = { doc_key: string; version: string; title: string; status: string; effective_from: string | null; note: string | null };

// CMS-08 · Políticas con versiones. Una versión publicada queda congelada: los cambios crean una versión nueva.
export default function Politicas() {
  return <ConsoleList<L, { data: L[]; warning: string }> path="/console/legal" title="Políticas" text="Documentos legales del sitio, con sus versiones." emptyText="Aún no hay documentos."
    pick={(d) => d.data} head={["Documento", "Versión", "Estado", "Vigente desde", "Nota"]}
    before={(d) => <p className="notice warn"><span>{d.warning}</span></p>}
    row={(l) => <tr key={l.doc_key + l.version}><td><b>{l.title}</b><br /><small className="faint">{l.doc_key}</small></td><td className="num">{l.version}</td><td><Pill status={l.status === "published" ? "active" : "draft"} label={l.status === "published" ? "Publicada" : "Borrador"} /></td><td className="num">{date(l.effective_from)}</td><td>{l.note ?? "—"}</td></tr>} />;
}
