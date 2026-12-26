"use client";

import { useState, type ReactNode } from "react";
import { Icon, Plat } from "@/components/ui";
import { dayLabel } from "@/lib/calendar";
import { PLATFORM, initials } from "@/lib/format";
import { CTAS, PRIVACY, textFor, whenFor, type Account, type Draft, type Media } from "./model";

const DOMAIN: Record<string, string> = { facebook: "facebook.com", instagram: "instagram.com", linkedin: "linkedin.com", tiktok: "tiktok.com", youtube: "youtube.com", google_business: "google.com/maps" };
// PUB-02 · Dónde corta el texto cada red, en el celular y en la computadora.
const CUT = { mobile: { instagram: 125, facebook: 180, linkedin: 140, tiktok: 80, youtube: 100, google_business: 200 }, desktop: { instagram: 600, facebook: 480, linkedin: 210, tiktok: 150, youtube: 100, google_business: 300 } } as Record<"mobile" | "desktop", Record<string, number>>;
const VERTICAL = ["reel", "story", "tiktok_video", "yt_short"];

function Cut({ text, at }: { text: string; at: number }) {
  const chars = [...text];
  return chars.length > at ? <>{chars.slice(0, at).join("").trimEnd()}<span className="faint">… más</span></> : <>{text}</>;
}

function Art({ media, ratio, color, style }: { media: Media[]; ratio: string; color: string; style?: React.CSSProperties }) {
  const [i, setI] = useState(0);
  const m = media[Math.min(i, media.length - 1)];
  return (
    <div className="ph-media" style={{ aspectRatio: ratio, background: m ? "#0F172A" : color, ...style }}>
      {/* eslint-disable-next-line @next/next/no-img-element -- archivo privado servido por la API con la sesión */}
      {!m ? <span className="ph-none">Sin diseño todavía</span> : m.kind === "video" ? <video key={m.id} src={`/api/media/${m.id}/file`} controls preload="metadata" aria-label={m.name} /> : <img src={`/api/media/${m.id}/file`} alt={m.name} />}
      {media.length > 1 && <span className="ph-dots" role="group" aria-label="Archivos">{media.map((x, n) => <button type="button" key={x.id} aria-label={`Ver archivo ${n + 1} de ${media.length}`} aria-pressed={n === i} onClick={() => setI(n)} />)}</span>}
    </div>
  );
}

export function Preview({ d, account, format, brand, device }: { d: Draft; account: Account; format: { format: string; name: string }; brand: { name: string; color: string | null }; device: "mobile" | "desktop" }) {
  const net = account.platform_code, text = textFor(d, account.id) || "Escribe el texto de la publicación…", cut = CUT[device][net] ?? 200, color = brand.color ?? "#3B5BFD";
  const vertical = VERTICAL.includes(format.format), ratio = vertical ? "9/14" : net === "youtube" ? "16/9" : "1/1", name = PLATFORM[net]?.[2] ?? net;
  const media = ["carousel", "li_carousel", "feed", "li_post"].includes(format.format) ? d.media : d.media.slice(0, 1);
  const w = whenFor(d, account.id);
  const head = <div className="ph-head"><span className="ph-av" style={{ background: color }} aria-hidden="true">{initials(brand.name)}</span><div style={{ minWidth: 0 }}><b>{brand.name}</b><small>{name} · {format.name}</small></div></div>;
  const art = (r = ratio, style?: React.CSSProperties) => <Art media={media} ratio={r} color={color} style={style} />;
  const body = (pre?: ReactNode) => <div className="ph-text">{pre}<Cut text={text} at={cut} /></div>;
  const ig = net === "instagram" ? <b>{(account.handle ?? brand.name.toLowerCase().replace(/\s+/g, "")).replace(/^@/, "")} </b> : undefined;
  const first = d.first && !["tiktok", "google_business"].includes(net) ? <div className="ph-text faint" style={{ paddingTop: 0 }}>Primer comentario: {d.first}</div> : null;
  const yt = <div className="ph-text"><b>{[...text.split("\n")[0]!].slice(0, 100).join("")}</b>{"\n"}<span className="faint">{brand.name}</span></div>;
  const cta = net === "google_business" && d.cta ? <span className="ph-cta">{CTAS.find((c) => c[0] === d.cta)?.[1]}</span> : null;
  const seen = net === "tiktok" && d.tiktok.privacy_level ? <div className="ph-text faint" style={{ paddingTop: 0 }}>Visible para: {PRIVACY.find((p) => p[0] === d.tiktok.privacy_level)?.[2]}</div> : null;
  const tag = d.ai ? <div className="ph-text faint" style={{ paddingTop: 0 }}>Etiqueta: contenido generado con IA</div> : null;

  let inner: ReactNode;
  if (device === "mobile") {
    inner = net === "google_business" ? <>{head}{art()}{body(<><b>{format.name}</b>{"\n"}</>)}{cta}</> : net === "linkedin" ? <>{head}{body()}{art()}{first}</> : net === "youtube" ? <>{art()}{yt}</> : <>{head}{art()}{body(ig)}{first}{seen}</>;
    inner = <div className="phone"><div className="ph-status" aria-hidden="true"><span>9:41</span><span>{name}</span><span>100%</span></div>{inner}{tag}</div>;
  } else {
    inner = net === "instagram" ? <div className="desk-ig">{art(vertical ? "9/14" : "1/1")}<div style={{ minWidth: 0 }}>{head}{body(ig)}{first}</div></div>
      : net === "tiktok" ? <div className="desk-tt">{art("9/16")}<div style={{ minWidth: 0 }}>{head}{body()}{seen}</div></div>
        : net === "youtube" ? <div className="desk-card wide">{format.format === "yt_short" ? art("9/16", { maxWidth: 220, margin: "0 auto" }) : art("16/9")}{yt}</div>
          : net === "google_business" ? <div className="desk-card"><div className="ph-head"><b>{brand.name}</b></div><div className="ph-text" style={{ paddingTop: 0 }}><span className="faint">Actualizaciones · {format.name}</span></div>{art("16/9")}{body()}{cta}</div>
            : <div className="desk-card">{head}{body()}{art()}{first}</div>;
    inner = <div className="desk"><div className="desk-bar" aria-hidden="true"><i /><i /><i /><span>{DOMAIN[net]}</span></div><div className="desk-body">{inner}{tag}</div></div>;
  }
  return (
    <>
      {inner}
      <p className="ph-foot">{d.mode === "now" ? "Se publica ahora" : w.date ? `${dayLabel(w.date)}, ${w.time}` : "Borrador sin fecha"}{d.repeat && d.mode === "schedule" && ` · se repite ${d.repeat === "weekly" ? "cada semana" : "cada mes"}`} · el texto se corta en {cut} caracteres en {device === "mobile" ? "móvil" : "escritorio"}</p>
    </>
  );
}

/** Todas las redes apiladas, o una sola. Se elige celular o computadora. */
export function PreviewPanel({ d, accounts, formats, brand, current, onCurrent, label }: { d: Draft; accounts: Account[]; formats: (a: Account) => { format: string; name: string }[]; brand: { name: string; color: string | null }; current: string; onCurrent: (id: string) => void; label: (a: Account) => string }) {
  const [device, setDevice] = useState<"mobile" | "desktop">("mobile");
  const shown = accounts.some((x) => x.id === current) ? accounts.filter((x) => x.id === current) : accounts;
  return (
    <section className="pv" aria-label="Vista previa">
      <header>
        <h2>Vista previa</h2>
        <div className="seg" role="group" aria-label="Dispositivo"><button type="button" aria-pressed={device === "mobile"} onClick={() => setDevice("mobile")}><Icon name="phone" size={16} />Móvil</button><button type="button" aria-pressed={device === "desktop"} onClick={() => setDevice("desktop")}><Icon name="screen" size={16} />Escritorio</button></div>
      </header>
      {accounts.length === 0 ? <p className="pv-none">Elige al menos una red para ver cómo quedará.</p> : (
        <>
          {accounts.length > 1 && <div className="pv-nets" role="group" aria-label="Red de la vista previa"><button type="button" aria-pressed={shown.length > 1} onClick={() => onCurrent("")}>Todas</button>{accounts.map((x) => <button type="button" key={x.id} aria-pressed={shown.length === 1 && x.id === shown[0]!.id} onClick={() => onCurrent(x.id)} title={label(x)}><Plat code={x.platform_code} /></button>)}</div>}
          <div className="pv-list">
            {shown.map((a) => {
              const f = formats(a).find((x) => x.format === d.formats[a.id]) ?? formats(a)[0]!;
              return <article key={a.id + device}><h3><Plat code={a.platform_code} /><span>{label(a)}</span><small>{f.name}</small></h3><Preview d={d} account={a} format={f} brand={brand} device={device} /></article>;
            })}
          </div>
          <p className="pv-foot">Las vistas previas son aproximadas: cada red puede mostrar pequeñas diferencias.</p>
        </>
      )}
    </section>
  );
}
