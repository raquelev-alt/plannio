"use client";

import { ConsoleList } from "@/components/console-tables";
import { Pill } from "@/components/ui";
import { dateTime } from "@/lib/format";

type P = { id: string; slug: string; title: string; kind: string; status: string; in_menu: boolean; in_footer: boolean; version: number; updated_at: string };

// CMS-02 · Páginas con bloques (listado). La API ya permite crearlas y publicarlas; el editor visual de bloques está pendiente.
export default function Paginas() {
  return <ConsoleList<P, { data: P[] }> path="/console/pages" title="Páginas" text="Páginas del sitio hechas con bloques. Solo las publicadas son visibles." emptyText="Aún no hay páginas creadas."
    pick={(d) => d.data} head={["Página", "Dirección", "Estado", "Menú", "Pie", "Versión", "Actualizada"]}
    before={() => <p className="notice">El editor visual de bloques (prototipo v16, pantalla 57) aún no está en esta versión; las páginas se crean por la API de la consola (POST /api/console/pages).</p>}
    row={(p) => <tr key={p.id}><td><b>{p.title}</b></td><td className="num">/p/{p.slug}</td><td><Pill status={p.status === "published" ? "active" : "draft"} label={p.status === "published" ? "Publicada" : "Borrador"} /></td><td>{p.in_menu ? "Sí" : "No"}</td><td>{p.in_footer ? "Sí" : "No"}</td><td className="num">{p.version}</td><td className="num">{dateTime(p.updated_at)}</td></tr>} />;
}
