"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { ApiError, api } from "./api";

/**
 * Datos que se mantienen al día sin recargar la página: vuelve a pedirlos cada 30 segundos y al regresar a la pestaña.
 * Mientras llegan, sigue mostrando lo anterior; `mutate` aplica un cambio propio de inmediato.
 */
export function useLive<T>(path: string | null, everyMs = 30_000) {
  const [state, setState] = useState<{ data?: T; error?: ApiError; loading: boolean; from?: string }>({ loading: true });
  const seq = useRef(0);
  const reload = useCallback(async () => {
    if (path === null) return;
    const mine = ++seq.current;
    try {
      const data = await api<T>(path);
      if (mine === seq.current) setState({ data, loading: false, from: path });
    } catch (e) {
      const error = e instanceof ApiError ? e : new ApiError(0, "Ocurrió un error.");
      // Un fallo pasajero de la actualización automática no borra lo que ya se ve.
      if (mine === seq.current) setState((s) => (s.data && error.status !== 403 && error.status !== 404 ? { ...s, loading: false } : { error, loading: false }));
    }
  }, [path]);
  const mutate = useCallback((fn: (data: T) => T) => { seq.current++; setState((s) => (s.data ? { ...s, data: fn(s.data) } : s)); }, []);
  useEffect(() => {
    setState((s) => ({ ...s, loading: true }));
    void reload();
    const tick = () => { if (document.visibilityState === "visible") void reload(); };
    const t = setInterval(tick, everyMs);
    document.addEventListener("visibilitychange", tick);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- seq es un contador, no un nodo: al salir se quiere invalidar justo el valor actual
    return () => { clearInterval(t); document.removeEventListener("visibilitychange", tick); seq.current++; };
  }, [reload, everyMs]);
  return { ...state, reload, mutate };
}
