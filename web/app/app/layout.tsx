"use client";

import Link from "next/link";
import { SessionGate, useSession } from "@/components/session";
import { Shell, type NavGroup } from "@/components/shell";
import { Icon, ToastProvider } from "@/components/ui";

function Frame({ children }: { children: React.ReactNode }) {
  const { me, can } = useSession();
  // El menú se ajusta a los permisos del rol. Es solo comodidad: la API valida cada acción (USR-04).
  const groups: NavGroup[] = [
    { label: "Operación", items: [
      { label: "Resumen", href: "/app/resumen", icon: "grid" },
      { label: "Marcas", href: "/app/marcas", icon: "store" },
      { label: "Publicar", href: "/app/publicar", icon: "edit", show: can("content.create") },
      { label: "Calendario", href: "/app/calendario", icon: "cal" },
      { label: "Tareas", href: "/app/tareas", icon: "task", show: can("content.create") },
      { label: "Biblioteca", href: "/app/biblioteca", icon: "image" },
      { label: "Cola de reintentos", href: "/app/cola", icon: "refresh", show: can("content.schedule") },
      { label: "Bandeja", href: "/app/pendiente/bandeja", icon: "inbox", pending: true },
      { label: "Reportes", href: "/app/pendiente/reportes", icon: "file", pending: true, show: can("reports.view") },
    ] },
    { label: "Pauta y crecimiento", items: [
      { label: "Análisis con IA", href: "/app/ia", icon: "spark", show: can("reports.view") },
      { label: "Meta Ads", href: "/app/pendiente/meta-ads", icon: "megaphone", pending: true, show: can("ads.view") },
      { label: "Google Ads", href: "/app/pendiente/google-ads", icon: "target", pending: true, show: can("ads.view") },
      { label: "Campañas", href: "/app/pendiente/campanas", icon: "flag", pending: true },
      { label: "Competidores", href: "/app/pendiente/competidores", icon: "trophy", pending: true },
      { label: "Hashtags", href: "/app/pendiente/hashtags", icon: "hash", pending: true },
      { label: "SmartLinks", href: "/app/pendiente/smartlinks", icon: "link", pending: true },
    ] },
    { label: "Configuración", items: [
      { label: "Conexiones", href: "/app/conexiones", icon: "plug" },
      { label: "Accesos por vencer", href: "/app/accesos", icon: "shield", show: can("connections.request") },
      { label: "Usuarios y permisos", href: "/app/usuarios", icon: "users", show: can("users.manage") },
      { label: "Configuración", href: "/app/configuracion", icon: "gear", show: can("agency.settings.manage") },
      { label: "Plan y facturación", href: "/app/facturacion", icon: "card", show: can("agency.settings.manage") },
      { label: "Glosario", href: "/app/glosario", icon: "book" },
    ] },
  ];
  return (
    <Shell kind="agency" sub={me.current!.name} groups={groups} topAction={can("content.create") ? <Link className="btn primary top-new" href="/app/publicar"><Icon name="plus" /><span>Nueva publicación</span></Link> : null}>
      {children}
    </Shell>
  );
}

export default function AppLayout({ children }: { children: React.ReactNode }) {
  return <ToastProvider><SessionGate zone="agency"><Frame>{children}</Frame></SessionGate></ToastProvider>;
}
