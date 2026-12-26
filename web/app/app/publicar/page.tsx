"use client";

import { useEffect, useState } from "react";
import { Editor } from "@/components/composer/editor";
import { blank, fromDetail, type Draft, type Media } from "@/components/composer/model";
import type { Detail } from "@/components/content-detail";
import { Empty, ErrorState, NoPermission, Skeleton, useApi } from "@/components/ui";
import { useSession } from "@/components/session";
import { ApiError, api } from "@/lib/api";
import { today } from "@/lib/calendar";

type Brand = { id: string; name: string; color: string | null; timezone: string };

// PUB-01, PUB-02 y PUB-03 · Crear (/app/publicar) y editar (/app/publicar?editar=…) publicaciones.
export default function Publicar() {
  const { can } = useSession();
  const brands = useApi<{ data: Brand[] }>("/brands");
  const [start, setStart] = useState<Draft | null>(null);
  const [error, setError] = useState<string>("");
  const [past, setPast] = useState(false);
  const list = brands.data?.data;
  useEffect(() => {
    if (!list?.length || start) return;
    const p = new URLSearchParams(window.location.search), edit = p.get("editar");
    if (!edit) {
      const wanted = p.get("marca") ?? sessionStorage.getItem("pln_marca");
      const day = p.get("fecha") ?? "";
      setPast(/^\d{4}-\d{2}-\d{2}$/.test(day) && day < today());
      const draft = blank((list.find((b) => b.id === wanted) ?? list[0]!).id, p), asset = p.get("medio");
      // Desde la biblioteca se llega con el archivo elegido. Si ya no existe, el creador abre sin él.
      if (asset) api<{ data: Media[] }>("/media?brand_id=" + draft.brand).then((r) => r.data.filter((m) => m.id === asset)).catch(() => []).then((media) => setStart({ ...draft, media }));
      else setStart(draft);
      return;
    }
    api<Detail>("/content/" + encodeURIComponent(edit)).then((d) => (d.can.edit ? setStart(fromDetail(d)) : setError("Esta publicación ya no se puede editar en su estado actual."))).catch((e) => setError(e instanceof ApiError ? e.message : "Ocurrió un error."));
  }, [list, start]);
  if (!can("content.create")) return <NoPermission />;
  if (brands.error) return <ErrorState message={brands.error.message} onRetry={brands.reload} />;
  if (error) return <ErrorState message={error} />;
  if (list?.length === 0) return <Empty title="Aún no tienes marcas" text="Necesitas una marca con cuentas conectadas para publicar." />;
  return start && list ? <Editor start={start} brands={list} past={past} /> : <Skeleton />;
}
