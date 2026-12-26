"use client";

import { SessionGate, useSession } from "@/components/session";
import { Shell, type NavGroup } from "@/components/shell";
import { ToastProvider, useApi } from "@/components/ui";

function Frame({ children }: { children: React.ReactNode }) {
  const { me } = useSession();
  const pending = useApi<{ data: unknown[] }>("/approvals");
  const groups: NavGroup[] = [{ label: "Mi marca", items: [
    { label: "Resumen", href: "/portal/resumen", icon: "grid" },
    { label: "Reportes", href: "/portal/reportes", icon: "file" },
    { label: "Aprobaciones", href: "/portal/aprobar", icon: "check", count: pending.data?.data.length },
    { label: "Glosario", href: "/portal/glosario", icon: "book" },
  ] }];
  return <Shell kind="portal" sub={`Portal del cliente · ${me.current!.name}`} groups={groups}>{children}</Shell>;
}

// POR-01..03 · Portal del cliente: solo las marcas asignadas, con barra inferior en el celular.
export default function PortalLayout({ children }: { children: React.ReactNode }) {
  return <ToastProvider><SessionGate zone="client"><Frame>{children}</Frame></SessionGate></ToastProvider>;
}
