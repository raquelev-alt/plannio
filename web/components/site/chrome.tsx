import Link from "next/link";
import type { ReactNode } from "react";
import { LEGAL_DOCS, type Site } from "@/lib/site";
import { ChatWidget, CookieBanner, ExitPopup, Newsletter, PageView } from "./widgets";

const check = <svg className="ic" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5" /></svg>;
export const Check = () => check;

function wa(site: Site | null): string | null {
  const w = site?.content.whatsapp;
  // El botón de WhatsApp solo aparece con un número real configurado en la consola (decisión abierta: número oficial).
  if (!w?.activo || !w.numero || !/^\d{9,15}$/.test(w.numero)) return null;
  return `https://wa.me/${w.numero}?text=${encodeURIComponent(w.mensaje ?? "Hola, quiero información sobre Plannio")}`;
}

export function SiteNav({ site }: { site: Site | null }) {
  const promo = site?.content.promo;
  return (
    <>
      <a className="skip" href="#contenido">Saltar al contenido</a>
      {promo ? <div className="pub-promo"><span className="k-badge">Novedad</span>{promo} <Link href="/precios">Ver planes →</Link></div> : null}
      <header className="pub-nav">
        <Link className="auth-logo" href="/"><span className="lg-p" aria-hidden="true">P</span><span className="lg-t">Plannio<em>.pe</em></span></Link>
        <nav aria-label="Sitio">
          <Link href="/#pub-mod">Módulos</Link>
          <Link href="/#pub-how">Cómo funciona</Link>
          <Link href="/precios">Precios</Link>
          {site?.menu.filter((m) => m.in_menu).map((m) => <Link key={m.slug} href={"/p/" + m.slug}>{m.title}</Link>)}
          {site?.blog_url ? <a href={site.blog_url} target="_blank" rel="noopener">Blog</a> : null}
          <Link href="/#pub-faq">Preguntas</Link>
        </nav>
        <span className="grow" />
        <Link className="btn ghost" href="/ingresar">Ingresar</Link>
        <Link className="btn soft" href="/#pub-demo">Agenda una demo</Link>
        <Link className="btn primary" href="/precios">Ver planes</Link>
      </header>
    </>
  );
}

export function SiteFooter({ site }: { site: Site | null }) {
  const c = site?.company;
  const whatsapp = wa(site);
  return (
    <>
      <Newsletter />
      <footer className="pub-foot">
        <div className="pf-grid">
          <div>
            <Link className="auth-logo" href="/"><span className="lg-p" aria-hidden="true">P</span><span className="lg-t light">Plannio<em>.pe</em></span></Link>
            <p>La plataforma para agencias que gestionan redes sociales, anuncios y reportes de sus clientes. Hecha en Perú.</p>
            <Link className="lr-badge" href="/libro-de-reclamaciones">
              <svg className="ic" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20V2H6.5A2.5 2.5 0 0 0 4 4.5zM4 19.5A2.5 2.5 0 0 0 6.5 22H20v-5" /></svg>
              <span><b>Libro de Reclamaciones</b><small>Presenta tu reclamo o queja</small></span>
            </Link>
          </div>
          <div><b>Producto</b><Link href="/#pub-mod">Módulos</Link><Link href="/precios">Precios</Link><Link href="/comprar">Comprar</Link><Link href="/#pub-demo">Agendar demostración</Link><Link href="/ingresar">Ingresar</Link></div>
          <div><b>Recursos</b>{site?.blog_url ? <a href={site.blog_url} target="_blank" rel="noopener">Blog</a> : null}<Link href="/#pub-faq">Preguntas frecuentes</Link>{site?.menu.filter((m) => m.in_footer).map((m) => <Link key={m.slug} href={"/p/" + m.slug}>{m.title}</Link>)}</div>
          <div><b>Legal</b>{LEGAL_DOCS.map(([k, t]) => <Link key={k} href={"/legal/" + k}>{t}</Link>)}</div>
          <div>
            <b>Contacto</b>
            {c ? <><a href={"mailto:" + c.email_sales}>{c.email_sales}</a><a href={"mailto:" + c.email_support}>{c.email_support}</a></> : null}
            {whatsapp ? <a href={whatsapp} target="_blank" rel="noopener">WhatsApp comercial</a> : null}
            {c ? <><span className="k-mono">{c.legal_name}</span><span className="k-mono">RUC {c.ruc}</span>{c.address ? <span>{c.address}</span> : null}</> : null}
          </div>
        </div>
        <div className="pf-bot"><span className="k-mono">© {new Date().getFullYear()} Plannio</span><span className="grow" /><span className="k-mono">Precios en soles, no incluyen IGV</span></div>
      </footer>
      {whatsapp ? <a className="btn wa" href={whatsapp} target="_blank" rel="noopener" style={{ position: "fixed", right: 20, bottom: 20, zIndex: 30 }}>WhatsApp</a> : null}
      {site?.chatbot?.is_enabled ? <ChatWidget name={site.chatbot.name} greeting={site.chatbot.greeting} /> : null}
      {site?.exit_popup?.is_enabled ? <ExitPopup title={site.exit_popup.title} body={site.exit_popup.body} button={site.exit_popup.button_text} dismiss={site.exit_popup.dismiss_text} /> : null}
      <CookieBanner />
      <PageView />
    </>
  );
}

export function SitePage({ site, children }: { site: Site | null; children: ReactNode }) {
  return (
    <div className="pub s14">
      <SiteNav site={site} />
      <main id="contenido">{children}</main>
      <SiteFooter site={site} />
    </div>
  );
}
