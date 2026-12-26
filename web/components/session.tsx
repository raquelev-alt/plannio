"use client";

import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { usePathname, useRouter } from "next/navigation";
import { ApiError, api } from "@/lib/api";
import { ErrorState, NoPermission, Skeleton } from "./ui";

export type Me = {
  user: { id: string; name: string; email: string; phone: string | null; mfa_enabled: boolean; email_verified: boolean };
  agencies: { tenant_id: string; name: string; role: string; role_name: string; audience: string }[];
  current: null | {
    tenant_id: string; name: string; slug: string; status: string; primary_color: string | null; membership_id: string; role: string; role_name: string;
    audience: "agency" | "client"; permissions: string[]; all_brands: boolean; brand_access: Record<string, string>; onboarding_step: number; onboarding_done: boolean;
  };
  staff: null | { role: string; permissions: string[] };
  home: string;
  demo: { connectors: boolean; ai: boolean; payments: boolean; accounts: boolean };
};

const Ctx = createContext<{ me: Me; reload: () => Promise<void>; can: (p: string) => boolean; staffCan: (p: string) => boolean; logout: () => Promise<void> } | null>(null);

export function useSession() {
  const v = useContext(Ctx);
  if (!v) throw new Error("useSession fuera de SessionGate");
  return v;
}

/** Mismas reglas que la API (App\Support\Staff::can). La web solo oculta; la API siempre valida. */
export function staffCan(perms: string[], p: string): boolean {
  if (perms.includes("*") || perms.includes(p)) return true;
  if (p.endsWith(".view")) {
    if (perms.includes("*.view")) return true;
    const area = p.slice(0, -5);
    return perms.some((x) => x.startsWith(area + "."));
  }
  return false;
}

/**
 * Protege una zona: «agency» (personal de la agencia), «client» (portal) o «staff» (consola).
 * Sin sesión → /ingresar. Con sesión pero en la zona equivocada → pantalla «sin permiso» (CAL-02).
 */
export function SessionGate({ zone, children }: { zone: "agency" | "client" | "staff" | "any"; children: ReactNode }) {
  const [me, setMe] = useState<Me | null>(null);
  const [error, setError] = useState<ApiError | null>(null);
  const router = useRouter();
  const pathname = usePathname();

  const load = useCallback(async () => {
    try {
      setError(null);
      setMe(await api<Me>("/me"));
    } catch (e) {
      const err = e instanceof ApiError ? e : new ApiError(0, "Ocurrió un error.");
      if (err.status === 401) router.replace("/ingresar?volver=" + encodeURIComponent(pathname));
      else setError(err);
    }
  }, [router, pathname]);

  useEffect(() => { void load(); }, [load]);

  const logout = useCallback(async () => {
    await api("/auth/logout", { method: "POST" }).catch(() => {});
    // Recarga completa a propósito: al salir no debe quedar ningún dato de la sesión en memoria.
    // eslint-disable-next-line @next/next/no-location-assign-relative-destination
    window.location.assign("/ingresar");
  }, []);

  if (error) return <div className="err-page"><ErrorState message={error.message} onRetry={load} /></div>;
  if (!me) return <div style={{ padding: 32 }}><Skeleton /></div>;

  if ((zone === "agency" || zone === "client") && !me.current) {
    if (me.agencies.length > 1) { router.replace("/elegir-agencia"); return null; }
    return <div className="err-page"><NoPermission /><a className="btn" href={me.staff ? "/consola/agencias" : "/"}>Ir al inicio</a></div>;
  }
  const wrong = (zone === "agency" && me.current?.audience !== "agency") || (zone === "client" && me.current?.audience !== "client") || (zone === "staff" && !me.staff);
  if (wrong) {
    return <div className="err-page"><NoPermission /><a className="btn primary" href={me.home}>Ir a mi inicio</a></div>;
  }
  const value = {
    me, reload: load, logout,
    can: (p: string) => me.current?.permissions.includes(p) ?? false,
    staffCan: (p: string) => (me.staff ? staffCan(me.staff.permissions, p) : false),
  };
  return <Ctx.Provider value={value}>{children}</Ctx.Provider>;
}
