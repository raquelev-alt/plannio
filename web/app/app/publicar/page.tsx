"use client";

import { useRouter } from "next/navigation";
import { useEffect, useMemo, useState } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { DemoFlag, Empty, Field, Icon, Load, Plat, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { PLATFORM } from "@/lib/format";

type Conn = {
  accounts: { id: string; platform_code: string; display_name: string; status: string }[];
  formats: { platform_code: string; format: string; name: string; text_limit: number | null; supports_publish: boolean }[];
  groups: { demo: boolean }[];
};
type Pick = { on: boolean; format: string; privacy: string; consent: boolean };

// PUB-01, PUB-02 y PUB-03 · Editor de publicaciones multired con vista previa y opciones obligatorias de TikTok.
export default function Publicar() {
  const { can } = useSession();
  const router = useRouter();
  const toast = useToast();
  const { brands, id: brand, choose, q: bq } = useBrand();
  const conn = useApi<Conn>(brand ? `/brands/${brand}/connections` : null);
  const [title, setTitle] = useState("");
  const [text, setText] = useState("");
  const [when, setWhen] = useState("");
  const [approval, setApproval] = useState(false);
  const [ai, setAi] = useState(false);
  const [picks, setPicks] = useState<Record<string, Pick>>({});
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  useEffect(() => setPicks({}), [brand]);

  const publishable = useMemo(() => (conn.data?.accounts ?? []).filter((a) => conn.data!.formats.some((f) => f.platform_code === a.platform_code && f.supports_publish)), [conn.data]);
  const formatsOf = (p: string) => conn.data?.formats.filter((f) => f.platform_code === p) ?? [];
  const chosen = publishable.filter((a) => picks[a.id]?.on);
  const limit = Math.min(...chosen.map((a) => formatsOf(a.platform_code)[0]?.text_limit ?? Infinity), Infinity);
  const demo = conn.data?.groups.some((g) => g.demo) ?? false;

  async function save(action: "draft" | "approval" | "schedule" | "now") {
    setError("");
    if (title.trim().length < 2) return setError("Ponle un título a la publicación.");
    if (action !== "draft" && chosen.length === 0) return setError("Elige al menos una red.");
    if ((action === "schedule" || (action === "approval" && when)) && (!when || new Date(when) <= new Date())) return setError("Elige una fecha y hora futuras.");
    for (const a of chosen) if (a.platform_code === "tiktok" && (!picks[a.id]!.privacy || !picks[a.id]!.consent)) return setError("TikTok exige elegir la privacidad y aceptar su declaración.");
    setBusy(true);
    try {
      const item = await api<{ id: string }>("/content", { body: {
        brand_id: brand, title: title.trim(), base_text: text, approval_required: approval || action === "approval", ai_generated: ai,
        variants: chosen.map((a) => ({ social_account_id: a.id, format: picks[a.id]!.format || formatsOf(a.platform_code)[0]!.format, scheduled_at: when ? new Date(when).toISOString() : null,
          ...(a.platform_code === "tiktok" ? { tiktok: { privacy_level: picks[a.id]!.privacy, consent: picks[a.id]!.consent } } : {}) })) } });
      if (action === "approval") await api(`/content/${item.id}/request-approval`, { method: "POST" });
      if (action === "schedule") await api(`/content/${item.id}/schedule`, { method: "POST" });
      if (action === "now") { const r = await api<{ message: string; demo: boolean }>(`/content/${item.id}/publish-now`, { method: "POST" }); toast(r.message); }
      else toast({ draft: "Borrador guardado", approval: "Enviada al cliente para aprobación", schedule: "Publicación programada" }[action]);
      router.push("/app/calendario");
    } catch (e) { setError(e instanceof ApiError ? e.message : "Ocurrió un error. Inténtalo de nuevo."); }
    finally { setBusy(false); }
  }

  return (
    <>
      <PageHead title="Nueva publicación" text="Escribe una vez y adapta el formato a cada red.">{brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} />}</PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Necesitas una marca con cuentas conectadas para publicar." /> : null)}>
        {() => (
          <div className="editor">
            <section className="panel">
              <Field label="Título interno" id="pb-t"><input className="input" id="pb-t" value={title} onChange={(e) => setTitle(e.target.value)} maxLength={200} /></Field>
              <Field label="Texto" id="pb-x" hint={Number.isFinite(limit) ? `${text.length} de ${limit} caracteres (límite más corto de las redes elegidas)` : `${text.length} caracteres`} error={Number.isFinite(limit) && text.length > limit ? "El texto supera el límite de una de las redes elegidas." : undefined}>
                <textarea className="input" id="pb-x" rows={6} value={text} onChange={(e) => setText(e.target.value)} />
              </Field>
              <fieldset style={{ border: 0, padding: 0, margin: "0 0 14px" }}>
                <legend className="lbl">Redes de esta marca</legend>
                {conn.loading ? <div className="sk" style={{ height: 60 }} role="status" aria-label="Cargando cuentas" /> : publishable.length === 0 ? <p className="notice">Esta marca no tiene cuentas donde publicar. Conéctalas en Conexiones.</p> : publishable.map((a) => {
                  const p = picks[a.id] ?? { on: false, format: formatsOf(a.platform_code)[0]?.format ?? "", privacy: "", consent: false };
                  const up = (v: Partial<Pick>) => setPicks((s) => ({ ...s, [a.id]: { ...p, ...v } }));
                  return (
                    <div key={a.id} style={{ borderBottom: "1px solid var(--line)", padding: "8px 0" }}>
                      <div className="row-actions">
                        <label className="check grow"><input type="checkbox" checked={p.on} onChange={(e) => up({ on: e.target.checked })} /> <Plat code={a.platform_code} /> {a.display_name}</label>
                        {p.on && <select className="select" aria-label={`Formato en ${PLATFORM[a.platform_code]?.[2] ?? a.platform_code}`} value={p.format} onChange={(e) => up({ format: e.target.value })}>{formatsOf(a.platform_code).map((f) => <option key={f.format} value={f.format}>{f.name}</option>)}</select>}
                      </div>
                      {p.on && a.platform_code === "tiktok" && (
                        <div className="notice" style={{ marginTop: 8, display: "grid" }}>
                          <b>Opciones de TikTok</b><span>Cuenta: {a.display_name}</span>
                          <label htmlFor={"tk-" + a.id} className="lbl">¿Quién puede ver este video?</label>
                          <select className="select" id={"tk-" + a.id} value={p.privacy} onChange={(e) => up({ privacy: e.target.value })}><option value="">Elige una opción</option><option value="PUBLIC_TO_EVERYONE">Todos</option><option value="MUTUAL_FOLLOW_FRIENDS">Amigos</option><option value="FOLLOWER_OF_CREATOR">Seguidores</option><option value="SELF_ONLY">Solo yo</option></select>
                          <small className="fhint">Comentarios, dúos y stitch quedan apagados por defecto.</small>
                          <label className="check"><input type="checkbox" checked={p.consent} onChange={(e) => up({ consent: e.target.checked })} /> Al publicar, acepto la Política de uso de música de TikTok.</label>
                        </div>
                      )}
                    </div>
                  );
                })}
              </fieldset>
              <Field label="Fecha y hora (hora de este equipo)" id="pb-w" hint="Se guarda en UTC y se muestra en la zona horaria de la marca."><input className="input" id="pb-w" type="datetime-local" value={when} onChange={(e) => setWhen(e.target.value)} style={{ maxWidth: 260 }} /></Field>
              <label className="check"><input type="checkbox" checked={approval} onChange={(e) => setApproval(e.target.checked)} /> Requiere aprobación del cliente antes de publicarse</label>
              <label className="check"><input type="checkbox" checked={ai} onChange={(e) => setAi(e.target.checked)} /> Contenido generado con IA (se etiqueta)</label>
              <p className="form-err" role="alert" hidden={!error}>{error}</p>
              <div className="row-actions" style={{ marginTop: 12 }}>
                <button className="btn" disabled={busy} onClick={() => save("draft")}>Guardar borrador</button>
                <button className="btn soft" disabled={busy} onClick={() => save("approval")}>Enviar a aprobación</button>
                {can("content.schedule") && <button className="btn primary" disabled={busy || approval} onClick={() => save("schedule")}><Icon name="cal" />Programar</button>}
                {can("content.schedule") && <button className="btn" disabled={busy || approval} onClick={() => save("now")}>Publicar ahora</button>}
                {demo && <DemoFlag>DEMO · no publica en redes reales</DemoFlag>}
              </div>
            </section>
            <aside className="pv-col panel" aria-label="Vista previa">
              <div className="panel-h"><h2 className="grow">Vista previa</h2></div>
              {chosen.length === 0 ? <p className="muted">Elige una red para ver cómo quedará.</p> : chosen.map((a) => (
                <div key={a.id} style={{ border: "1px solid var(--line)", borderRadius: 12, padding: 12, marginBottom: 10 }}>
                  <div className="row-actions"><Plat code={a.platform_code} small /><b>{a.display_name}</b></div>
                  <p style={{ whiteSpace: "pre-wrap", margin: "8px 0 0", overflowWrap: "anywhere" }}>{text || "Tu texto aparecerá aquí."}</p>
                  {ai && <small className="k-mono">Etiqueta: contenido generado con IA</small>}
                </div>
              ))}
            </aside>
          </div>
        )}
      </Load>
    </>
  );
}
