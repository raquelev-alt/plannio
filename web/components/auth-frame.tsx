import Link from "next/link";
import type { ReactNode } from "react";
import { AuthSide } from "./site/gen/auth";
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
        <p className="auth-legal">© {new Date().getFullYear()} Plannio · <Link href="/legal/privacidad">Privacidad</Link> · <Link href="/legal/terminos">Términos</Link></p>
      </div>
      <AuthSide />
    </main>
  );
}
