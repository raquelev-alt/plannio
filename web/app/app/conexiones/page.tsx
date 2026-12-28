"use client";

import { useEffect, useState, type FormEvent } from "react";
import { BrandSelect, useBrand } from "@/components/brand-select";
import { Avatar, ConnectModal, Logo } from "@/components/connect";
import { NetLogo, hasLogo } from "@/components/net-logo";
import { PageHead } from "@/components/shell";
import { Confirm, Empty, Field, Icon, Load, Modal, useAction, useApi, useToast } from "@/components/ui";
import { ApiError, api } from "@/lib/api";
import { NET, SECTIONS, STATE, list, nameOf, type Account, type Connections } from "@/lib/connections";
import { date, dateTime } from "@/lib/format";

// CON-01 y CON-02 · Conexiones por marca y enlace para que el cliente conecte sus cuentas.
export default function Conexiones() {
  const { brands, id: brand, choose, q: bq } = useBrand();
  const q = useApi<Connections>(brand ? `/brands/${brand}/connections` : null);
  const { run, busy } = useAction();
  const toast = useToast();
  const [link, setLink] = useState(false);
  const [add, setAdd] = useState<{ code?: string } | null>(null);
  const [off, setOff] = useState<Account | null>(null);
  const brandName = brands.find((b) => b.id === brand)?.name ?? "";
  useEffect(() => {
    const url = new URL(window.location.href), n = Number(url.searchParams.get("listo"));
    if (!n) return;
    toast(n === 1 ? "Cuenta conectada" : `${n} cuentas conectadas`);
    url.searchParams.delete("listo");
    window.history.replaceState(null, "", url);
  }, [toast]);

  return (
    <>
      <PageHead title="Conexiones" text="Las cuentas de cada marca, siempre con la autorización oficial de cada red.">
        {brands.length > 0 && <BrandSelect brands={brands} value={brand} onChange={choose} />}
        {q.data?.can_request && <button className="btn" onClick={() => setLink(true)}><Icon name="send" size={16} />Pedir al cliente</button>}
        {q.data?.can_manage && <button className="btn primary" onClick={() => setAdd({})}><Icon name="plus" size={16} />Conectar</button>}
      </PageHead>
      <Load q={bq} empty={(d) => (d.data.length === 0 ? <Empty title="Aún no tienes marcas" text="Crea una marca para conectar sus redes." /> : null)}>
        {() => (
          <Load q={q}>
            {(d) => {
              const real = d.accounts.filter((a) => !a.is_sample), due = real.filter((a) => a.state !== "connected"), free = d.networks.filter((n) => !d.accounts.some((a) => a.platform_code === n.platform));
              return (
                <>
                  <div className={"cx-sum" + (due.length || real.length === 0 ? " warn" : "")}>
                    <span className="cx-ic"><Icon name={due.length ? "alert" : "plug"} size={22} /></span>
                    <div className="grow"><b>{real.length === 0 ? `${brandName} aún no tiene cuentas reales conectadas` : `${brandName} tiene ${real.length} ${real.length === 1 ? "cuenta conectada" : "cuentas conectadas"}`}</b>
                      <p>{due.length ? `Revisa ${list([...new Set(due.map((a) => nameOf(a.platform_code)))])} para no interrumpir las publicaciones.` : real.length ? "Todos los accesos están al día." : "Conéctalas desde aquí o envía un enlace seguro a tu cliente para que las autorice."}</p></div>
                  </div>
                  {d.accounts.some((a) => a.is_sample) && <p className="notice cn-note"><Icon name="alert" size={20} /><span>Las cuentas de ejemplo vinieron con los datos de demostración. No están unidas a una red real: no publican ni reciben métricas nuevas.</span></p>}
                  {SECTIONS.map(([title, codes]) => {
                    const own = d.accounts.filter((a) => codes.includes(a.platform_code)).sort((a, b) => codes.indexOf(a.platform_code) - codes.indexOf(b.platform_code));
                    return own.length > 0 && <section className="cx-sec" key={title} aria-label={title}><h2>{title}</h2><div className="cn-grid">{own.map((a) => <AccountCard key={a.id} a={a} manage={d.can_manage} busy={busy} onAgain={() => setAdd({ code: a.platform_code })} onOff={() => setOff(a)} onSync={() => void run(() => api(`/connections/${a.id}/sync`, { method: "POST" }), "Pedimos los datos a la red. Pueden tardar unos minutos.")} />)}</div></section>;
                  })}
                  {free.length > 0 && (
                    <section className="cx-sec" aria-labelledby="cn-free"><h2 id="cn-free">Redes por conectar</h2>
                      <ul className="cn-free">{free.map((n) => <li key={n.platform}><Logo code={n.platform} size={26} /><div className="grow"><b>{nameOf(n.platform)}</b><small>{NET[n.platform]}</small></div>{d.can_manage ? <button className="btn small" onClick={() => setAdd({ code: n.platform })}><Icon name="plus" size={15} />Conectar<span className="sr-only"> {nameOf(n.platform)}</span></button> : <small>Sin conectar</small>}</li>)}</ul>
                    </section>
                  )}
                  {add && <ConnectModal brand={brand} brandName={brandName} networks={d.networks} demo={d.demo} first={add.code} connected={real.map((a) => a.platform_code)} onClose={() => setAdd(null)} />}
                </>
              );
            }}
          </Load>
        )}
      </Load>
      {off && <Confirm title={`Desconectar ${off.display_name}`} text={`Se borrará el permiso guardado de ${nameOf(off.platform_code)} y ya no se podrá publicar en esa cuenta hasta volver a conectarla. Las publicaciones y las métricas anteriores se conservan.`} action="Sí, desconectar" danger busy={busy} onClose={() => setOff(null)}
        onConfirm={async () => { if (await run(() => api(`/connections/${off.id}`, { method: "DELETE" }).then(q.reload), "Cuenta desconectada y permiso eliminado")) setOff(null); }} />}
      {link && <SendLink brand={brand} name={brandName} onClose={() => setLink(false)} />}
    </>
  );
}

function AccountCard({ a, manage, busy, onAgain, onOff, onSync }: { a: Account; manage: boolean; busy: boolean; onAgain: () => void; onOff: () => void; onSync: () => void }) {
  const [label, tone] = a.is_sample ? ["Cuenta de ejemplo", "neutral"] : STATE[a.state];
  const why = a.is_sample ? null : a.last_error ?? (a.missing.length ? `Falta el permiso para ${list(a.missing.map((m) => m.label.toLowerCase()))}.` : a.publish_blocker?.message);
  return (
    <article className="cn-acc">
      <header><Avatar name={a.display_name} picture={a.picture} code={a.platform_code} /><div className="grow"><h3>{a.display_name}</h3><small>{[nameOf(a.platform_code), a.handle].filter(Boolean).join(", ")}</small></div><span className={"pill " + tone}><span className="dot" />{label}</span></header>
      {why && (a.state !== "connected" || a.publish_blocker) && <p className="cn-why"><Icon name="alert" size={17} /><span>{why}</span></p>}
      {!a.is_sample && <dl>
        <div><dt>Conectada</dt><dd>{date(a.connected_at)}</dd></div>
        <div><dt>Vence</dt><dd>{a.token_expires_at ? date(a.token_expires_at) : "Sin vencimiento"}{a.auto_renews && a.token_expires_at && <small>Se renueva sola</small>}</dd></div>
        <div><dt>Última sincronización</dt><dd>{a.last_synced_at ? dateTime(a.last_synced_at) : "Aún no"}</dd></div>
      </dl>}
      {!a.is_sample && a.permissions.length > 0 && <details><summary>Permisos concedidos ({a.permissions.length})</summary><ul className="cx-list">{a.permissions.map((p) => <li key={p}><Icon name="check" size={16} />{p}</li>)}</ul></details>}
      {manage && <footer>
        {(a.is_sample || a.state !== "connected") && <button className="btn small primary" onClick={onAgain}>{a.is_sample ? "Conectar la real" : "Volver a conectar"}<span className="sr-only"> {a.display_name}</span></button>}
        {!a.is_sample && <button className="btn small" disabled={busy} onClick={onSync}><Icon name="refresh" size={14} />Sincronizar<span className="sr-only"> {a.display_name}</span></button>}
        <button className="btn small ghost" onClick={onOff}>{a.is_sample ? "Quitar" : "Desconectar"}<span className="sr-only"> {a.display_name}</span></button>
      </footer>}
    </article>
  );
}

function SendLink({ brand, name, onClose }: { brand: string; name: string; onClose: () => void }) {
  const [email, setEmail] = useState("");
  const [nets, setNets] = useState(["facebook", "instagram"]);
  const [sent, setSent] = useState<{ to: string; link: string } | null>(null);
  const toast = useToast();
  const [error, setError] = useState("");
  async function send(e: FormEvent) {
    e.preventDefault();
    setError("");
    if (nets.length === 0) { setError("Elige al menos una red."); return; }
    try { const r = await api<{ link: string }>(`/brands/${brand}/connection-requests`, { body: { email: email.trim(), platforms: nets } }); setSent({ to: email.trim(), link: r.link }); }
    catch (err) { setError(err instanceof ApiError ? (err.first("email") ?? err.message) : "Ocurrió un error."); }
  }
  return (
    <Modal title="Pedir al cliente que conecte" onClose={onClose}>
      {sent ? <><p className="notice" role="status">Enviamos el enlace a {sent.to}. Vence en 7 días.</p><Field label="También puedes copiarlo" id="cl-u"><div className="cn-copy"><input className="input" id="cl-u" readOnly value={sent.link} onFocus={(e) => e.target.select()} /><button className="btn" type="button" onClick={() => void navigator.clipboard.writeText(sent.link).then(() => toast("Enlace copiado"), () => toast("Cópialo a mano desde el campo", { bad: true }))}><Icon name="copy" size={16} />Copiar</button></div></Field><div className="actions"><button className="btn primary" onClick={onClose}>Listo</button></div></> : (
        <form onSubmit={send} noValidate>
          <p className="muted" style={{ marginTop: 0 }}>Tu cliente autoriza las cuentas de {name} desde un enlace seguro, sin compartir contraseñas ni tener usuario en Plannio.</p>
          <Field label="Correo del cliente" id="cl-m" error={error}><input className="input" id="cl-m" type="email" value={email} onChange={(e) => setEmail(e.target.value)} /></Field>
          <fieldset className="picks"><legend>Redes que debe autorizar</legend>{Object.keys(NET).map((c) => <label key={c}><input type="checkbox" checked={nets.includes(c)} onChange={(e) => setNets(e.target.checked ? [...nets, c] : nets.filter((x) => x !== c))} />{hasLogo(c) && <NetLogo code={c} size={18} />}{nameOf(c)}</label>)}</fieldset>
          <div className="actions"><button className="btn" type="button" onClick={onClose}>Cancelar</button><button className="btn primary" type="submit">Enviar enlace</button></div>
        </form>
      )}
    </Modal>
  );
}
