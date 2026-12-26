// Datos del sitio público (planes, contenido administrable, empresa). Se leen en el servidor desde la API.
export type Plan = {
  code: string; name: string; price_monthly: string; currency: string; included_brands: number; extra_brand_price: string; max_users: number | null;
  ai_analyses_per_brand: number; includes_white_label: boolean; includes_ads_operation: boolean; annual_free_months: number; is_featured: boolean;
};
export type Site = {
  company: null | { legal_name: string; ruc: string; trade_name: string; address: string | null; phone: string | null; email_sales: string; email_support: string; email_privacy: string; social: Record<string, string> };
  content: {
    title?: string; subtitle?: string; promo?: string; faq?: { pregunta: string; respuesta: string }[];
    whatsapp?: { numero?: string; mensaje?: string; activo?: boolean; horario?: string };
    videos?: { titulo: string; descripcion?: string; duracion?: string; url: string }[];
    testimonials?: { texto: string; nombre: string; cargo?: string; autorizado: boolean }[];
    products?: { nombre: string; descripcion: string; url: string }[];
  };
  plans: Plan[];
  seo: null | { site_name: string; title_template: string; default_description: string };
  menu: { slug: string; title: string; in_menu: boolean; in_footer: boolean }[];
  success_cases: unknown[];
  legal: { doc_key: string; title: string; version: string }[];
  chatbot: null | { is_enabled: boolean; name: string; greeting: string };
  exit_popup: null | { is_enabled: boolean; offer: string; title: string; body: string; button_text: string; dismiss_text: string };
  blog_url: string | null;
  payments_mode: string;
};

const API = process.env.API_INTERNAL_URL ?? "http://127.0.0.1:8000";

export async function getSite(): Promise<Site | null> {
  try {
    const r = await fetch(`${API}/api/public/site`, { headers: { Accept: "application/json" }, next: { revalidate: 60 } });
    return r.ok ? ((await r.json()) as Site) : null;
  } catch {
    return null;
  }
}

export async function getPublic<T>(path: string): Promise<T | null> {
  try {
    const r = await fetch(`${API}/api/public/${path}`, { headers: { Accept: "application/json" }, next: { revalidate: 60 } });
    return r.ok ? ((await r.json()) as T) : null;
  } catch {
    return null;
  }
}

// Descripciones y ventajas de cada plan: textos del prototipo v16 (PLANS). Los precios y cupos vienen siempre de la base.
export const PLAN_COPY: Record<string, { chip: string; para: string; ventajas: string[] }> = {
  inicial: { chip: "Boutique", para: "Para freelancers y agencias que empiezan con sus primeras marcas.", ventajas: ["Publicación en 6 redes", "Reportes mensuales en PDF", "Portal del cliente"] },
  agencia: { chip: "Crecimiento", para: "Para equipos creativos que gestionan varias cuentas.", ventajas: ["Todo lo de Inicial", "Logo y colores de tu agencia", "Bandeja de mensajes", "Alertas automáticas"] },
  pro: { chip: "Gran escala", para: "Para agencias consolidadas con marca propia.", ventajas: ["Todo lo de Agencia", "Marca blanca con dominio propio", "Correo de reportes con tu dominio", "Operación de anuncios (etapa 2)"] },
};

export const LEGAL_DOCS: [string, string][] = [
  ["terminos", "Términos y condiciones"], ["privacidad", "Política de privacidad"], ["cookies", "Política de cookies"], ["reembolsos", "Cancelación y reembolsos"],
  ["uso-aceptable", "Uso aceptable"], ["tratamiento-datos", "Acuerdo de tratamiento de datos"], ["eliminar-datos", "Eliminación de datos"],
];
