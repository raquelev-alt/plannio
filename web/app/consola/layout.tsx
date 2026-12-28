"use client";

import { SessionGate, useSession } from "@/components/session";
import { ROLE_NAMES, Shell, type NavGroup } from "@/components/shell";
import { ToastProvider } from "@/components/ui";

function Frame({ children }: { children: React.ReactNode }) {
  const { me, staffCan: can } = useSession();
  // El menú se ajusta al rol de plataforma (PLA-01). La API valida el permiso en cada endpoint.
  // Blog, SEO, chatbot, secuencias, plantillas, boletines y mensajería aún no existen: no se ofrecen en el menú hasta que funcionen.
  const groups: NavGroup[] = [
    { label: "Plataforma", items: [
      { label: "Agencias", href: "/consola/agencias", icon: "store", show: can("agencies.view") },
      { label: "Reclamaciones", href: "/consola/reclamaciones", icon: "book", show: can("complaints.view") },
      { label: "Integraciones", href: "/consola/integraciones", icon: "plug", show: can("integrations.view") },
    ] },
    { label: "Venta", items: [
      { label: "Métricas del sitio", href: "/consola/metricas", icon: "chart", show: can("metrics.view") },
      { label: "Planes y precios", href: "/consola/planes", icon: "card", show: can("plans.view") },
      { label: "Cupones", href: "/consola/cupones", icon: "tag", show: can("coupons.view") },
      { label: "Solicitudes", href: "/consola/solicitudes", icon: "inbox", show: can("leads.view") },
      { label: "Agenda de demos", href: "/consola/agenda", icon: "cal", show: can("agenda.view") },
    ] },
    { label: "Sitio web", items: [
      { label: "Página de inicio", href: "/consola/sitio", icon: "globe", show: can("site.view") },
      { label: "Páginas", href: "/consola/paginas", icon: "file", show: can("pages.view") },
      { label: "Políticas", href: "/consola/politicas", icon: "shield", show: can("site.view") },
    ] },
    { label: "Administración", items: [
      { label: "Conexión con el CRM", href: "/consola/crm", icon: "link", show: can("crm.view") },
      { label: "Equipo y roles", href: "/consola/equipo", icon: "users", show: can("staff.view") },
      { label: "Auditoría", href: "/consola/auditoria", icon: "lock", show: can("audit.view") },
    ] },
  ];
  return <Shell kind="console" sub={`Consola · ${ROLE_NAMES[me.staff!.role] ?? me.staff!.role}`} groups={groups}>{children}</Shell>;
}

export default function ConsolaLayout({ children }: { children: React.ReactNode }) {
  return <ToastProvider><SessionGate zone="staff"><Frame>{children}</Frame></SessionGate></ToastProvider>;
}
