"use client";

import { useRef, useState } from "react";
import { Icon, Modal, Plat, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { addDays, today } from "@/lib/calendar";

type Row = { row: number; date: string; time: string; brand: string; network: string; platform?: string; format_label: string; text: string; link: string; error: string | null };
const COLUMNS = "fecha,hora,marca,red,formato,texto,enlace del archivo";

/** Excel en español guarda los CSV en Windows-1252: si no es UTF-8 válido, se lee así para no romper las tildes. */
function decode(bytes: ArrayBuffer): string {
  try { return new TextDecoder("utf-8", { fatal: true }).decode(bytes); } catch { return new TextDecoder("windows-1252").decode(bytes); }
}

/** EQP-04 · Programar publicaciones desde un archivo: plantilla, revisión por fila e importación solo de las válidas. */
export function CsvImport({ brandName, canSchedule, onClose, onDone }: { brandName: string; canSchedule: boolean; onClose: () => void; onDone: () => void }) {
  const toast = useToast();
  const input = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<{ name: string; csv: string } | null>(null);
  const [rows, setRows] = useState<Row[] | null>(null);
  const [draft, setDraft] = useState(true);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [over, setOver] = useState(false);
  const valid = rows?.filter((r) => r.error === null).length ?? 0;
  const label = (n: number) => `${n} ${n === 1 ? "publicación" : "publicaciones"}`;

  function template() {
    const d = addDays(today(), 7);
    const csv = `${COLUMNS}\n${d},19:00,${/[",]/.test(brandName) ? `"${brandName.replace(/"/g, '""')}"` : brandName},Instagram,Reel,"Escribe aquí el texto, con comas si hace falta",\n${addDays(d, 1)},12:00,${/[",]/.test(brandName) ? `"${brandName.replace(/"/g, '""')}"` : brandName},Facebook,Post,Otro texto,https://ejemplo.pe/foto.jpg\n`;
    const url = URL.createObjectURL(new Blob(["\uFEFF" + csv], { type: "text/csv;charset=utf-8" }));
    const a = Object.assign(document.createElement("a"), { href: url, download: "plantilla-plannio.csv" });
    a.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
  async function read(f: File | undefined) {
    if (!f) return;
    setError(""); setRows(null); setFile(null);
    if (!/\.(csv|txt)$/i.test(f.name)) return setError("Sube un archivo .csv. En Excel: Archivo, Guardar como, CSV UTF-8.");
    if (f.size > 500_000) return setError("El archivo supera los 500 KB. Divídelo en partes.");
    setBusy(true);
    try {
      const csv = decode(await f.arrayBuffer());
      const r = await api<{ rows: Row[] }>("/content/import/preview", { body: { csv } });
      setFile({ name: f.name, csv }); setRows(r.rows);
    } catch (e) { setError(e instanceof ApiError ? e.message : "No pudimos leer el archivo."); }
    finally { setBusy(false); if (input.current) input.current.value = ""; }
  }
  async function go() {
    setBusy(true); setError("");
    try {
      const r = await api<{ ids: string[]; errors: { row: number; error: string }[] }>("/content/import", { body: { csv: file!.csv, as_draft: draft } });
      const late = r.errors.filter((e) => rows!.some((x) => x.row === e.row && x.error === null));
      onDone();
      if (r.ids.length === 0) { setError(`No se importó ninguna. ${late.map((e) => `Fila ${e.row}: ${e.error}`).join(". ")}`); return; }
      toast(`${label(r.ids.length)} ${r.ids.length === 1 ? "importada" : "importadas"}${draft ? " como borrador" : ""}`, { undo: () => { void api("/content/import/undo", { body: { ids: r.ids } }).then(onDone).catch((e: ApiError) => toast(e.message, { bad: true })); } });
      if (late.length > 0) { setRows((s) => s!.map((x) => ({ ...x, error: late.find((e) => e.row === x.row)?.error ?? x.error })).filter((x) => x.error !== null)); setFile(null); setError(`${late.length === 1 ? "Una fila no se pudo importar" : "Algunas filas no se pudieron importar"}: revisa el detalle.`); }
      else onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error. Inténtalo de nuevo."); }
    finally { setBusy(false); }
  }
  return (
    <Modal title="Programar publicaciones desde un archivo" onClose={onClose} wide>
      <ol className="csv-steps">
        <li><b>Descarga la plantilla</b> y llena una fila por publicación: fecha, hora, marca, red, formato, texto y enlace del archivo (opcional). <button type="button" className="more" onClick={template}>Descargar plantilla</button></li>
        <li><b>Sube el archivo CSV</b> y revisa la vista previa antes de importar.</li>
      </ol>
      <label className={"drop small" + (over ? " over" : "")} onDragOver={(e) => { e.preventDefault(); setOver(true); }} onDragLeave={() => setOver(false)} onDrop={(e) => { e.preventDefault(); setOver(false); void read(e.dataTransfer.files[0]); }}>
        <Icon name="upload" size={20} />
        <span><b>{file?.name ?? "Elige un archivo o arrástralo aquí"}</b><small>{busy && !rows ? "Revisando…" : rows ? `${rows.length} ${rows.length === 1 ? "fila" : "filas"} · ${valid} ${valid === 1 ? "válida" : "válidas"} · ${rows.length - valid} con error` : "CSV de hasta 200 filas"}</small></span>
        <input ref={input} type="file" accept=".csv,text/csv" className="sr-only" aria-label="Archivo CSV" onChange={(e) => void read(e.target.files?.[0])} />
      </label>
      {rows && rows.length > 0 && (
        <div className="table-wrap csv-table" tabIndex={0} role="region" aria-label="Vista previa del archivo">
          <table><thead><tr><th>Fila</th><th>Fecha</th><th>Hora</th><th>Marca</th><th>Red</th><th>Formato</th><th>Texto</th><th>Revisión</th></tr></thead>
            <tbody>{rows.map((r) => (
              <tr key={r.row} className={r.error ? "row-err" : undefined}><td className="num">{r.row}</td><td className="num">{r.date}</td><td className="num">{r.time}</td><td>{r.brand}</td><td>{r.platform ? <Plat code={r.platform} small /> : r.network}</td><td>{r.format_label}</td><td className="csv-x">{r.text}</td>
                <td><span className={"pill " + (r.error ? "bad" : "good")}><span className="dot" />{r.error ?? "Lista"}</span></td></tr>
            ))}</tbody></table>
        </div>
      )}
      {canSchedule && <label className="check"><input type="checkbox" checked={draft} onChange={(e) => setDraft(e.target.checked)} /> Importar como borradores (para revisarlas antes de programar)</label>}
      <p className="form-err" role="alert" hidden={!error}>{error}</p>
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button type="button" className="btn primary" disabled={busy || !file || valid === 0} onClick={go}>{busy && rows ? "Importando…" : `Importar ${label(valid)}`}</button></div>
    </Modal>
  );
}
