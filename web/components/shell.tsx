"use client";

import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useRef, useState, type ReactNode } from "react";
import { api } from "@/lib/api";
import { dateTime, initials } from "@/lib/format";
import { useSession } from "./session";
import { DemoFlag, Icon, Modal, useApi } from "./ui";

export type NavItem = { label: string; href: string; icon: string; show?: boolean; count?: number; pending?: boolean };
export type NavGroup = { label: string; items: NavItem[] };

function Logo({ sub }: { sub: string }) {
  return (
    <div className="logo">
      <div className="logo-mark" aria-hidden="true"><Icon name="spark" /></div>
      <div><b>Plannio</b><small id="logo-sub">{sub}</small></div>
    </div>
  );
}

function Bell() {
  const q = useApi<{ data: { id: string; title: string; body: string | null; link: string | null; read_at: string | null; created_at: string }[]; unread: number }>("/notifications");
  const [open, setOpen] = useState(false);
  const unread = q.data?.unread ?? 0;
  return (
    <>
      <button className="iconbtn bell" aria-label={unread ? `Notificaciones: ${unread} sin leer` : "Notificaciones"} aria-haspopup="dialog" onClick={() => setOpen(true)}>
        <Icon name="bell" />{unread > 0 && <i />}
      </button>
      {open && (
        <Modal title="Notificaciones" onClose={() => { setOpen(false); void api("/notifications/read", { method: "POST", body: {} }).then(q.reload).catch(() => {}); }}>
          {(q.data?.data.length ?? 0) === 0 ? <p className="muted">No tienes avisos por ahora.</p> : (
            <div>
              {q.data!.data.map((n) => (
                <div className="alert" key={n.id}>
                  <span className="bar" style={{ background: n.read_at ? "#E2E8F0" : "#3B5BFD" }} />
                  <div><p><b>{n.title}</b>{n.body ? `: ${n.body}` : ""}</p><small>{dateTime(n.created_at)}{n.link && <> · <Link href={n.link} onClick={() => setOpen(false)}>Abrir</Link></>}</small></div>
                </div>
              ))}
            </div>
          )}
        </Modal>
      )}
    </>
  );
}

function Search() {
  const [q, setQ] = useState("");
  const [res, setRes] = useState<{ brands: { id: string; name: string }[]; content: { id: string; title: string; brand_name: string }[] } | null>(null);
  const router = useRouter();
  useEffect(() => {
    if (q.trim().length < 2) { setRes(null); return; }
    const t = setTimeout(() => { api<typeof res>("/search?q=" + encodeURIComponent(q.trim())).then(setRes).catch(() => setRes(null)); }, 250);
    return () => clearTimeout(t);
  }, [q]);
  const go = (href: string) => { setQ(""); setRes(null); router.push(href); };
  return (
    <label className="search">
      <Icon name="search" />
      <input type="search" placeholder="Buscar marca o publicación" aria-label="Buscar" value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => e.key === "Escape" && setQ("")} />
      {res && (
        <div className="sr" role="listbox" aria-label="Resultados">
          {res.brands.length + res.content.length === 0 && <div className="sr-empty">Sin resultados para «{q}»</div>}
          {res.brands.map((b) => <button type="button" role="option" aria-selected="false" className="sr-i" key={b.id} onClick={() => go("/app/marcas/" + b.id)}><span className="sr-k">Marca</span>{b.name}</button>)}
          {res.content.map((c) => <button type="button" role="option" aria-selected="false" className="sr-i" key={c.id} onClick={() => go("/app/calendario?abrir=" + c.id)}><span className="sr-k">Publicación</span>{c.title} · {c.brand_name}</button>)}
        </div>
      )}
    </label>
  );
}

export function Shell({ kind, sub, groups, children, topAction }: { kind: "agency" | "portal" | "console"; sub: string; groups: NavGroup[]; children: ReactNode; topAction?: ReactNode }) {
  const { me, logout } = useSession();
  const pathname = usePathname();
  // En el celular el menú se desliza: la sección actual siempre queda a la vista.
  const nav = useRef<HTMLElement>(null);
  useEffect(() => { const box = nav.current, a = box?.querySelector<HTMLElement>("[aria-current]"); if (box && a && box.scrollWidth > box.clientWidth) box.scrollLeft = a.offsetLeft - (box.clientWidth - a.offsetWidth) / 2; }, [pathname]);
  const isCurrent = (href: string) => pathname === href || pathname.startsWith(href + "/");
  const demo = me.demo.connectors || me.demo.ai;
  const who = kind === "console" ? ROLE_NAMES[me.staff?.role ?? ""] ?? "" : me.current?.role_name ?? "";
  const flat = groups.flatMap((g) => g.items).filter((i) => i.show !== false);
  return (
    <div className={"app" + (kind === "portal" ? " portal" : "")}>
      <a className="skip" href="#main">Saltar al contenido</a>
      <aside className="side">
        <div className="top-row"><Logo sub={sub} />{demo && <span className="only-mobile"><DemoFlag /></span>}</div>
        <nav className="nav" ref={nav} aria-label="Secciones">
          {groups.map((g) => {
            const items = g.items.filter((i) => i.show !== false);
            if (items.length === 0) return null;
            return (
              <div key={g.label} style={{ display: "contents" }}>
                <div className="nav-label">{g.label}</div>
                {items.map((i) => (
                  <Link key={i.href} href={i.href} aria-current={isCurrent(i.href) ? "page" : undefined}>
                    <Icon name={i.icon} /><span>{i.label}</span>{i.count ? <em className="cnt">{i.count}</em> : i.pending ? <em className="soon">Pronto</em> : null}
                  </Link>
                ))}
              </div>
            );
          })}
        </nav>
        <div className="side-foot">
          <div className="user-row">
            <span className="u-av" aria-hidden="true">{initials(me.user.name)}</span>
            <div style={{ minWidth: 0 }}><b>{me.user.name}</b><small>{who}</small></div>
          </div>
          <div className="row-actions logout">
            {kind !== "console" && <Link className="btn small" href={kind === "portal" ? "/portal/perfil" : "/app/perfil"}>Mi perfil</Link>}
            {me.agencies.length > 1 && <Link className="btn small" href="/elegir-agencia">Cambiar agencia</Link>}
            <button className="btn small" onClick={logout}><Icon name="out" size={14} />Salir</button>
          </div>
        </div>
      </aside>
      <main id="main" tabIndex={-1}>
        <div className="view">
          <div className="topbar">
            {kind === "agency" && <Search />}
            <span className="grow" />
            {demo && <span className="not-mobile"><DemoFlag /></span>}
            {kind !== "console" && <Bell />}
            {topAction}
            <button className="iconbtn only-mobile" onClick={logout} aria-label="Salir"><Icon name="out" /></button>
          </div>
          {children}
        </div>
      </main>
      {kind === "portal" && (
        <nav className="bnav" aria-label="Secciones del portal">
          {flat.map((i) => (
            <Link key={i.href} href={i.href} aria-current={isCurrent(i.href) ? "page" : undefined}>
              <Icon name={i.icon} size={20} /><span>{i.label}</span>{i.count ? <em className="cnt">{i.count}</em> : null}
            </Link>
          ))}
        </nav>
      )}
    </div>
  );
}

export const ROLE_NAMES: Record<string, string> = {
  super: "Superadministrador", soporte: "Soporte y atención al cliente", finanzas: "Finanzas", comercial: "Comercial y marketing", tecnico: "Integraciones técnicas", auditor: "Auditor (solo lectura)",
};

export function PageHead({ title, text, eyebrow, children }: { title: string; text?: string; eyebrow?: string; children?: ReactNode }) {
  return (
    <div className="page-head">
      <div className="grow">{eyebrow && <span className="eyebrow">{eyebrow}</span>}<h1>{title}</h1>{text && <p>{text}</p>}</div>
      {children && <div className="toggles">{children}</div>}
    </div>
  );
}
