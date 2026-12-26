"use client";
// WEB-02 · Demostración animada de la portada: una publicación se reprograma, el cliente la aprueba y se publica.
// Es una ilustración con marcas y cifras de ejemplo (así se rotula). Se puede pausar y respeta «reducir movimiento».
import Image from "next/image";
import { useEffect, useRef, useState, type CSSProperties } from "react";
import { NetLogo } from "@/components/net-logo";
import { Icon } from "@/components/ui";

type St = "draft" | "wait" | "ok" | "pub";
const STATE: Record<St, string> = { draft: "Borrador", wait: "Por aprobar", ok: "Aprobada", pub: "Publicada" };
/** Cada paso de la historia y cuánto dura en pantalla. */
const TIMES = [1500, 900, 1500, 1500, 1300, 1900, 3600];
const LAST = TIMES.length - 1;
const CARDS: { art: string; title: string; brand: string; hour: string; col: number; row: number; st: St; net: string }[] = [
  { art: "curso", title: "Simulacro gratis", brand: "Academia Nova", hour: "09:00", col: 0, row: 0, st: "pub", net: "facebook" },
  { art: "dental", title: "Sonríe sin miedo", brand: "Clínica Sonríe", hour: "12:30", col: 1, row: 0, st: "pub", net: "instagram" },
  { art: "verano", title: "Verano 2x1", brand: "Café Tunki", hour: "18:00", col: 2, row: 0, st: "ok", net: "tiktok" },
  { art: "moda", title: "Nueva colección", brand: "Lana & Sol", hour: "20:00", col: 3, row: 0, st: "ok", net: "instagram" },
  { art: "cafe", title: "Café de Quillabamba", brand: "Café Tunki", hour: "10:00", col: 1, row: 1, st: "ok", net: "facebook" },
  { art: "obra", title: "Repara en casa", brand: "El Maestro", hour: "17:00", col: 4, row: 0, st: "wait", net: "youtube" },
  { art: "depa", title: "Vive frente al parque", brand: "Pachacámac", hour: "13:00", col: 3, row: 1, st: "draft", net: "linkedin" },
  { art: "cafe", title: "Cata de los viernes", brand: "Café Tunki", hour: "19:00", col: 0, row: 2, st: "ok", net: "instagram" },
  { art: "dental", title: "Mitos del flúor", brand: "Clínica Sonríe", hour: "11:00", col: 2, row: 2, st: "wait", net: "tiktok" },
  { art: "curso", title: "Plan de estudio", brand: "Academia Nova", hour: "16:00", col: 4, row: 1, st: "draft", net: "linkedin" },
];

function Card({ c, st, style, className = "" }: { c: Omit<(typeof CARDS)[number], "col" | "row" | "st">; st: St; style?: CSSProperties; className?: string }) {
  return (
    <div className={`sc-card st-${st} ${className}`} style={style}>
      <Image src={`/sitio/${c.art}.webp`} alt="" width={96} height={96} />
      <b>{c.hour}</b><span className="sc-st"><i />{STATE[st]}</span>
      <strong>{c.title}</strong><small>{c.brand}</small><NetLogo code={c.net} size={15} />
    </div>
  );
}

/** Contador que sube hasta el valor final cuando la publicación sale. */
function useCount(from: number, to: number, on: boolean) {
  const [v, setV] = useState(from);
  useEffect(() => {
    if (!on) { setV(from); return; }
    let raf = 0; const t0 = performance.now();
    const tick = (t: number) => { const k = Math.min(1, (t - t0) / 1400); setV(Math.round(from + (to - from) * (1 - (1 - k) ** 3))); if (k < 1) raf = requestAnimationFrame(tick); };
    raf = requestAnimationFrame(tick);
    return () => cancelAnimationFrame(raf);
  }, [on, from, to]);
  return v;
}

export function HeroShow() {
  const [step, setStep] = useState(LAST);
  const [paused, setPaused] = useState(false);
  const [seen, setSeen] = useState(true);
  const box = useRef<HTMLDivElement>(null);
  const still = useRef(false);
  useEffect(() => {
    still.current = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (still.current) { setPaused(true); return; }
    setStep(0);
    const io = new IntersectionObserver(([e]) => setSeen(e!.isIntersecting), { threshold: 0.15 });
    io.observe(box.current!);
    return () => io.disconnect();
  }, []);
  useEffect(() => {
    if (paused || !seen) return;
    const t = setTimeout(() => setStep((s) => (s + 1) % TIMES.length), TIMES[step]);
    return () => clearTimeout(t);
  }, [step, paused, seen]);

  const st: St = step >= 6 ? "pub" : step >= 5 ? "ok" : "wait";
  const reach = useCount(18240, 24810, step >= 6);
  const main = { art: "brunch", title: "Brunch del sábado", brand: "Café Tunki", hour: step >= 2 ? "10:00" : "18:00", net: "instagram" };
  const note = step >= 6 ? "Publicada en Instagram" : step >= 5 ? "Tu cliente la aprobó" : step >= 3 ? "Reprogramada para el sábado, 10:00" : "";
  return (
    <div className="show" ref={box} data-step={step}>
      <div className="show-tilt" aria-hidden="true">
        <div className="show-win">
          <div className="sw-side"><span className="sw-logo"><Icon name="spark" size={15} /></span>{["grid", "cal", "image", "inbox", "chart", "plug"].map((i) => <i key={i} className={i === "cal" ? "on" : ""}><Icon name={i} size={16} /></i>)}</div>
          <div className="sw-main">
            <div className="sw-top"><b>Calendario</b><span className="sw-seg"><i>Mes</i><i className="on">Semana</i><i>Día</i></span><span className="sw-new"><Icon name="plus" size={14} />Nueva publicación</span></div>
            <div className="sw-days">{["Jue 7", "Vie 8", "Sáb 9", "Dom 10", "Lun 11"].map((d) => <span key={d}>{d}</span>)}</div>
            <div className="sw-grid">
              <span className="sw-slot" />
              {CARDS.map((c) => <Card key={c.title} c={c} st={c.st} style={{ "--c": c.col, "--r": c.row } as CSSProperties} />)}
              <Card c={main} st={st} className="hot" />
              <svg className="sw-cur" width="26" height="28" viewBox="0 0 26 28"><path d="M3 2l19 11-8.6 2.2L9 23.5z" fill="#0F172A" stroke="#fff" strokeWidth="2" strokeLinejoin="round" /></svg>
            </div>
          </div>
        </div>
      </div>
      <div className="show-ph" aria-hidden="true">
        <div className="sp-h"><span>CT</span><b>Café Tunki<small>Portal del cliente</small></b></div>
        <Image src="/sitio/brunch.webp" alt="" width={200} height={200} />
        <p>Este sábado, brunch con pan de masa madre.</p>
        <div className="sp-btn"><i>Pedir cambios</i><i className="ok">{step >= 5 ? <><Icon name="check" size={14} />Aprobada</> : "Aprobar"}</i></div>
      </div>
      <div className="show-kpi" aria-hidden="true"><small>Personas alcanzadas</small><b>{reach.toLocaleString("es-PE")}</b><svg viewBox="0 0 150 44" width="150" height="44"><path className="ar" d="M2 38 20 33 38 35 56 26 74 29 92 18 110 20 128 9 148 4V44H2Z" /><path className="ln" pathLength="1" d="M2 38 20 33 38 35 56 26 74 29 92 18 110 20 128 9 148 4" /></svg></div>
      <div className={"show-note" + (note ? " on" : "")} aria-hidden="true"><span><Icon name="check" size={14} /></span>{note}</div>
      <p className="show-foot"><span>Marcas y cifras de ejemplo</span><button type="button" onClick={() => setPaused((p) => !p)}><Icon name={paused ? "play" : "pause"} size={14} />{paused ? "Ver animación" : "Pausar animación"}</button></p>
    </div>
  );
}

const STORY: { id: string; title: string; text: string; points: string[] }[] = [
  { id: "plan", title: "Llena el mes en una sentada", text: "Todas tus marcas en el mismo calendario. Arrastra para cambiar de día, importa un archivo CSV y mira las fechas comerciales del Perú antes de que se te pasen.", points: ["Vistas de mes, semana, día y lista", "Mejores horas para publicar por marca"] },
  { id: "make", title: "Escribe una vez, adapta para seis redes", text: "Sube el diseño, escribe el texto base y ajusta lo que cambia en cada red. La vista previa te muestra cómo quedará antes de publicar.", points: ["Avisos cuando un texto o formato no cumple", "Ayuda de la IA para adaptar los textos"] },
  { id: "ok", title: "Tu cliente aprueba desde el celular", text: "Entra a un portal con el logo de tu agencia, revisa la pieza y aprueba o pide un cambio. Queda registrado quién lo hizo y cuándo.", points: ["Sin grupos de WhatsApp ni correos perdidos", "Cada cliente ve solo sus marcas"] },
  { id: "see", title: "Cierra el mes con resultados claros", text: "Alcance, interacciones y clics de cada marca en un solo tablero, y un análisis en español que explica qué funcionó y qué conviene cambiar.", points: ["Compara con el periodo anterior", "Reporte listo para imprimir o guardar en PDF"] },
];

function Scene({ id }: { id: string }) {
  if (id === "plan") {
    const on: Record<number, string> = { 1: "curso", 3: "cafe", 5: "brunch", 8: "dental", 10: "moda", 12: "verano", 15: "depa", 17: "obra", 19: "cafe", 22: "curso", 24: "dental", 26: "brunch" };
    return <div className="sn-cal"><div className="sn-h"><b>Febrero</b><span>12 publicaciones</span></div><div className="sn-days">{Array.from({ length: 28 }, (_, i) => <span key={i} className={i === 13 ? "hol" : ""}>{on[i] ? <Image src={`/sitio/${on[i]}.webp`} alt="" width={72} height={72} style={{ animationDelay: `${i * 28}ms` }} /> : null}<em>{i + 1}</em>{i === 13 ? <small>San Valentín</small> : null}</span>)}</div></div>;
  }
  if (id === "make") {
    return (
      <div className="sn-make">
        <div className="sn-src"><Image src="/sitio/moda.webp" alt="" width={120} height={120} /><p>Llegó la colección de verano. Pruébatela este fin de semana en nuestra tienda.</p></div>
        <div className="sn-nets">{([["instagram", "Lana & Sol", "Llegó el verano. ¿Con cuál te quedas?"], ["tiktok", "@lanaysol", "3 formas de usar el polo de la temporada"], ["linkedin", "Lana & Sol", "Presentamos la colección hecha por 40 artesanas."]] as const).map(([n, w, t], i) => <div key={n} style={{ animationDelay: `${i * 130}ms` }}><span><NetLogo code={n} size={18} />{w}</span><Image src="/sitio/moda.webp" alt="" width={160} height={160} /><p>{t}</p></div>)}</div>
      </div>
    );
  }
  if (id === "ok") {
    return (
      <div className="sn-ok">
        <div className="sn-phone"><div className="sp-h"><span>AG</span><b>Tu agencia<small>3 piezas por revisar</small></b></div><Image src="/sitio/dental.webp" alt="" width={240} height={240} /><p>Tu primera limpieza incluye evaluación completa.</p><div className="sp-btn"><i>Pedir cambios</i><i className="ok">Aprobar</i></div></div>
        <ul>{([["Rosa pidió un cambio", "«El precio va con IGV»", "wait"], ["Diego subió la versión 2", "Precio corregido", "draft"], ["Rosa aprobó la pieza", "Sale el viernes a las 12:30", "ok"]] as const).map(([a, b, s], i) => <li key={a} className={"st-" + s} style={{ animationDelay: `${200 + i * 260}ms` }}><i /><b>{a}</b><small>{b}</small></li>)}</ul>
      </div>
    );
  }
  return (
    <div className="sn-rep">
      <div className="sn-h"><b>Reporte de enero</b><span>Clínica Sonríe</span></div>
      <div className="sn-k">{([["Alcance", "48,320", "+12 %"], ["Interacciones", "3,914", "+8 %"], ["Clics", "1,206", "+5 %"]] as const).map(([k, v, d]) => <div key={k}><small>{k}</small><b>{v}</b><em>{d}</em></div>)}</div>
      <div className="sn-bars">{[34, 48, 41, 60, 52, 72, 66, 80, 74, 92].map((h, i) => <i key={i} style={{ height: `${h}%`, animationDelay: `${i * 50}ms` }} />)}</div>
      <p><Icon name="spark" size={16} />Los videos cortos del viernes lograron el mayor alcance del mes. Conviene programar dos más.</p>
    </div>
  );
}

/** Recorrido por el mes: el texto avanza y la escena de al lado cambia con él. En el celular cada paso lleva su escena. */
export function Story() {
  const [on, setOn] = useState(0);
  const list = useRef<HTMLOListElement>(null);
  useEffect(() => {
    const io = new IntersectionObserver((es) => es.forEach((e) => e.isIntersecting && setOn(Number((e.target as HTMLElement).dataset.i))), { rootMargin: "-45% 0px -45% 0px" });
    list.current!.querySelectorAll("li[data-i]").forEach((li) => io.observe(li));
    return () => io.disconnect();
  }, []);
  return (
    <div className="story">
      <ol ref={list}>
        {STORY.map((s, i) => (
          <li key={s.id} data-i={i} className={on === i ? "on" : ""}>
            <h3>{s.title}</h3><p>{s.text}</p>
            <ul>{s.points.map((p) => <li key={p}><Icon name="check" size={17} />{p}</li>)}</ul>
            <div className="scene in" aria-hidden="true"><Scene id={s.id} /></div>
          </li>
        ))}
      </ol>
      <div className="scene-pin" aria-hidden="true"><div className={"scene s-" + STORY[on]!.id} key={on}><Scene id={STORY[on]!.id} /></div></div>
    </div>
  );
}
