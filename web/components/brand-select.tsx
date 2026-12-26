"use client";

import { useEffect, useState } from "react";
import { useApi } from "./ui";

export type BrandLite = { id: string; name: string; color: string | null };

/** Selector de marca (solo las marcas a las que la persona tiene acceso). Recuerda la última elegida en esta pestaña. */
export function useBrand(allowAll = false) {
  const q = useApi<{ data: BrandLite[] }>("/brands");
  const [id, setId] = useState("");
  useEffect(() => {
    if (!q.data || id) return;
    const saved = typeof window !== "undefined" ? new URLSearchParams(window.location.search).get("marca") ?? sessionStorage.getItem("pln_marca") : null;
    const ok = q.data.data.find((b) => b.id === saved);
    setId(ok ? ok.id : allowAll ? "all" : q.data.data[0]?.id ?? "");
  }, [q.data, id, allowAll]);
  const choose = (v: string) => { setId(v); if (v !== "all") sessionStorage.setItem("pln_marca", v); };
  return { brands: q.data?.data ?? [], id, choose, q };
}

export function BrandSelect({ brands, value, onChange, all }: { brands: BrandLite[]; value: string; onChange: (v: string) => void; all?: boolean }) {
  return (
    <select className="select" aria-label="Marca" value={value} onChange={(e) => onChange(e.target.value)}>
      {all && <option value="all">Todas las marcas</option>}
      {brands.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
    </select>
  );
}
