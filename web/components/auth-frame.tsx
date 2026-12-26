import Link from "next/link";
import type { ReactNode } from "react";
import { Icon } from "./ui";

export function AuthFrame({ title, text, children }: { title: string; text?: string; children: ReactNode }) {
  return (
    <main className="auth">
      <div className="auth-form">
        <Link className="auth-logo" href="/" aria-label="Plannio, inicio"><span className="logo-mark" aria-hidden="true"><Icon name="spark" /></span><b>Plannio</b></Link>
        <div className="auth-box">
          <h1>{title}</h1>
          {text && <p className="muted">{text}</p>}
          {children}
        </div>
        <p className="auth-legal">© {new Date().getFullYear()} Plannio <Link href="/legal/privacidad">Privacidad</Link> <Link href="/legal/terminos">Términos</Link></p>
      </div>
      <AuthSide />
    </main>
  );
}

const COLUMNS = [["brunch", "dental", "obra"], ["verano", "curso", "cafe"], ["depa", "moda", "brunch"]];
const POINTS: [string, string][] = [["cal", "Planifica y publica en seis redes"], ["check", "Tus clientes aprueban desde su portal"], ["chart", "Resultados claros, listos para compartir"]];

/** Panel lateral: los mismos diseños de la portada, en columnas que se mueven despacio. */
function AuthSide() {
  return (
    <div className="auth-side">
      <div className="as-art" aria-hidden="true">{COLUMNS.map((c, i) => (
        // eslint-disable-next-line @next/next/no-img-element -- ilustraciones locales ya optimizadas
        <div key={i}>{[...c, ...c].map((n, j) => <img key={j} src={`/sitio/${n}.webp`} alt="" width={260} height={260} />)}</div>
      ))}</div>
      <div className="as-pitch"><h2>Todas tus marcas, un solo lugar.</h2><ul>{POINTS.map(([ic, t]) => <li key={t}><Icon name={ic} size={19} />{t}</li>)}</ul></div>
    </div>
  );
}
