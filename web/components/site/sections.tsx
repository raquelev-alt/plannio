import Link from "next/link";
import { num } from "@/lib/format";
import { PLAN_COPY, type Plan, type Site } from "@/lib/site";
import { Check } from "./chrome";

// WEB-11 · Planes. Precios, marcas y usuarios salen de la base (tabla plans); nada está escrito a mano aquí.
export function Plans({ plans, heading = true }: { plans: Plan[]; heading?: boolean }) {
  if (plans.length === 0) return null;
  const extra = plans[0]!.extra_brand_price;
  return (
    <section className={"pub-sec" + (heading ? " alt" : "")} id="pub-planes">
      {heading && <div className="sec-h"><h2>Un plan para cada tamaño de agencia</h2><p>Precios claros en soles y sin contratos de permanencia.</p></div>}
      <div className="pp-cards">
        {plans.map((p) => {
          const copy = PLAN_COPY[p.code];
          return (
            <article key={p.code} className={"pp" + (p.is_featured ? " feat" : "")}>
              {p.is_featured && <em className="pp-tag">Destacado</em>}
              <div className="pp-h"><h3>{p.name}</h3>{copy && <span className="k-chip">{copy.chip}</span>}</div>
              {copy && <p className="pp-for">{copy.para}</p>}
              <div className="pp-price"><span className="cur">S/</span><span className="num">{num(p.price_monthly)}</span><span className="per">/mes</span></div>
              <p className="pp-bill">Facturado cada mes · sin permanencia</p>
              <ul>
                <li><Check /><span><b>{p.included_brands} marcas</b> incluidas</span></li>
                <li><Check />{p.max_users === null ? "Usuarios ilimitados" : `${p.max_users} usuarios`}</li>
                <li><Check />{p.ai_analyses_per_brand} análisis con IA por marca al mes</li>
                {copy?.ventajas.map((v) => <li key={v}><Check />{v}</li>)}
              </ul>
              <Link className={"btn block " + (p.is_featured ? "primary" : "soft")} href={"/comprar?plan=" + p.code}>Comprar {p.name}</Link>
            </article>
          );
        })}
      </div>
      <p className="pp-note bar">Marca adicional: S/ {num(extra)} al mes en cualquier plan. Precios en soles, no incluyen IGV.</p>
      {heading && <p className="pp-note"><Link href="/precios">Comparar todos los planes en detalle</Link></p>}
    </section>
  );
}

export function Compare({ plans }: { plans: Plan[] }) {
  const yes = <span className="yes" role="img" aria-label="Sí"><Check /></span>;
  const no = <span className="no" role="img" aria-label="No">—</span>;
  const rows: [string, (p: Plan) => React.ReactNode][] = [
    ["Precio mensual", (p) => <b className="num">S/ {num(p.price_monthly)}</b>],
    ["Marcas incluidas", (p) => <b className="num">{p.included_brands}</b>],
    ["Usuarios del equipo", (p) => <b className="num">{p.max_users ?? "Ilimitados"}</b>],
    ["Marca adicional (al mes)", (p) => <b className="num">S/ {num(p.extra_brand_price)}</b>],
    ["Análisis con IA por marca al mes", (p) => <b className="num">{p.ai_analyses_per_brand}</b>],
    ["Portal del cliente y aprobaciones", () => yes],
    ["Marca blanca con dominio propio", (p) => (p.includes_white_label ? yes : no)],
    ["Operación de anuncios (etapa 2)", (p) => (p.includes_ads_operation ? yes : no)],
  ];
  return (
    <div className="cmp">
      <h3>Compara los planes</h3>
      <div className="table-wrap" tabIndex={0} role="region" aria-label="Comparación de planes">
        <table>
          <thead><tr><th>Incluye</th>{plans.map((p) => <th className="c" key={p.code}>{p.name}</th>)}</tr></thead>
          <tbody>{rows.map(([label, cell]) => <tr key={label}><td>{label}</td>{plans.map((p) => <td className="c" key={p.code}>{cell(p)}</td>)}</tr>)}</tbody>
        </table>
      </div>
      <p className="fhint">Los límites de competidores, hashtags, preguntas a la IA y almacenamiento por plan aún no están definidos por la empresa; se publicarán aquí cuando se aprueben.</p>
    </div>
  );
}

export function Faq({ faq }: { faq: NonNullable<Site["content"]["faq"]> }) {
  if (faq.length === 0) return null;
  return (
    <section className="pub-sec" id="pub-faq">
      <div className="sec-h"><span className="k-chip">FAQ</span><h2>Preguntas frecuentes</h2></div>
      <div className="faq">{faq.map((q, i) => <details key={q.pregunta} open={i === 0}><summary>{q.pregunta}</summary><p>{q.respuesta}</p></details>)}</div>
    </section>
  );
}

// WEB-07 · Testimonios: solo los reales y autorizados que cargue la empresa. Sin ellos, la sección no existe.
export function Testimonials({ items }: { items: NonNullable<Site["content"]["testimonials"]> }) {
  const ok = items.filter((t) => t.autorizado);
  if (ok.length === 0) return null;
  return (
    <section className="pub-sec alt" id="pub-testi">
      <div className="sec-h"><h2>Lo que dicen las agencias</h2></div>
      <div className="grid cols-3">{ok.map((t) => <figure className="panel" key={t.nombre}><blockquote style={{ margin: 0 }}>«{t.texto}»</blockquote><figcaption style={{ marginTop: 12 }}><b>{t.nombre}</b>{t.cargo ? <><br /><small className="muted">{t.cargo}</small></> : null}</figcaption></figure>)}</div>
    </section>
  );
}

// WEB-04 · Videos de presentación: se muestran cuando la empresa carga las direcciones reales en la consola.
export function Videos({ items }: { items: NonNullable<Site["content"]["videos"]> }) {
  const ok = items.filter((v) => /^https:\/\/(www\.)?(youtube\.com|youtu\.be|vimeo\.com)\//.test(v.url));
  if (ok.length === 0) return null;
  return (
    <section className="pub-sec" id="pub-videos">
      <div className="sec-h left"><span className="k-chip">Videos</span><h2>Mira cómo trabaja una agencia con Plannio</h2><p>Videos cortos para conocer el producto antes de comprar.</p></div>
      <div className="grid cols-3">{ok.map((v) => <a className="panel" key={v.url} href={v.url} target="_blank" rel="noopener"><b>{v.titulo}</b>{v.descripcion ? <p className="muted" style={{ margin: "4px 0 0" }}>{v.descripcion}</p> : null}{v.duracion ? <small className="k-mono">{v.duracion}</small> : null}</a>)}</div>
    </section>
  );
}

// WEB-08 · Otros productos de la empresa (solo si la empresa los cargó).
export function Products({ items }: { items: NonNullable<Site["content"]["products"]> }) {
  const ok = items.filter((p) => /^https:\/\//.test(p.url) && !p.nombre.includes("["));
  if (ok.length === 0) return null;
  return (
    <section className="pub-sec alt" id="pub-prod">
      <div className="sec-h"><h2>Otros productos de Grupo de Soluciones Creativas</h2></div>
      <div className="grid cols-3">{ok.map((p) => <a className="panel" key={p.url} href={p.url} target="_blank" rel="noopener"><b>{p.nombre}</b><p className="muted" style={{ margin: "4px 0 0" }}>{p.descripcion}</p></a>)}</div>
    </section>
  );
}
