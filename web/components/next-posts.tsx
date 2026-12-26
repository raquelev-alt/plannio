"use client";

import Link from "next/link";
import { useState } from "react";
import { Thumb } from "./calendar/card";
import { Empty, Plat, useApi } from "./ui";
import { addDays, toCards, toInstant, today, type Item } from "@/lib/calendar";
import { STATUS, dateTime } from "@/lib/format";

/** Lo que sale en los próximos 14 días, en orden. */
export function NextPosts({ brand, limit = 5, href }: { brand?: string; limit?: number; href: (id: string) => string }) {
  const [now] = useState(() => Date.now());
  const from = today(), q = useApi<{ data: Item[] }>("/content?" + new URLSearchParams({ from: toInstant(from, "00:00"), to: toInstant(addDays(from, 14), "00:00"), ...(brand ? { brand_id: brand } : {}) }));
  if (q.error) return <p className="muted no-data">No pudimos cargar las publicaciones. <button className="btn small ghost" onClick={q.reload}>Reintentar</button></p>;
  if (!q.data) return <div className="sk" style={{ height: 240 }} aria-hidden="true" />;
  const cards = toCards(q.data.data).filter((c) => new Date(c.at).getTime() >= now && !["cancelled", "published"].includes(c.item.status)).sort((a, b) => a.at.localeCompare(b.at)).slice(0, limit);
  if (cards.length === 0) return <Empty title="Nada en las próximas dos semanas" text="Las publicaciones con fecha aparecerán aquí, en orden." />;
  return (
    <ul className="nexts">{cards.map((c) => (
      <li key={c.key}><Link href={href(c.item.id)}>
        <span className="nx-th"><Thumb thumb={c.item.thumb} color={c.item.brand_color} brand={c.item.brand_name} /></span>
        <span style={{ minWidth: 0 }}><small className="w">{dateTime(c.at)}</small><b>{c.item.title}</b><small>{c.item.brand_name}, {(STATUS[c.item.status]?.[0] ?? "").toLowerCase()}</small></span>
        <span className="plat-row">{c.platforms.map((p) => <Plat key={p} code={p} small />)}</span>
      </Link></li>
    ))}</ul>
  );
}
