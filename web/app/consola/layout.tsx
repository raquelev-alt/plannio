"use client";

import { SessionGate, useSession } from "@/components/session";
import { ROLE_NAMES, Shell, type NavGroup } from "@/components/shell";
import { ToastProvider } from "@/components/ui";

function Frame({ children }: { children: React.ReactNode }) {
  const { me, staffCan: can } = useSession();
  // El menú se ajusta al rol de plataforma (PLA-01). La API valida el permiso en cada endpoint.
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
      { label: "Blog", href: "/consola/pendiente/blog", icon: "edit", show: can("blog.view") },
      { label: "SEO e IA", href: "/consola/pendiente/seo", icon: "search", show: can("seo.view") },
      { label: "Chatbot", href: "/consola/pendiente/chatbot", icon: "chat", show: can("chatbot.view") },
      { label: "Ventana de salida", href: "/consola/pendiente/salida", icon: "out", show: can("exit_popup.view") },
    ] },
    { label: "Marketing", items: [
      { label: "Secuencias", href: "/consola/pendiente/secuencias", icon: "refresh", show: can("flows.view") },
      { label: "Plantillas", href: "/consola/pendiente/plantillas", icon: "file", show: can("templates.view") },
      { label: "Suscriptores y boletines", href: "/consola/pendiente/boletines", icon: "megaphone", show: can("newsletters.view") },
    ] },
    { label: "Administración", items: [
      { label: "Conexión con el CRM", href: "/consola/crm", icon: "link", show: can("crm.view") },
      { label: "Correo y mensajería", href: "/consola/pendiente/mensajeria", icon: "chat", show: can("messaging.view") },
      { label: "Equipo y roles", href: "/consola/equipo", icon: "users", show: can("staff.view") },
      { label: "Auditoría", href: "/consola/auditoria", icon: "lock", show: can("audit.view") },
    ] },
  ];
  return <Shell kind="console" sub={`Consola · ${ROLE_NAMES[me.staff!.role] ?? me.staff!.role}`} groups={groups}>{children}</Shell>;
}

export default function ConsolaLayout({ children }: { children: React.ReactNode }) {
  return <ToastProvider><SessionGate zone="staff"><Frame>{children}</Frame></SessionGate></ToastProvider>;
}
