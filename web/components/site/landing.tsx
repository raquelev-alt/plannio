// WEB-02 · Portada comercial. Los textos salen del prototipo v16; las piezas visuales son HTML propio con datos de ejemplo.
import Image from "next/image";
import Link from "next/link";
import { NetLogo } from "@/components/net-logo";
import { Icon } from "@/components/ui";
import { Check } from "./chrome";
import { HeroShow, Story } from "./showcase";

export function Hero() {
  return (
    <section className="lh">
      <div className="lh-txt">
        <h1>Todas las marcas de tu agencia, <span>en un solo lugar.</span></h1>
        <p>Planifica, publica, aprueba con tus clientes y entrega resultados con tu logo. Hecho en Perú para agencias que quieren crecer.</p>
        <div className="lh-cta"><Link className="btn primary lg" href="/precios">Ver planes y comprar</Link><Link className="btn lg" href="/#pub-demo">Agenda una demostración</Link></div>
        <ul>{["Precios en soles", "Factura electrónica con RUC", "Sin contratos de permanencia"].map((t) => <li key={t}><Check />{t}</li>)}</ul>
      </div>
      <HeroShow />
    </section>
  );
}

const NETS: [string, string][] = [["instagram", "Instagram"], ["facebook", "Facebook"], ["tiktok", "TikTok"], ["linkedin", "LinkedIn"], ["youtube", "YouTube"], ["google_business", "Google Business"]];
export function Networks() {
  return <section className="nets" aria-label="Redes compatibles"><p>Una publicación, seis redes</p><ul>{NETS.map(([c, n]) => <li key={c}><NetLogo code={c} size={26} />{n}</li>)}</ul></section>;
}

export function Month() {
  return (
    <section className="pub-sec" id="pub-feat">
      <div className="sec-h left"><h2>Así se mueve un mes de trabajo con Plannio</h2><p>Deja las hojas de cálculo, los grupos de WhatsApp y los reportes armados a mano.</p></div>
      <Story />
    </section>
  );
}

const STEPS: [string, string, string][] = [
  ["card", "Elige tu plan", "Compra en línea y recibe tu comprobante electrónico. Puedes cambiar de plan cuando crezcas."],
  ["plug", "Conecta las marcas", "Con un enlace seguro generado por Plannio, sin compartir contraseñas con practicantes o terceros."],
  ["send", "Publica, aprueba y reporta", "El cliente aprueba desde su celular y a fin de mes ve sus resultados con tu marca."],
];
const LOCAL: [string, string][] = [
  ["Pagas en soles", "Sin tipo de cambio ni comisiones por pagos en dólares."],
  ["Tus datos, separados", "Cada agencia ve solo su información; cada cliente, solo la suya."],
  ["Soporte en español", "Atención en horario de Lima."],
  ["Sin contraseñas compartidas", "Las redes se conectan con los permisos oficiales de cada plataforma."],
];
export function Start() {
  return (
    <section className="pub-sec alt" id="pub-how">
      <div className="sec-h left"><h2>Empieza a trabajar en una tarde</h2><p>Sin pausar las operaciones que ya tienes en curso.</p></div>
      <ol className="starts">{STEPS.map(([i, t, p], n) => <li key={t}><span><Icon name={i} size={22} /></span><h3>{n + 1}. {t}</h3><p>{p}</p></li>)}</ol>
      <div className="local"><h3>Pensado para cómo trabajan las agencias peruanas</h3><dl>{LOCAL.map(([t, p]) => <div key={t}><dt>{t}</dt><dd>{p}</dd></div>)}</dl></div>
    </section>
  );
}

export function CtaBand() {
  const arts = ["brunch", "dental", "curso", "moda", "obra", "depa", "cafe", "verano"];
  return (
    <section className="band">
      <div className="band-art" aria-hidden="true">{[0, 1].map((r) => <div key={r}>{[...arts, ...arts].map((a, i) => <Image key={i} src={`/sitio/${r ? arts[(i + 3) % 8] : a}.webp`} alt="" width={150} height={150} />)}</div>)}</div>
      <div className="band-txt"><h2>Tu agencia, ordenada desde este mes</h2><p>Sin plazos forzosos y con factura electrónica.</p><div className="lh-cta"><Link className="btn lg white" href="/precios">Ver planes</Link><Link className="btn lg ghost-w" href="/#pub-demo">Agendar demostración</Link></div></div>
    </section>
  );
}
