"use client";

import type { DragEvent } from "react";
import { Icon, Plat } from "@/components/ui";
import { TONE, type Card, type Item } from "@/lib/calendar";
import { STATUS } from "@/lib/format";

/** Miniatura de la publicación. Sin diseño se muestra el color de la marca, nunca una imagen inventada. */
export function Thumb({ thumb, color, size = 28 }: { thumb: Item["thumb"]; color: string | null; size?: number }) {
  if (thumb?.kind === "image") {
    // eslint-disable-next-line @next/next/no-img-element -- archivo privado de la agencia, servido por la API con la sesión
    return <img src={`/api/media/${thumb.id}/file`} alt="" loading="lazy" width={size} height={size} draggable={false} />;
  }
  return <span className="slot-blank" style={{ background: color ?? "#3B5BFD" }}><Icon name={thumb ? "play" : "image"} size={Math.round(size * 0.5)} /></span>;
}

export function PostCard({ card, onOpen, onDragStart, onDragEnd, dragging }: { card: Card; onOpen: (id: string) => void; onDragStart?: (c: Card, e: DragEvent) => void; onDragEnd?: () => void; dragging?: boolean }) {
  const { item } = card;
  const state = STATUS[item.status]?.[0] ?? item.status;
  return (
    <button type="button" className={`slot st-${TONE[item.status] ?? "draft"}${item.can.move ? "" : " fixed"}${dragging ? " dragging" : ""}`} draggable={item.can.move} title={item.title}
      onClick={() => onOpen(item.id)} onDragStart={(e) => onDragStart?.(card, e)} onDragEnd={onDragEnd}>
      <span className="slot-art" aria-hidden="true"><Thumb thumb={item.thumb} color={item.brand_color} /></span>
      <span className="slot-meta"><span className="slot-t">{card.time}</span>{card.platforms.map((p) => <Plat key={p} code={p} small />)}
        {item.repeats && <span className="slot-rep" title={item.repeats === "weekly" ? "Se repite cada semana" : "Se repite cada mes"}><Icon name="repeat" size={11} /><span className="sr-only">Se repite</span></span>}</span>
      <b>{item.title}</b>
      <small><i className="bdot" style={{ background: item.brand_color ?? "#3B5BFD" }} />{item.brand_name}</small>
      <small className="slot-st"><span className="dot" />{state}</small>
    </button>
  );
}
