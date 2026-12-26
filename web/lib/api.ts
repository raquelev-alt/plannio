// Cliente de la API. Sesión por cookie (Sanctum SPA) + cabecera X-XSRF-TOKEN en cada cambio.
export class ApiError extends Error {
  constructor(public status: number, message: string, public code?: string, public errors?: Record<string, string[]>) {
    super(message);
  }
  first(field: string): string | undefined {
    return this.errors?.[field]?.[0];
  }
}

function cookie(name: string): string | null {
  if (typeof document === "undefined") return null;
  const m = document.cookie.match(new RegExp("(?:^|; )" + name + "=([^;]*)"));
  return m ? decodeURIComponent(m[1]) : null;
}

let csrfReady: Promise<unknown> | null = null;
async function ensureCsrf() {
  if (cookie("XSRF-TOKEN")) return;
  csrfReady ??= fetch("/sanctum/csrf-cookie", { credentials: "include" }).finally(() => (csrfReady = null));
  await csrfReady;
}

export async function api<T = unknown>(path: string, opts: { method?: string; body?: unknown; form?: FormData } = {}): Promise<T> {
  const method = opts.method ?? (opts.body || opts.form ? "POST" : "GET");
  const headers: Record<string, string> = { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" };
  if (method !== "GET") {
    await ensureCsrf();
    const t = cookie("XSRF-TOKEN");
    if (t) headers["X-XSRF-TOKEN"] = t;
  }
  if (opts.body !== undefined) headers["Content-Type"] = "application/json";
  let res: Response;
  try {
    res = await fetch("/api" + path, { method, headers, credentials: "include", body: opts.form ?? (opts.body !== undefined ? JSON.stringify(opts.body) : undefined) });
  } catch {
    throw new ApiError(0, "No pudimos conectar con el servidor. Revisa tu conexión e inténtalo de nuevo.");
  }
  if (res.status === 419 && method !== "GET") {
    // Token de formulario vencido: se renueva una vez y se reintenta.
    document.cookie = "XSRF-TOKEN=; Max-Age=0; path=/";
    await ensureCsrf();
    const t = cookie("XSRF-TOKEN");
    if (t) headers["X-XSRF-TOKEN"] = t;
    res = await fetch("/api" + path, { method, headers, credentials: "include", body: opts.form ?? (opts.body !== undefined ? JSON.stringify(opts.body) : undefined) });
  }
  const data = res.status === 204 ? null : await res.json().catch(() => null);
  if (!res.ok) {
    const msg = (data && typeof data.message === "string" && data.message) || "Ocurrió un error. Inténtalo de nuevo.";
    throw new ApiError(res.status, msg, data?.code, data?.errors);
  }
  return data as T;
}
