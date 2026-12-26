"use client";

import { useState, type FormEvent } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { BlockedFlag, DemoFlag, Field, Load, Modal, useAction, useApi } from "@/components/ui";
import { ApiError, api } from "@/lib/api";

type I = { platform_code: string; name: string; stage: number; environment: string; is_enabled: boolean; use_fake_connector: boolean; client_id: string | null; api_version: string | null; redirect_uri: string | null; access_status: string; restriction_note: string | null; has_secret: boolean };
const ACCESS: Record<string, string> = { not_requested: "Sin solicitar", testing: "En pruebas", in_review: "En revisión", approved: "Aprobado", restricted: "Restringido" };

// OPE-03 · Integraciones y trámites. Los secretos se guardan cifrados y nunca se muestran.
export default function Integraciones() {
  const { staffCan } = useSession();
  const q = useApi<{ data: I[]; force_fake: boolean }>("/console/integrations");
  const { run, busy } = useAction();
  const [edit, setEdit] = useState<I | null>(null);
  const [f, setF] = useState({ client_id: "", client_secret: "", api_version: "", access_status: "not_requested", use_fake_connector: true, is_enabled: false });
  const [error, setError] = useState("");
  const open = (i: I) => { setError(""); setEdit(i); setF({ client_id: i.client_id ?? "", client_secret: "", api_version: i.api_version ?? "", access_status: i.access_status, use_fake_connector: i.use_fake_connector, is_enabled: i.is_enabled }); };
  async function save(e: FormEvent) {
    e.preventDefault();
    setError("");
    try { await api("/console/integrations/" + edit!.platform_code, { method: "PUT", body: { ...f, client_id: f.client_id || null, client_secret: f.client_secret || null, api_version: f.api_version || null, redirect_uri: edit!.redirect_uri, environment: edit!.environment } }); setEdit(null); q.reload(); await run(async () => {}, "Integración guardada"); }
    catch (err) { setError(err instanceof ApiError ? err.message : "Ocurrió un error."); }
  }
  return (
    <>
      <PageHead title="Integraciones" text="Credenciales y estado del trámite de acceso con cada plataforma. Cada red se conecta con su API oficial." />
      <Load q={q}>
        {(d) => (
          <div className="stack">
            {d.force_fake && <p className="notice warn"><DemoFlag>DEMO</DemoFlag><span>PLANNIO_FORCE_FAKE_CONNECTORS está activo: todas las redes usan el conector de prueba, sin importar lo configurado aquí.</span></p>}
            <section className="panel"><div className="table-wrap" tabIndex={0} role="region" aria-label="Integraciones">
              <table><thead><tr><th>Plataforma</th><th>Etapa</th><th>Trámite de acceso</th><th>Modo</th><th>Credenciales</th><th /></tr></thead>
                <tbody>{d.data.map((i) => (
                  <tr key={i.platform_code}><td><b>{i.name}</b>{i.restriction_note ? <><br /><small className="faint">{i.restriction_note}</small></> : null}</td><td className="num">{i.stage}</td>
                    <td>{i.access_status === "approved" ? <span className="pill good"><span className="dot" />Aprobado</span> : <BlockedFlag>{ACCESS[i.access_status]}</BlockedFlag>}</td>
                    <td>{i.use_fake_connector || d.force_fake ? <DemoFlag>Conector de prueba</DemoFlag> : <span className="pill good"><span className="dot" />Datos reales</span>}</td>
                    <td>{i.client_id && i.has_secret ? "Cargadas" : "Faltan"}</td>
                    <td className="r">{staffCan("integrations.manage") && <button className="btn small" onClick={() => open(i)}>Configurar<span className="sr-only"> {i.name}</span></button>}</td></tr>
                ))}</tbody></table>
            </div></section>
          </div>
        )}
      </Load>
      {edit && (
        <Modal title={`Configurar ${edit.name}`} onClose={() => setEdit(null)}>
          <form onSubmit={save} noValidate>
            <Field label="ID de la aplicación (client ID)" id="in-i"><input className="input" id="in-i" value={f.client_id} onChange={(e) => setF({ ...f, client_id: e.target.value })} autoComplete="off" /></Field>
            <Field label="Secreto de la aplicación" id="in-s" hint={edit.has_secret ? "Ya hay un secreto guardado. Déjalo vacío para conservarlo." : "Se guarda cifrado y no vuelve a mostrarse."}><input className="input" id="in-s" type="password" value={f.client_secret} onChange={(e) => setF({ ...f, client_secret: e.target.value })} autoComplete="new-password" /></Field>
            <Field label="Versión de la API" id="in-v"><input className="input" id="in-v" value={f.api_version} onChange={(e) => setF({ ...f, api_version: e.target.value })} /></Field>
            <Field label="Estado del trámite de acceso" id="in-a"><select className="select" id="in-a" value={f.access_status} onChange={(e) => setF({ ...f, access_status: e.target.value })}>{Object.entries(ACCESS).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
            <label className="check"><input type="checkbox" checked={f.is_enabled} onChange={(e) => setF({ ...f, is_enabled: e.target.checked })} /> Integración habilitada</label>
            <label className="check"><input type="checkbox" checked={f.use_fake_connector} onChange={(e) => setF({ ...f, use_fake_connector: e.target.checked })} /> Usar el conector de prueba (DEMO)</label>
            <p className="fhint">Para usar datos reales, el trámite debe estar aprobado y las credenciales completas.</p>
            <p className="form-err" role="alert" hidden={!error}>{error}</p>
            <div className="actions"><button className="btn" type="button" onClick={() => setEdit(null)}>Cancelar</button><button className="btn primary" disabled={busy}>Guardar</button></div>
          </form>
        </Modal>
      )}
    </>
  );
}
