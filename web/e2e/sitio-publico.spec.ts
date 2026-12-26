import { expect, test } from "@playwright/test";
import { expectAccessible, expectNoHorizontalScroll, settle } from "./helpers";

test.describe("Sitio público plannio.pe", () => {
  test("WEB-02 la raíz abre el sitio comercial (no el login) con propuesta de valor y llamadas a la acción @adaptable", async ({ page }) => {
    await page.goto("/");
    await expect(page).toHaveURL(/\/$/);
    await expect(page.getByRole("heading", { level: 1, name: "Todas las marcas de tu agencia, en un solo lugar." })).toBeVisible();
    await expect(page.getByRole("link", { name: "Ver planes y comprar" })).toBeVisible();
    await expect(page.getByRole("link", { name: "Ingresar" }).first()).toHaveAttribute("href", "/ingresar");
    for (const h of ["Qué trae Plannio", "Empieza a trabajar en una tarde", "Un plan para cada tamaño de agencia", "Te mostramos Plannio con tus propias marcas", "Preguntas frecuentes"]) {
      await expect(page.getByRole("heading", { name: h })).toBeVisible();
    }
    await expect(page.getByRole("link", { name: "Libro de Reclamaciones" })).toBeVisible();
    await expect(page.getByRole("link", { name: "Política de privacidad" }).last()).toBeVisible();
    await expectNoHorizontalScroll(page);
    await page.getByRole("button", { name: "Solo necesarias" }).click();
    await expectAccessible(page);
  });

  test("WEB-02 la portada muestra el producto en movimiento, se puede pausar y respeta a quien prefiere menos movimiento", async ({ page, browser }) => {
    await page.goto("/");
    await page.getByRole("button", { name: "Solo necesarias" }).click();
    const pause = page.getByRole("button", { name: "Pausar animación" });
    await expect(pause).toBeVisible();
    await pause.click();
    await expect(page.getByRole("button", { name: "Ver animación" })).toBeVisible();
    await expect(page.getByText("Marcas y cifras de ejemplo").first()).toBeVisible();
    const calm = await (await browser.newContext({ reducedMotion: "reduce" })).newPage();
    await calm.goto("/");
    await expect(calm.getByRole("heading", { level: 1 })).toBeVisible();
    expect(await calm.evaluate(() => document.getAnimations().filter((a) => a.playState === "running" && a.effect?.getTiming().iterations === Infinity).length)).toBe(0);
    await calm.context().close();
  });

  test("WEB-11 muestra los precios definidos: S/ 99, S/ 299 y S/ 599, y la marca adicional a S/ 20", async ({ page }) => {
    await page.goto("/precios");
    const cards = page.locator(".pp");
    await expect(cards).toHaveCount(3);
    await expect(cards.nth(0)).toContainText("Inicial");
    await expect(cards.nth(0).locator(".pp-price")).toContainText("99");
    await expect(cards.nth(0)).toContainText("3 marcas");
    await expect(cards.nth(0)).toContainText("2 usuarios");
    await expect(cards.nth(1).locator(".pp-price")).toContainText("299");
    await expect(cards.nth(1)).toContainText("10 marcas");
    await expect(cards.nth(1)).toContainText("5 usuarios");
    await expect(cards.nth(2).locator(".pp-price")).toContainText("599");
    await expect(cards.nth(2)).toContainText("25 marcas");
    await expect(cards.nth(2)).toContainText("Usuarios ilimitados");
    await expect(page.getByText("Marca adicional: S/ 20 al mes")).toBeVisible();
    await expect(page.getByRole("table")).toContainText("Marca blanca con dominio propio");
  });

  test("WEB-03 la vista por módulo cambia con clic y con teclado", async ({ page }) => {
    await page.goto("/#pub-mod");
    const tabs = page.getByRole("tab");
    await tabs.filter({ hasText: "Aprobaciones del cliente" }).click();
    await expect(page.getByRole("tabpanel").first()).toContainText("Aprobaciones del cliente");
    await page.keyboard.press("ArrowDown");
    await expect(tabs.filter({ hasText: "Reportes con tu marca" })).toHaveAttribute("aria-selected", "true");
  });

  test("WEB-07 no publica testimonios, cifras de clientes ni sellos que no sean reales", async ({ page }) => {
    await page.goto("/");
    await expect(page.getByText("Lo que dicen las agencias")).toHaveCount(0);
    await expect(page.locator("#pub-testi")).toHaveCount(0);
    const body = await page.locator("main").innerText();
    expect(body).not.toMatch(/\[Aquí va|\[Nombre y apellido\]|\[Producto 1\]|51900000000/);
  });

  test("WEB-05 y MKT-02 el formulario valida, ofrece horarios reales y confirma la demostración", async ({ page }) => {
    await page.goto("/#pub-demo");
    await page.getByRole("button", { name: "Solo necesarias" }).click();
    await page.getByRole("button", { name: "Confirmar demostración" }).click();
    await expect(page.getByRole("alert").filter({ hasText: "Escribe tu nombre." })).toBeVisible();
    const hours = page.getByRole("group", { name: "Hora" }).getByRole("button");
    await expect(hours.first()).toBeVisible();
    await hours.last().click();
    await page.getByLabel("Nombre y apellido").fill("Prueba E2E");
    await page.getByLabel("Correo", { exact: true }).fill(`e2e-${Date.now()}@agencia.test`);
    await page.getByRole("button", { name: "Confirmar demostración" }).click();
    await expect(page.getByRole("alert").filter({ hasText: "Debes aceptar la política de privacidad." })).toBeVisible();
    await page.locator("#dm-privacy").check();
    await page.getByRole("button", { name: "Confirmar demostración" }).click();
    await expect(page.getByRole("heading", { name: "¡Demostración agendada!" })).toBeVisible();
    await expect(page.getByText(/PLN-\d{4}/)).toBeVisible();
  });

  test("WEB-15 el Libro de Reclamaciones valida y entrega el número de hoja @adaptable", async ({ page }) => {
    await page.goto("/libro-de-reclamaciones");
    await page.getByRole("button", { name: "Solo necesarias" }).click();
    await expectAccessible(page);
    await expectNoHorizontalScroll(page);
    await page.getByRole("button", { name: "Enviar hoja de reclamación" }).click();
    await expect(page.getByText("Escribe tus nombres y apellidos.")).toBeVisible();
    await page.getByLabel("Nombres y apellidos *").fill("María Pérez Quispe");
    await page.getByLabel("Número de documento *").fill("45678912");
    await page.getByLabel("Domicilio *").fill("Av. Arequipa 123, Lima");
    await page.getByLabel("Correo electrónico *").fill("maria@ejemplo.test");
    await page.getByLabel("Descripción *").fill("Plan Agencia");
    await page.getByLabel("Detalle *").fill("No pude programar publicaciones durante dos días.");
    await page.getByLabel("Pedido del consumidor *").fill("Solicito la devolución proporcional.");
    await page.locator("#lr-confirm").check();
    await page.getByRole("button", { name: "Enviar hoja de reclamación" }).click();
    await expect(page.getByRole("heading", { name: "Hoja de reclamación registrada" })).toBeVisible();
    await expect(page.getByText(new RegExp(`${new Date().getFullYear()}-\\d{6}`))).toBeVisible();
  });

  test("WEB-12 la compra en 3 pasos marca el pago como DEMO y no pide datos de tarjeta", async ({ page }) => {
    await page.goto("/comprar?plan=pro");
    await page.getByRole("button", { name: "Solo necesarias" }).click();
    await expect(page.getByRole("button", { name: /^Pro/ })).toHaveAttribute("aria-pressed", "true");
    await expect(page.getByLabel("Resumen")).toContainText("S/ 599.00");
    await page.getByRole("button", { name: "Continuar" }).click();
    await page.getByLabel("Nombre de tu agencia").fill("Agencia E2E");
    await page.getByLabel("Tu nombre y apellido").fill("Persona E2E");
    await page.getByLabel("Correo de trabajo").fill(`compra-${Date.now()}@agencia.test`);
    await page.getByRole("button", { name: "Continuar" }).click();
    await expect(page.getByText("DEMO · pago simulado")).toBeVisible();
    await expect(page.getByText("No se te cobrará nada")).toBeVisible();
    await expect(page.locator('input[autocomplete^="cc-"], input[name*="card" i], input[name*="tarjeta" i]')).toHaveCount(0);
    await expectAccessible(page);
  });

  test("WEB-13/14 legales marcados como borrador y preferencias de cookies", async ({ page }) => {
    await page.goto("/legal/privacidad");
    await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
    await expect(page.getByRole("note")).toContainText("Borrador");
    await page.getByRole("button", { name: "Configurar" }).click();
    await page.getByLabel("Medición (visitas anónimas del sitio)").check();
    await page.getByRole("button", { name: "Guardar preferencias" }).click();
    await expect(page.getByRole("region", { name: "Aviso de cookies" })).toHaveCount(0);
    expect(await page.evaluate(() => localStorage.getItem("pln_cookies"))).toBe("necessary,measurement");
  });

  test("CMS-04/05/06 sitemap, robots, llms.txt y datos estructurados", async ({ page, request }) => {
    const sitemap = await (await request.get("/sitemap.xml")).text();
    expect(sitemap).toContain("/precios");
    expect(sitemap).not.toContain("/app/");
    const robots = await (await request.get("/robots.txt")).text();
    expect(robots).toMatch(/Disallow: \/app\//);
    expect(robots).toMatch(/Disallow: \/consola\//);
    expect(robots).toContain("Sitemap:");
    const llms = await (await request.get("/llms.txt")).text();
    expect(llms).toContain("# Plannio");
    expect(llms).toContain("Agencia: S/ 299");
    await page.goto("/");
    const ld = JSON.parse((await page.locator('script[type="application/ld+json"]').textContent()) ?? "[]");
    expect(ld.map((x: { "@type": string }) => x["@type"])).toEqual(expect.arrayContaining(["Organization", "SoftwareApplication", "FAQPage"]));
  });

  test("CMS-12 el chatbot responde con los planes publicados y deriva cuando no sabe", async ({ page }) => {
    await page.goto("/");
    await page.getByRole("button", { name: "Solo necesarias" }).click();
    await page.getByRole("button", { name: /¿Te ayudo\?/ }).click();
    await page.getByLabel("Tu pregunta").fill("¿Cuánto cuesta el plan?");
    await page.getByRole("button", { name: "Enviar" }).click();
    await expect(page.getByText("Fuente: Planes publicados")).toBeVisible();
    await page.getByLabel("Tu pregunta").fill("¿Integran con WeChat?");
    await page.getByRole("button", { name: "Enviar" }).click();
    await expect(page.getByText("No tengo esa respuesta en la información publicada.")).toBeVisible();
  });

  test("CAL-02 una dirección inexistente muestra la página 404", async ({ page }) => {
    const r = await page.goto("/no-existe-esta-pagina");
    expect(r?.status()).toBe(404);
    await expect(page.getByRole("heading", { name: "No encontramos esta página" })).toBeVisible();
    await settle(page);
  });
});
