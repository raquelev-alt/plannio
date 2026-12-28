"use client";

import { useState } from "react";
import { Logo } from "@/components/connect";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Field, Icon, Load, Modal, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { dateTime } from "@/lib/format";

type Net = { platform: string; name: string; is_enabled: boolean; access_status: string; accounts: number; permissions: { scope: string; label: string; kind: string }[] };
type Check = { last_verified_at: string | null; last_verify_ok: boolean | null; last_verify_detail: string | null };
type Group = Check & { group: string; provider: string; portal: string; portal_url: string; id_label: string; secret_label: string; steps: string[]; reviews: string[]; networks: Net[]; configured: boolean; source: "consola" | "env" | null; client_id: string | null; has_secret: boolean; api_version: string | null; redirect_uri: string | null; default_redirect_uri: string; extra_settings: { login_customer_id?: string | null } | null };
type Ai = Check & { provider: string; name: string; is_active: boolean; has_key: boolean; source: string | null; key_hint: string | null; model: string; models: string[]; timeout_seconds: number; key_url: string };
type Data = { groups: Group[]; ai: Ai[]; media_public_url: string | null; demo: boolean };
const ACCESS: [string, string][] = [["not_requested", "Sin solicitar"], ["testing", "En pruebas"], ["in_review", "En revisión"], ["approved", "Aprobado"], ["restricted", "Restringido"]];
const FROM: Record<string, string> = { env: "Leída del archivo .env", consola: "Guardada aquí" };

function State({ ready, c }: { ready: boolean; c: Check }) {
  const [t, tone] = !ready ? ["Falta configurar", "neutral"] : c.last_verify_ok === null ? ["Sin verificar", "warn"] : c.last_verify_ok ? ["Verificada", "good"] : ["No válida", "bad"];
  return <span className={"pill " + tone}><span className="dot" />{t}</span>;
}

// OPE-03 · Claves de cada proveedor. Entran cifradas y nunca vuelven a mostrarse: la pantalla solo dice si existen y si el proveedor las reconoce.
export default function Integraciones() {
  const { staffCan } = useSession();
  const q = useApi<Data>("/console/integrations");
  const toast = useToast();
  const [edit, setEdit] = useState<Group | null>(null);
  const [ai, setAi] = useState<Ai | null>(null);
  const [busy, setBusy] = useState("");
  const may = staffCan("integrations.manage");
  async function verify(key: string, path: string) {
    setBusy(key);
    try { const r = await api<{ ok: boolean; detail: string }>(path, { method: "POST" }); toast(r.detail || (r.ok ? "El proveedor reconoce la clave" : "El proveedor no la reconoce"), { bad: !r.ok }); q.reload(); }
    catch (e) { toast(e instanceof ApiError ? e.message : "Ocurrió un error.", { bad: true }); }
    finally { setBusy(""); }
  }
  return (
    <>
      <PageHead title="Integraciones" text="Las aplicaciones oficiales y las claves que usa toda la plataforma. Se guardan cifradas y no vuelven a mostrarse." />
      <Load q={q}>
        {(d) => (
          <div className="stack">
            {d.demo && <p className="notice warn"><DemoFlag>PRUEBAS</DemoFlag><span>Este servidor está en modo de pruebas automáticas: no llama a servicios reales.</span></p>}
            <section aria-labelledby="in-ai"><h2 className="in-h" id="in-ai">Inteligencia artificial</h2>
              <div className="cn-grid">{d.ai.map((a) => (
                <article className="cn-acc" key={a.provider}><header><span className="cx-logo"><Icon name="spark" size={24} /></span><div className="grow"><h3>{a.name}</h3><small>{a.is_active ? "Es la que usa Plannio" : "No está en uso"}</small></div><State ready={a.has_key} c={a} /></header>
                  <dl><div><dt>Clave</dt><dd>{a.has_key ? <>{a.key_hint ? `Termina en ${a.key_hint.replace(/^[.…*]+/, "")}` : "Cargada"}<small>{FROM[a.source ?? ""]}</small></> : "Falta"}</dd></div><div><dt>Modelo</dt><dd>{a.model}</dd></div><div><dt>Espera máxima</dt><dd>{a.timeout_seconds} segundos</dd></div></dl>
                  <Result c={a} />
                  {may && <footer><button className="btn small primary" onClick={() => setAi(a)}>{a.has_key ? "Cambiar" : "Configurar"}<span className="sr-only"> {a.name}</span></button>{a.has_key && <button className="btn small" disabled={busy !== ""} onClick={() => void verify(a.provider, `/console/integrations/ai/${a.provider}/verify`)}>{busy === a.provider ? "Verificando…" : "Verificar clave"}<span className="sr-only"> de {a.name}</span></button>}<a className="btn small ghost" href={a.key_url} target="_blank" rel="noopener noreferrer">Obtener una clave<span className="sr-only"> de {a.name}</span></a></footer>}</article>
              ))}</div>
            </section>
            <section aria-labelledby="in-red"><h2 className="in-h" id="in-red">Redes sociales y anuncios</h2>
              {!d.media_public_url && <p className="notice warn" style={{ marginBottom: 16 }}><Icon name="alert" size={20} /><span>Instagram, TikTok y Google Business descargan las fotos desde una dirección pública https. Define PLANNIO_MEDIA_PUBLIC_URL en el servidor para poder publicarlas.</span></p>}
              <div className="cn-grid">{d.groups.map((g) => (
                <article className="cn-acc" key={g.group}><header><span className="in-nets">{g.networks.map((n) => <Logo key={n.platform} code={n.platform} size={22} />)}</span><div className="grow"><h3>{g.provider}</h3><small>{g.networks.map((n) => n.name).join(", ")}</small></div><State ready={g.configured} c={g} /></header>
                  <dl><div><dt>Aplicación</dt><dd className="in-id">{g.client_id ?? "Falta"}{g.source && <small>{FROM[g.source]}</small>}</dd></div><div><dt>Secreto</dt><dd>{g.has_secret ? "Cargado" : "Falta"}</dd></div><div><dt>Cuentas reales</dt><dd>{g.networks.reduce((n, x) => n + x.accounts, 0)}</dd></div></dl>
                  <Result c={g} />
                  <details><summary>Trámites que exige {g.provider}</summary><ul className="ia-miss" style={{ marginTop: 10 }}>{g.reviews.map((r) => <li key={r}>{r}</li>)}</ul></details>
                  {may && <footer><button className="btn small primary" onClick={() => setEdit(g)}>{g.configured ? "Cambiar" : "Configurar"}<span className="sr-only"> {g.provider}</span></button>{g.configured && <button className="btn small" disabled={busy !== ""} onClick={() => void verify(g.group, `/console/integrations/${g.group}/verify`)}>{busy === g.group ? "Verificando…" : "Verificar"}<span className="sr-only"> {g.provider}</span></button>}</footer>}</article>
              ))}</div>
            </section>
          </div>
        )}
      </Load>
      {edit && <EditApp g={edit} onClose={() => setEdit(null)} onDone={() => { setEdit(null); q.reload(); toast("Aplicación guardada. Verifícala para confirmar que el proveedor la reconoce."); }} />}
      {ai && <EditAi a={ai} onClose={() => setAi(null)} onDone={() => { setAi(null); q.reload(); toast("Configuración de IA guardada"); }} />}
    </>
  );
}

const Result = ({ c }: { c: Check }) => c.last_verified_at ? <p className={"cn-why" + (c.last_verify_ok ? " soft" : "")}><Icon name={c.last_verify_ok ? "check" : "alert"} size={17} /><span>{c.last_verify_detail} <small>{dateTime(c.last_verified_at)}</small></span></p> : null;

function EditApp({ g, onClose, onDone }: { g: Group; onClose: () => void; onDone: () => void }) {
  const [f, setF] = useState({ client_id: g.client_id ?? "", client_secret: "", api_version: g.api_version ?? "", redirect_uri: g.redirect_uri === g.default_redirect_uri ? "" : g.redirect_uri ?? "", login_customer_id: g.extra_settings?.login_customer_id ?? "" });
  const [nets, setNets] = useState(g.networks.map((n) => ({ platform: n.platform, name: n.name, is_enabled: n.is_enabled, access_status: n.access_status })));
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const toast = useToast();
  const uri = f.redirect_uri.trim() || g.default_redirect_uri;
  async function save() {
    setBusy(true); setError("");
    const v = (x: string) => x.trim() || null;
    try { await api(`/console/integrations/${g.group}`, { method: "PUT", body: { client_id: v(f.client_id), client_secret: v(f.client_secret), api_version: v(f.api_version), redirect_uri: v(f.redirect_uri), ...(g.group === "google" ? { login_customer_id: v(f.login_customer_id) } : {}), networks: nets.map((n) => ({ platform: n.platform, is_enabled: n.is_enabled, access_status: n.access_status })) } }); onDone(); }
    catch (e) { setError(e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : "Ocurrió un error."); setBusy(false); }
  }
  return (
    <Modal title={`Aplicación de ${g.provider}`} onClose={onClose} wide><form onSubmit={(e) => { e.preventDefault(); void save(); }} autoComplete="off">
      <ol className="in-steps">{g.steps.map((s) => <li key={s}>{s}</li>)}</ol>
      <p style={{ margin: "0 0 16px" }}><a href={g.portal_url} target="_blank" rel="noopener noreferrer">Abrir {g.portal}</a></p>
      <Field label="Dirección de retorno que debes registrar" id="in-u"><div className="cn-copy"><input className="input" id="in-u" readOnly value={uri} onFocus={(e) => e.target.select()} /><button type="button" className="btn" onClick={() => void navigator.clipboard.writeText(uri).then(() => toast("Dirección copiada"), () => toast("Cópiala a mano desde el campo", { bad: true }))}><Icon name="copy" size={16} />Copiar</button></div></Field>
      <div className="row2"><Field label={g.id_label} id="in-i"><input className="input" id="in-i" value={f.client_id} onChange={(e) => setF({ ...f, client_id: e.target.value })} autoComplete="off" /></Field>
        <Field label={g.secret_label} id="in-s" hint={g.has_secret ? "Ya hay una guardada. Déjalo vacío para conservarla." : "Se guarda cifrada y no vuelve a mostrarse."}><input className="input" id="in-s" type="password" value={f.client_secret} onChange={(e) => setF({ ...f, client_secret: e.target.value })} autoComplete="new-password" /></Field></div>
      {g.group === "google" && <Field label="Cuenta administradora de Google Ads (opcional)" id="in-l" hint="Los 10 dígitos de tu MCC, si administras las cuentas de tus clientes desde una."><input className="input" id="in-l" value={f.login_customer_id} onChange={(e) => setF({ ...f, login_customer_id: e.target.value })} placeholder="123-456-7890" /></Field>}
      <fieldset className="in-access"><legend>Redes y estado de su trámite</legend>{nets.map((n, i) => <div key={n.platform}><label className="check"><input type="checkbox" checked={n.is_enabled} onChange={(e) => setNets(nets.map((x, j) => (j === i ? { ...x, is_enabled: e.target.checked } : x)))} /> {n.name}</label><select className="select" aria-label={`Trámite de ${n.name}`} value={n.access_status} onChange={(e) => setNets(nets.map((x, j) => (j === i ? { ...x, access_status: e.target.value } : x)))}>{ACCESS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</select></div>)}</fieldset>
      <details className="in-adv"><summary>Opciones avanzadas</summary><div className="row2"><Field label="Versión de la API" id="in-v"><input className="input" id="in-v" value={f.api_version} onChange={(e) => setF({ ...f, api_version: e.target.value })} /></Field><Field label="Otra dirección de retorno" id="in-r" hint="Déjala vacía para usar la de arriba."><input className="input" id="in-r" type="url" value={f.redirect_uri} onChange={(e) => setF({ ...f, redirect_uri: e.target.value })} /></Field></div></details>
      {error && <p className="notice bad" role="alert">{error}</p>}
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? "Guardando…" : "Guardar"}</button></div>
    </form></Modal>
  );
}

function EditAi({ a, onClose, onDone }: { a: Ai; onClose: () => void; onDone: () => void }) {
  const [f, setF] = useState({ api_key: "", model: a.model, timeout_seconds: String(a.timeout_seconds), is_active: a.is_active || !a.has_key });
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  async function save() {
    setBusy(true); setError("");
    try { await api(`/console/integrations/ai/${a.provider}`, { method: "PUT", body: { api_key: f.api_key.trim() || null, model: f.model.trim() || null, timeout_seconds: Number(f.timeout_seconds), is_active: f.is_active } }); onDone(); }
    catch (e) { setError(e instanceof ApiError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : "Ocurrió un error."); setBusy(false); }
  }
  return (
    <Modal title={a.name} onClose={onClose}><form onSubmit={(e) => { e.preventDefault(); void save(); }} autoComplete="off">
      <Field label="Clave de la API" id="ai-k" hint={a.has_key ? "Ya hay una guardada. Déjalo vacío para conservarla." : "Se guarda cifrada en el servidor y no vuelve a mostrarse."}><input className="input" id="ai-k" type="password" value={f.api_key} onChange={(e) => setF({ ...f, api_key: e.target.value })} autoComplete="new-password" /></Field>
      <div className="row2"><Field label="Modelo" id="ai-m"><input className="input" id="ai-m" list="ai-ms" value={f.model} onChange={(e) => setF({ ...f, model: e.target.value })} /></Field><Field label="Espera máxima (segundos)" id="ai-t"><input className="input" id="ai-t" type="number" min={10} max={600} value={f.timeout_seconds} onChange={(e) => setF({ ...f, timeout_seconds: e.target.value })} /></Field></div><datalist id="ai-ms">{a.models.map((m) => <option key={m} value={m} />)}</datalist>
      <label className="check"><input type="checkbox" checked={f.is_active} onChange={(e) => setF({ ...f, is_active: e.target.checked })} /> Usar esta IA en Plannio</label>
      {error && <p className="notice bad" role="alert">{error}</p>}
      <div className="actions"><button type="button" className="btn" onClick={onClose}>Cancelar</button><button className="btn primary" disabled={busy}>{busy ? "Guardando…" : "Guardar"}</button></div>
    </form></Modal>
  );
}
