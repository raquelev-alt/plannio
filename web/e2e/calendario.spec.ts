import { expect, test, type Page } from "@playwright/test";
import { expectAccessible, expectNoHorizontalScroll, login, settle } from "./helpers";

// Calendario editorial (PUB-01 a PUB-06, EQP-04, EQP-05). Cada prueba crea lo que necesita: no depende de otra.
const D = "@demo.plannio.test";
const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mNk+M9Qz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC", "base64");
const day = (n: number) => new Date(Date.now() + n * 86_400_000).toLocaleDateString("en-CA", { timeZone: "America/Lima" });
const name = (t: string) => `${t} ${Date.now()}${Math.floor(Math.random() * 1000)}`;

async function open(page: Page, who: string, path: string) {
  await login(page, who + D);
  await page.goto(path);
  await settle(page);
}
/** Crea por la API, con la sesión del navegador, una publicación con hora en Instagram. */
async function seed(page: Page, title: string, date: string, hour = "15:00"): Promise<string> {
  return page.evaluate(async ({ title, at }) => {
    const get = async (p: string) => (await fetch("/api" + p, { headers: { Accept: "application/json" } })).json();
    const brand = (await get("/brands")).data.find((b: { name: string }) => b.name === "Café Tunki").id;
    const ig = (await get(`/brands/${brand}/connections`)).accounts.find((a: { platform_code: string }) => a.platform_code === "instagram").id;
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? "");
    const r = await fetch("/api/content", { method: "POST", headers: { Accept: "application/json", "Content-Type": "application/json", "X-XSRF-TOKEN": token }, body: JSON.stringify({ brand_id: brand, title, base_text: "Texto de prueba", approval_required: true, variants: [{ social_account_id: ig, format: "feed", scheduled_at: at }] }) });
    if (!r.ok) throw new Error(await r.text());
    return (await r.json()).id as string;
  }, { title, at: `${date}T${hour}:00-05:00` });
}
/** Va a un paso del creador de publicaciones. */
const step = (page: Page, name: "Contenido" | "Adaptar por red" | "Programación" | "Confirmación") => page.getByRole("list", { name: "Pasos" }).getByRole("button", { name }).click();
const card = (page: Page, title: string) => page.locator(".pcard").filter({ hasText: title });
const cell = (page: Page, date: string) => page.locator(`[data-day="${date}"]`);

test("PUB-04 mes, semana, día y lista en computadora, tableta y celular, accesibles y sin desplazamiento horizontal @adaptable", async ({ page }) => {
  await open(page, "administrador", "/app/calendario?vista=mes");
  for (const [tab, region] of [["Mes", "Calendario del mes"], ["Semana", "Calendario de la semana"], ["Día", "Publicaciones del"], ["Lista", "Publicaciones"]] as const) {
    await page.getByRole("group", { name: "Vista" }).getByRole("button", { name: tab }).click();
    await expect(page.getByRole("region", { name: region }).first()).toBeVisible();
    await settle(page);
    await expectNoHorizontalScroll(page);
    await expectAccessible(page);
  }
  await expect(page).toHaveURL(/vista=lista/);                 // la vista se puede compartir y recargar
});

test("PUB-04 cada celda tiene su «+», incluso los días que ya pasaron, y abre el editor con esa fecha", async ({ page }) => {
  await open(page, "administrador", "/app/calendario?vista=mes");
  const cells = await page.locator(".cday").count();
  await expect(page.locator(".cday .cal-add")).toHaveCount(cells);
  await page.goto("/app/calendario?vista=mes&fecha=" + day(12));
  await cell(page, day(12)).getByRole("button", { name: /^Crear publicación/ }).click();
  await expect(page.getByRole("heading", { level: 1, name: "Nueva publicación" })).toBeVisible();
  await step(page, "Programación");
  await expect(page.getByLabel("Fecha", { exact: true })).toHaveValue(day(12));
  await page.goto("/app/publicar?fecha=" + day(-3));
  await expect(page.getByText("Ese día ya pasó")).toBeVisible();
  await step(page, "Programación");
  await expect(page.getByLabel("Fecha", { exact: true })).toHaveValue(day(3));
});

test("PUB-04 las tarjetas muestran logotipo de la red, miniatura, título, hora y estado; los filtros se combinan", async ({ page }) => {
  await open(page, "analista", `/app/calendario?vista=semana&fecha=${day(2)}`);
  const c = card(page, "Método V60 en casa");
  await expect(c).toContainText("09:00");
  await expect(c).toContainText("Programado");
  await expect(c.locator("svg.net-logo")).toHaveCount(1);
  await expect.poll(() => c.locator(".pc-art img").evaluate((i: HTMLImageElement) => i.naturalWidth)).toBeGreaterThan(0);
  const filters = page.getByRole("group", { name: "Filtros" });
  await filters.getByLabel("Filtrar por campaña").selectOption({ label: "Verano con café · Café Tunki" });
  await filters.getByLabel("Filtrar por estado").selectOption({ label: "Programado" });
  await settle(page);
  await expect(c).toBeVisible();
  await filters.getByLabel("Filtrar por red").selectOption({ label: "LinkedIn" });
  await expect(c).toHaveCount(0);
  await page.reload();                                          // los filtros viven en la dirección
  await expect(filters.getByLabel("Filtrar por red")).toHaveValue("linkedin");
  await filters.getByRole("button", { name: "Limpiar" }).click();
  await expect(c).toBeVisible();
  await filters.getByLabel("Filtrar por cliente").selectOption({ index: 1 });
  await expect(page).toHaveURL(/cliente=/);
});

test("PUB-04 el resumen por estado cuenta las publicaciones visibles y filtra al tocarlo sin perder las demás cifras", async ({ page }) => {
  await open(page, "administrador", `/app/calendario?vista=semana&fecha=${day(2)}`);
  const states = page.getByRole("group", { name: "Resumen por estado" });
  const count = async (n: RegExp) => Number((await states.getByRole("button", { name: n }).innerText()).match(/\d+$/)![0]);
  const total = await count(/^Todas/), scheduled = await count(/^Programado/);
  expect(scheduled).toBeGreaterThan(0);
  await states.getByRole("button", { name: /^Programado/ }).click();
  await expect(page).toHaveURL(/estado=/);
  await expect(page.locator(".pcard").filter({ hasNotText: "Programado" })).toHaveCount(0);
  await expect(card(page, "Método V60 en casa")).toBeVisible();
  expect(await count(/^Todas/)).toBe(total);
  await states.getByRole("button", { name: /^Programado/ }).click();
  await expect(page).not.toHaveURL(/estado=/);
});

test("PUB-04 en el celular el mes completo cabe en pantalla y al tocar un día se ve su agenda y se puede crear", async ({ page }) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await open(page, "disenador", "/app/calendario?vista=mes&fecha=" + day(23));
  const title = name("Agenda");
  await seed(page, title, day(23));
  await page.goto("/app/calendario?vista=mes&fecha=" + day(24));
  await expect(card(page, title)).toHaveCount(0);
  await page.locator(`.pk-day[data-day="${day(23)}"]`).click();
  await expect(card(page, title)).toContainText("15:00");
  await expectNoHorizontalScroll(page);
  await page.getByRole("button", { name: /^Crear publicación el/ }).click();
  await step(page, "Programación");
  await expect(page.getByLabel("Fecha", { exact: true })).toHaveValue(day(23));
});

test("PUB-04 arrastrar una tarjeta la reprograma sin recargar, y «Deshacer» la devuelve", async ({ page }) => {
  const from = [20, 21, 22, 23, 24, 25, 26].find((n) => new Date(day(n) + "T12:00:00Z").getUTCDay() === 2)!;   // martes: el día siguiente está en la misma fila
  await open(page, "administrador", "/app/calendario?vista=mes&fecha=" + day(from));
  const title = name("Arrastre");
  const id = await seed(page, title, day(from));
  await page.reload();
  await settle(page);
  await page.evaluate(() => { (window as never as { same: boolean }).same = true; });
  await cell(page, day(from + 1)).scrollIntoViewIfNeeded();
  await card(page, title).dragTo(cell(page, day(from + 1)));
  await expect(page.getByText(/^Reprogramada para el/)).toBeVisible();
  await expect(cell(page, day(from + 1)).locator(".pcard").filter({ hasText: title })).toContainText("15:00");
  await page.getByRole("button", { name: "Deshacer" }).click();
  await expect(cell(page, day(from)).locator(".pcard").filter({ hasText: title })).toBeVisible();
  expect(await page.evaluate(() => (window as never as { same?: boolean }).same)).toBe(true);
  await page.evaluate(async (id) => {                            // no deja tarjetas que tapen a las de la próxima corrida
    const token = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? "");
    await fetch("/api/content/" + id, { method: "DELETE", headers: { Accept: "application/json", "X-XSRF-TOKEN": token } });
  }, id);
});

test("PUB-05 el panel lateral muestra todo y permite enviar a aprobación, reprogramar, duplicar, copiar, cancelar y eliminar @adaptable", async ({ page }) => {
  await open(page, "disenador", "/app/calendario?vista=dia&fecha=" + day(25));
  const title = name("Panel");
  await seed(page, title, day(25));
  await page.reload();
  await card(page, title).click();
  const panel = page.getByRole("dialog", { name: title });
  for (const h of ["Redes y horario", "Texto", "Aprobación del cliente", "Historial"]) await expect(panel.getByRole("heading", { name: h })).toBeVisible();
  await expect(panel.getByText(/^Creada por Diego/)).toBeVisible();
  await expectNoHorizontalScroll(page);
  await expectAccessible(page);
  for (const b of await panel.locator(".dw-f .btn").all()) {      // ningún botón queda cortado
    const box = (await b.boundingBox())!;
    expect(box.x).toBeGreaterThanOrEqual(0);
    expect(box.x + box.width).toBeLessThanOrEqual(page.viewportSize()!.width);
  }

  await panel.getByRole("button", { name: "Enviar a aprobación" }).click();
  await expect(panel.locator(".dw-h")).toContainText("En aprobación");
  await panel.getByRole("button", { name: "Reprogramar" }).click();
  const move = page.getByRole("dialog", { name: "Reprogramar publicación" });
  await move.getByLabel("Hora").fill("16:30");
  await move.getByRole("button", { name: "Reprogramar" }).click();
  await expect(panel.getByText(/16:30/).first()).toBeVisible();

  await panel.getByRole("button", { name: "Duplicar" }).click();
  await expect(page.getByText(/^Copia creada como borrador/)).toBeVisible();
  await panel.getByRole("button", { name: "A otras marcas" }).click();
  await expect(page.getByRole("dialog").last()).toContainText("Clínica Sonríe");
  await page.keyboard.press("Escape");                            // cierra solo el diálogo de arriba
  await expect(panel).toBeVisible();

  await panel.getByRole("button", { name: "Cancelar publicación" }).click();
  await page.getByRole("button", { name: "Sí, cancelar" }).click();
  await expect(page.getByText("Publicación cancelada")).toBeVisible();
  await page.getByRole("button", { name: "Deshacer" }).click();
  await expect(card(page, title).filter({ hasText: "En aprobación" })).toBeVisible();   // vuelve al estado que tenía
});

test("PUB-05 eliminar pide confirmación y se puede deshacer; quien no tiene permiso no ve el botón", async ({ page, browser }) => {
  await open(page, "administrador", "/app/calendario?vista=dia&fecha=" + day(26));
  const title = name("Eliminar");
  const id = await seed(page, title, day(26));
  await page.reload();
  await card(page, title).click();
  await page.getByRole("dialog", { name: title }).getByRole("button", { name: "Eliminar" }).click();
  await page.getByRole("button", { name: "Sí, eliminar" }).click();
  await expect(card(page, title)).toHaveCount(0);
  await page.getByRole("button", { name: "Deshacer" }).click();
  await expect(card(page, title)).toBeVisible();

  const other = await (await browser.newContext()).newPage();
  await open(other, "analista", `/app/calendario?vista=dia&fecha=${day(26)}&abrir=${id}`);
  const panel = other.getByRole("dialog", { name: title });
  await expect(panel.getByRole("button", { name: "Duplicar" })).toBeVisible();
  await expect(panel.getByRole("button", { name: "Eliminar" })).toHaveCount(0);
  await other.context().close();
});

test("PUB-01, PUB-02 y PUB-03 crear con diseño, texto y hora por red, ver la vista previa, y volver a editar @adaptable", async ({ page }) => {
  await open(page, "disenador", `/app/publicar?fecha=${day(15)}&hora=11:00`);
  await page.getByLabel("Marca", { exact: true }).selectOption({ label: "Café Tunki" });
  const nets = page.getByRole("group", { name: "Publicar en" });
  await expect(nets.getByRole("button", { name: "Instagram" })).toHaveAttribute("aria-pressed", "true");
  await expect(nets.getByRole("button", { name: "Facebook" })).toHaveAttribute("aria-pressed", "true");
  await expectAccessible(page);
  await expectNoHorizontalScroll(page);

  await page.locator('input[type="file"]').setInputFiles([{ name: "uno.png", mimeType: "image/png", buffer: PNG }, { name: "dos.png", mimeType: "image/png", buffer: PNG }]);
  await expect(page.locator(".mt-list li")).toHaveCount(2);
  await page.getByRole("button", { name: "Mover dos antes" }).click();
  await expect(page.locator(".mt-list li").first()).toContainText("dos");

  const title = name("Editor");
  await page.getByLabel("Título interno (opcional)").fill(title);
  await page.getByLabel("Texto de la publicación").fill("Texto base para todas las redes. " + "Café de especialidad. ".repeat(10));
  await page.getByRole("button", { name: "Continuar" }).click();
  const tabs = page.getByRole("group", { name: "Texto por red" });
  await tabs.getByRole("button", { name: "Instagram" }).click();
  await page.getByLabel("Texto para Instagram").fill("Solo para Instagram ☕");
  await expect(page.locator("#ed-count")).toContainText("21 / 2");
  const preview = page.getByRole("region", { name: "Vista previa" });
  await expect(preview).toContainText("Solo para Instagram ☕");
  await preview.getByRole("button", { name: "Facebook" }).click();
  await expect(preview).toContainText("… más");                  // Facebook corta el texto en el celular
  await preview.getByRole("button", { name: "Escritorio" }).click();
  await expect(preview).toContainText("facebook.com");

  await page.getByRole("button", { name: "Continuar" }).click();
  await page.getByLabel("Misma fecha y hora para todas las redes").uncheck({ force: true });
  await page.getByLabel("Hora en Facebook").fill("12:30");
  await expectAccessible(page);
  await page.getByRole("button", { name: "Continuar" }).click();
  await expect(page.getByRole("heading", { name: "Paso 4 de 4: Confirmación" })).toBeFocused();   // «Continuar» nunca envía por accidente
  await expectNoHorizontalScroll(page);
  await expectAccessible(page);
  await page.getByRole("button", { name: "Enviar a aprobación" }).click();
  await expect(page.getByText("Enviada al cliente para aprobación")).toBeVisible();

  await page.goto("/app/calendario?vista=dia&fecha=" + day(15));
  await expect(card(page, title)).toHaveCount(2);                 // una tarjeta por hora distinta
  await card(page, title).first().click();
  await page.getByRole("dialog", { name: title }).getByRole("link", { name: "Editar" }).click();
  await expect(page.getByRole("heading", { level: 1, name: "Editar publicación" })).toBeVisible();
  await expect(page.getByText("se anula la aprobación actual")).toBeVisible();
  await expect(page.locator(".mt-list li")).toHaveCount(2);
  await step(page, "Programación");
  await expect(page.getByLabel("Hora en Facebook")).toHaveValue("12:30");
  await step(page, "Adaptar por red");
  await page.getByRole("group", { name: "Texto por red" }).getByRole("button", { name: /Instagram/ }).click();
  await expect(page.getByLabel("Texto para Instagram")).toHaveValue("Solo para Instagram ☕");
});

test("PUB-02 sin clave de IA se explica qué falta y no se cambia el texto; al llegar textos se pueden deshacer; y el límite de una red impide programar", async ({ page }) => {
  await open(page, "analista", "/app/publicar");
  await page.getByLabel("Marca", { exact: true }).selectOption({ label: "Café Tunki" });
  await expect(page.getByRole("group", { name: "Publicar en" }).getByRole("button", { name: "Instagram" })).toHaveAttribute("aria-pressed", "true");
  await page.getByLabel("Texto de la publicación").fill("Nuevo café de origen en nuestros locales.");
  const adapt = page.getByRole("button", { name: "Adaptar con IA a cada red" }), byAi = page.getByLabel("Contenido generado con IA (se etiqueta)");
  await adapt.click();
  await expect(page.getByText(/clave/).first()).toBeVisible();
  await expect(byAi).not.toBeChecked();
  // Solo se prueba la pantalla: la respuesta se intercepta aquí, no verifica al proveedor de IA.
  await page.route("**/api/content/adapt", (r) => r.fulfill({ json: { texts: { instagram: "Texto adaptado" }, demo: false } }));
  await adapt.click();
  await expect(page.getByText(/^Textos adaptados/)).toBeVisible();
  await expect(page.getByLabel("Contenido generado con IA (se etiqueta)")).toBeChecked();
  await page.getByRole("button", { name: "Deshacer" }).click();
  await expect(page.getByLabel("Contenido generado con IA (se etiqueta)")).not.toBeChecked();
  await step(page, "Adaptar por red");
  await page.getByRole("group", { name: "Texto por red" }).getByRole("button", { name: "Instagram" }).click();
  await page.getByLabel("Texto para Instagram").fill("a".repeat(2300));
  await page.getByRole("button", { name: "Enviar a aprobación" }).click();
  await expect(page.locator(".form-err")).toContainText("supera el límite en Instagram");
  await expect(page).toHaveURL(/publicar/);
});

test("PUB-03 TikTok exige privacidad y consentimiento antes de guardar", async ({ page }) => {
  await open(page, "analista", "/app/publicar");
  await page.getByLabel("Marca", { exact: true }).selectOption({ label: "Café Tunki" });
  await page.getByRole("group", { name: "Publicar en" }).getByRole("button", { name: "TikTok" }).click();
  await page.getByLabel("Texto de la publicación").fill("Video de prueba");
  await page.getByRole("button", { name: "Enviar a aprobación" }).click();
  await expect(page.locator(".form-err")).toContainText("quién puede ver el video");
  await page.getByLabel("Quién puede verlo").selectOption({ label: "Seguidores" });
  await page.getByLabel(/promociona una marca/).check();
  await page.getByRole("button", { name: "Enviar a aprobación" }).click();
  await expect(page.locator(".form-err")).toContainText("contenido de marca");
  await page.getByLabel("Tu marca", { exact: true }).check();
  await page.getByRole("button", { name: "Enviar a aprobación" }).click();
  await expect(page.locator(".form-err")).toContainText("falta aceptar");
});

test("EQP-04 importar un CSV: revisa cada fila, importa las válidas y se puede deshacer", async ({ page }) => {
  await open(page, "administrador", "/app/calendario?vista=dia&fecha=" + day(28));
  const text = name("Desde archivo");
  await page.getByRole("button", { name: "Importar CSV" }).click();
  const box = page.getByRole("dialog", { name: "Programar publicaciones desde un archivo" });
  await box.getByLabel("Archivo CSV").setInputFiles({ name: "parrilla.csv", mimeType: "text/csv", buffer: Buffer.from(`fecha,hora,marca,red,formato,texto,enlace del archivo\n${day(28)},10:00,Café Tunki,Instagram,Post,${text},\n${day(28)},11:00,Marca que no existe,Facebook,Post,Otra,\n`) });
  await expect(box).toContainText("2 filas · 1 válida · 1 con error");
  await box.getByRole("button", { name: "Importar 1 publicación" }).click();
  await expect(card(page, text)).toBeVisible();
  await page.getByRole("button", { name: "Deshacer" }).click();
  await expect(card(page, text)).toHaveCount(0);
});

test("PUB-04 lo que cambia otra persona aparece solo, sin recargar la página", async ({ page, browser }) => {
  test.slow();
  await open(page, "administrador", "/app/calendario?vista=dia&fecha=" + day(29));
  const other = await (await browser.newContext()).newPage();
  await open(other, "disenador", "/app/calendario?vista=dia");
  const title = name("De otra persona");
  await seed(other, title, day(29));
  await other.context().close();
  await expect(card(page, title)).toBeVisible({ timeout: 40_000 });
});

test("PUB-01, PUB-02 y PUB-05 contador en rojo, corte de Instagram en 125 y resultados de lo publicado rotulados como ejemplo", async ({ page }) => {
  await open(page, "administrador", "/app/publicar");
  await page.getByLabel("Marca", { exact: true }).selectOption({ label: "Café Tunki" });
  await step(page, "Adaptar por red");
  await page.getByRole("group", { name: "Texto por red" }).getByRole("button", { name: "Instagram" }).click();
  await page.getByLabel("Texto para Instagram").fill("b".repeat(2300));
  await expect(page.locator("#ed-count")).toHaveClass(/over/);
  await expect(page.getByRole("region", { name: "Vista previa" })).toContainText(new RegExp(`(^|[^b])b{125}… más`));
  await page.goto("/app/calendario?vista=lista&estado=published");
  await settle(page);
  await page.getByRole("button", { name: "Abrir Barista invitado" }).click();
  const results = page.getByRole("dialog").locator(".dw-sec").filter({ hasText: "Resultados" });
  for (const k of ["Alcance", "Interacciones", "Clics", "Guardados"]) await expect(results).toContainText(k);
  await expect(results).toContainText("Sin dato");                // la red no entrega clics: nunca se muestra un cero
  await expect(results).toContainText("Cuentas de ejemplo");
});
