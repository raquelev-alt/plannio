"use client";

import { useEffect, useRef } from "react";

/** Cuenta la visita desde el navegador (así no se cuentan los robots) e informa solo el sitio de donde llegó. */
export function Beacon({ slug }: { slug: string }) {
  const once = useRef(false);
  useEffect(() => {
    if (once.current) return;
    once.current = true;
    void fetch(`/api/public/l/${slug}/view`, { method: "POST", headers: { "Content-Type": "application/json", Accept: "application/json" }, body: JSON.stringify({ ref: document.referrer }), keepalive: true }).catch(() => {});
  }, [slug]);
  return null;
}
