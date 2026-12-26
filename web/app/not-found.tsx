import Link from "next/link";

export default function NotFound() {
  return (
    <main className="err-page">
      <span className="err-code num">404</span>
      <h1>No encontramos esta página</h1>
      <p className="muted">Puede que el enlace esté mal escrito o que la página ya no exista.</p>
      <div className="actions" style={{ justifyContent: "center" }}><Link className="btn primary" href="/">Ir al inicio</Link></div>
    </main>
  );
}
