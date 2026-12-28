"use client";

import type { CSSProperties, DragEvent } from "react";
import { VideoThumb } from "@/components/media-ui";
import { Icon, Plat } from "@/components/ui";
import { TONE, type Card, type Item } from "@/lib/calendar";
import { STATUS, initials } from "@/lib/format";

/** Miniatura de la publicación. Sin diseño se muestran el color y las iniciales de la marca, nunca una imagen inventada. */
export function Thumb({ thumb, color, brand }: { thumb: Item["thumb"]; color: string | null; brand?: string }) {
  if (thumb?.kind === "image") {
    // eslint-disable-next-line @next/next/no-img-element -- archivo privado de la agencia, servido por la API con la sesión
    return <img src={`/api/media/${thumb.id}/file`} alt="" loading="lazy" draggable={false} />;
  }
  if (thumb) return <VideoThumb id={thumb.id} />;
  return <span className="th-blank" style={{ "--b": color ?? "#3B5BFD" } as CSSProperties}>{brand ? initials(brand) : <Icon name="image" size={18} />}</span>;
}

/**
 * Tarjeta de una publicación. `compact` va en el mes, `cover` en la semana (el diseño manda) y `row` en el día y en el celular.
 * El orden de lectura es siempre el mismo: cuándo sale y en qué estado está, qué es, de quién y en qué redes.
 */
export function PostCard({ card, look, onOpen, onDragStart, onDragEnd, dragging }: { card: Card; look: "compact" | "cover" | "row"; onOpen: (id: string) => void; onDragStart?: (c: Card, e: DragEvent) => void; onDragEnd?: () => void; dragging?: boolean }) {
  const { item } = card;
  return (
    <button type="button" className={`pcard ${look} st-${TONE[item.status] ?? "draft"}${item.can.move ? "" : " fixed"}${dragging ? " dragging" : ""}`} style={{ "--n": card.platforms.length } as CSSProperties} draggable={item.can.move} title={item.title}
      onClick={() => onOpen(item.id)} onDragStart={(e) => onDragStart?.(card, e)} onDragEnd={onDragEnd}>
      <span className="pc-art" aria-hidden="true"><Thumb thumb={item.thumb} color={item.brand_color} brand={item.brand_name} /></span>
      <span className="pc-when">{card.time}{item.repeats && <span className="pc-rep" title={item.repeats === "weekly" ? "Se repite cada semana" : "Se repite cada mes"}><Icon name="repeat" size={12} /><span className="sr-only">Se repite</span></span>}</span>
      <span className="pc-state"><i className="dot" />{STATUS[item.status]?.[0] ?? item.status}</span>
      <b className="pc-title">{item.title}</b>
      <span className="pc-brand"><i className="bdot" style={{ background: item.brand_color ?? "#3B5BFD" }} /><span>{item.brand_name}</span></span>
      <span className="pc-nets">{card.platforms.map((p) => <Plat key={p} code={p} small />)}</span>
    </button>
  );
}
