import path from "node:path";
import { expect, test, type Page } from "@playwright/test";
import { expectAccessible, expectNoHorizontalScroll, login, settle } from "./helpers";

// Módulos de crecimiento, conexiones, IA, subida de archivos y credenciales, contra la API real (sin conectores de prueba).
const file = (n: string) => path.join(__dirname, "archivos", n);
const shot = async (page: Page, name: string) => { if (process.env.E2E_SHOTS) await page.screenshot({ path: `${process.env.E2E_SHOTS}/${name}-${page.viewportSize()!.width}.jpg`, type: "jpeg", quality: 75 }); };
const uid = () => Math.random().toString(36).slice(2, 8);

test("PUB-02 sube fotos y videos en todos los formatos, los reproduce, los quita y rechaza lo que no es una imagen", async ({ page }) => {
  await login(page, "admin@demo.plannio.test");
  await page.goto("/app/publicar");
  await settle(page);
  const drop = page.locator('.mt-drop input[type="file"]');
  await drop.setInputFiles(["foto.jpg", "foto.png", "foto.webp", "video.mp4", "video.mov", "video.webm"].map(file));
  const items = page.locator(".mt-list > li:has(.mt-see)");
  await expect(items).toHaveCount(6, { timeout: 30_000 });
  await expect(items.nth(3)).toContainText("0:04");
  for (const img of await items.locator("img").all()) expect(await img.evaluate((e: HTMLImageElement) => e.decode().then(() => e.naturalWidth))).toBeGreaterThan(0);
  await shot(page, "publicar-archivos");
  await items.nth(3).getByRole("button", { name: /^Ver video/ }).click();
  const player = page.getByRole("dialog").locator("video");
  await expect(player).toHaveJSProperty("readyState", 4);
  expect(await player.evaluate(async (v: HTMLVideoElement) => { v.muted = true; await v.play(); await new Promise((r) => setTimeout(r, 700)); return v.currentTime; })).toBeGreaterThan(0.2);
  await shot(page, "publicar-reproductor");
  await page.keyboard.press("Escape");
  await drop.setInputFiles(file("falsa.jpg"));
  await expect(page.locator(".ed-media [role=alert]")).toContainText("falsa.jpg");
  await expect(items).toHaveCount(6);
  await page.getByRole("button", { name: "Quitar foto" }).nth(1).click();
  await expect(items).toHaveCount(5);
  await expectAccessible(page);
  await page.evaluate(async () => {                               // deja la biblioteca como estaba
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? "");
    const names = ["foto", "video"];
    const list = await (await fetch("/api/media", { headers: { Accept: "application/json" } })).json() as { data: { id: string; name: string }[] };
    for (const m of list.data.filter((x) => names.includes(x.name))) await fetch("/api/media/" + m.id, { method: "DELETE", headers: { Accept: "application/json", "X-XSRF-TOKEN": token } });
  });
});

test("CRE-07 crea una página de enlaces, la abre un visitante y se cuentan la visita y el clic", async ({ page, browser }) => {
  const slug = "prueba-" + uid();
  await login(page, "admin@demo.plannio.test");
  await page.goto("/app/smartlinks");
  await settle(page);
  await page.getByRole("button", { name: /^Crear/ }).first().click();
  const m = page.getByRole("dialog");
  await m.getByText("Página de enlaces").click();
  await m.getByLabel("Nombre").fill("Carta " + slug);
  await m.getByLabel("Texto del botón 1").fill("Ver la carta");
  await m.getByLabel(/(Destino|Enlace|Dirección) del botón 1/).fill("https://ejemplo.invalid/carta");
  await m.getByLabel("Dirección (opcional)").fill(slug);
  await shot(page, "smartlinks-crear");
  await m.getByRole("button", { name: "Crear enlace" }).click();
  await expect(m).toBeHidden();
  const row = page.locator("li", { hasText: "Carta " + slug });
  await expect(row).toBeVisible();
  const visitor = await (await browser.newContext()).newPage();
  const seen = visitor.waitForResponse((r) => r.url().endsWith(`/l/${slug}/view`));
  await visitor.goto("/l/" + slug);
  expect((await seen).status()).toBe(204);
  await expect(visitor.getByRole("heading", { name: "Carta " + slug })).toBeVisible();
  await shot(visitor, "smartlinks-publica");
  const [leave] = await Promise.all([visitor.context().waitForEvent("request", (r) => r.url().startsWith("https://ejemplo.invalid/carta")), visitor.getByRole("link", { name: "Ver la carta" }).click()]);
  expect(leave.url()).toContain("utm_source=");
  await visitor.context().close();
  await page.reload();
  await row.getByRole("button", { name: /Ver resultados/ }).click();
  const d = page.getByRole("dialog");
  await expect(d).toContainText("Ver la carta");
  await expect(d.locator(".sl-tot")).toContainText("Clics1Visitas1Visitantes por día1");
  await shot(page, "smartlinks-detalle");
  await d.getByRole("button", { name: "Eliminar" }).click();
  await page.getByRole("dialog").last().getByRole("button", { name: /eliminar/i }).last().click();
  await expect(row).toHaveCount(0);
  expect((await page.request.get("/l/" + slug)).status()).toBe(404);
});

test("CRE-08 agrega un competidor, registra sus cifras y una observación, y lo compara", async ({ page }) => {
  const h = "rival" + uid();
  await login(page, "admin@demo.plannio.test");
  await page.goto("/app/competidores");
  await settle(page);
  await page.getByRole("button", { name: /^Agregar/ }).first().click();
  const m = page.getByRole("dialog");
  await m.getByLabel("Red").selectOption("facebook");
  await m.getByLabel("Usuario o enlace del perfil").fill("@" + h);
  await m.getByRole("button", { name: "Agregar", exact: true }).click();
  const row = page.locator("tr", { hasText: h }).first();
  await expect(row).toContainText("Sin datos todavía");
  await row.getByRole("button").first().click();
  const d = page.getByRole("dialog");
  await d.getByLabel("Seguidores").fill("12500");
  await d.getByLabel("Publicaciones").fill("18");
  await d.getByLabel("Interacciones").fill("940");
  await d.getByRole("button", { name: /Guardar|Registrar/ }).first().click();
  await expect(d).toContainText("12,500");
  await shot(page, "competidores-detalle");
  await expectAccessible(page);
  await d.getByRole("button", { name: /dejar de seguir/i }).first().click();
  await page.getByRole("dialog").last().getByRole("button", { name: /dejar de seguir/i }).last().click();
  await expect(row).toHaveCount(0);
});

test("CON-01 «Conectar» explica los permisos y no finge una conexión cuando falta la aplicación de la red", async ({ page }) => {
  await login(page, "admin@demo.plannio.test");
  await page.goto("/app/conexiones");
  await settle(page);
  await page.getByRole("button", { name: "Conectar", exact: true }).first().click();
  const m = page.getByRole("dialog");
  await page.waitForTimeout(300);
  await expect(m.locator(".cn-net")).toHaveCount(9);
  await shot(page, "conexiones-redes");
  await m.locator(".cn-net", { hasText: "Instagram" }).click();
  await expect(m).toContainText(/permiso/i);
  await shot(page, "conexiones-instagram");
  await expect(m.getByRole("button", { name: /Continuar|Autorizar/ })).toBeDisabled();
  await expectAccessible(page);
});

test("CON-02 la vuelta de la red con un estado falso o rechazada muestra el motivo y no conecta nada", async ({ page }) => {
  await login(page, "admin@demo.plannio.test");
  await page.goto("/conexiones/callback/meta?code=falso&state=falso");
  await expect(page.getByRole("alert").filter({ hasText: /\S/ }).first()).toBeVisible();
  await shot(page, "conexiones-vuelta");
});

test("IA-01 sin clave, el análisis explica qué falta y no inventa resultados", async ({ page }) => {
  await login(page, "admin@demo.plannio.test");
  await page.goto("/app/ia");
  await settle(page);
  await expect(page.getByText(/Falta la clave de Claude o de OpenAI/)).toBeVisible();
  await expect(page.getByRole("button", { name: "Nuevo análisis" })).toBeDisabled();
  await page.getByRole("button", { name: "Cambiar límite" }).click();
  await shot(page, "ia-limite");
  await expect(page.getByLabel("Análisis por mes")).toBeVisible();
});

test("OPE-03 la Consola muestra qué registrar en cada red y dónde cargar sus claves", async ({ page }) => {
  await login(page, "tecnico@demo.plannio.test");
  await page.goto("/consola/integraciones");
  await settle(page);
  const card = page.locator("article, li, section", { has: page.getByRole("heading", { name: "TikTok" }) }).last();
  await card.getByRole("button", { name: "Configurar" }).click();
  const m = page.getByRole("dialog");
  await shot(page, "consola-tiktok");
  await expect(m.getByLabel("Dirección de retorno que debes registrar")).toHaveValue(/\/conexiones\/callback\/tiktok$/);
  await expectAccessible(page);
});

test("CAL-04 las pantallas nuevas caben en cada ancho y son accesibles @adaptable", async ({ page }) => {
  test.setTimeout(90_000);
  await login(page, "admin@demo.plannio.test");
  for (const p of ["conexiones", "ia", "meta-ads", "google-ads", "competidores", "hashtags", "smartlinks", "biblioteca"]) {
    await page.goto("/app/" + p);
    await settle(page);
    await expectNoHorizontalScroll(page);
    await expectAccessible(page);
    await shot(page, p);
  }
});
