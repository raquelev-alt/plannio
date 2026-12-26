import { expect, test, type Page } from "@playwright/test";
import { expectAccessible, expectNoHorizontalScroll, login, settle } from "./helpers";

// Resumen, conexiones, bandeja, reportes, biblioteca, campañas, marcas, tareas, equipo y portal. Escriben en la base demo: úsalas solo en desarrollo.
const D = "@demo.plannio.test";
const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAoAAAAKCAYAAACNMs+9AAAAFUlEQVR42mNk+M9Qz0AEYBxVSF+FABJADveWkH6oAAAAAElFTkSuQmCC", "base64");
const name = (t: string) => `${t} ${Date.now()}${Math.floor(Math.random() * 1000)}`;
async function open(page: Page, who: string, path: string) { await login(page, who + D); await page.goto(path); await settle(page); }

test("MET-02 el resumen cambia de indicador y de periodo, y el gráfico se lee con teclado y en tabla", async ({ page }) => {
  await open(page, "analista", "/app/resumen");
  await page.getByRole("button", { name: /^Interacciones/ }).click();
  await expect(page.getByRole("heading", { name: "Interacciones por día" })).toBeVisible();
  await page.getByRole("group", { name: "Periodo" }).getByRole("button", { name: "7 días" }).click();
  await settle(page);
  const chart = page.getByRole("img", { name: /últimos 7 días/ });
  await chart.focus();
  await page.keyboard.press("ArrowLeft");
  await expect(page.locator(".tr-tip")).toBeVisible();
  await page.getByRole("button", { name: "Ver tabla" }).click();
  await expect(page.getByRole("region", { name: "Interacciones por día" }).locator("tbody tr")).toHaveCount(7);
  await expectAccessible(page);
});

test("CON-01 conectar y desconectar una red pide confirmación y avisa que es DEMO", async ({ page }) => {
  await login(page, "administrador" + D);
  const brand = await page.evaluate(async () => (await (await fetch("/api/brands", { headers: { Accept: "application/json" } })).json()).data.find((b: { name: string }) => b.name === "Inmobiliaria Pachacámac").id);
  await page.goto("/app/conexiones?marca=" + brand);
  await settle(page);
  await page.getByRole("button", { name: "Conectar TikTok" }).click();
  const ask = page.getByRole("dialog", { name: "Conectar TikTok" });
  await expect(ask).toContainText("No se abrirá la red real");
  await expectAccessible(page);
  await ask.getByRole("button", { name: "Conectar cuentas de prueba" }).click();
  const all = page.getByRole("button", { name: /^Desconectar .* de TikTok$/ }), off = all.first();
  await expect(off).toBeVisible();
  const count = await all.count();                               // el conector de prueba entrega dos cuentas
  await off.click();
  await page.getByRole("dialog").getByRole("button", { name: "Volver" }).click();
  await expect(off).toBeVisible();                               // cancelar no desconecta
  for (let left = count; left > 0; left--) {
    await off.click();
    await page.getByRole("button", { name: "Sí, desconectar" }).click();
    await expect(all).toHaveCount(left - 1);
  }
  await expect(page.getByRole("button", { name: "Conectar TikTok" })).toBeVisible();
});

test("INB-02 e INB-03 abrir, asignar, responder en DEMO, cerrar y reabrir una conversación @adaptable", async ({ page }) => {
  await open(page, "analista", "/app/bandeja");
  await page.getByRole("group", { name: "Estado" }).getByRole("button", { name: /^Cerradas/ }).click();
  await settle(page);
  await page.getByRole("region", { name: "Conversaciones" }).getByRole("listitem").first().getByRole("button").click();
  const chat = page.getByRole("region", { name: "Conversación", exact: true });
  await expect(chat.getByRole("log")).toBeVisible();
  await expectNoHorizontalScroll(page);
  await expectAccessible(page);
  await chat.getByRole("button", { name: "Reabrir" }).click();
  await expect(chat.getByText("no se envía a")).toBeVisible();
  const text = name("Gracias por escribirnos");
  await chat.getByLabel("Tu respuesta").fill(text);
  await chat.getByRole("button", { name: "Responder" }).click();
  await expect(chat.getByRole("log")).toContainText(text);
  await chat.getByLabel("Asignar a").selectOption({ label: "Diego Diseñador" });
  await expect(page.getByText("Conversación asignada")).toBeVisible();
  await expect(chat.getByLabel("Asignar a")).toBeEnabled();
  await chat.getByLabel("Asignar a").selectOption({ label: "Sin asignar" });
  await expect(page.getByText("Conversación sin asignar")).toBeVisible();
  await chat.getByRole("button", { name: "Cerrar conversación" }).click();
  await expect(chat.getByRole("button", { name: "Reabrir" })).toBeVisible();
});

test("REP-01 y POR-02 agencia y cliente ven los resultados del periodo; el cliente solo su marca @adaptable", async ({ page, browser }) => {
  await open(page, "analista", "/app/reportes");
  await expect(page.getByRole("heading", { name: "Resultados de todas las marcas" })).toBeVisible();
  await page.getByLabel("Marca", { exact: true }).selectOption({ label: "Clínica Sonríe" });
  await expect(page.getByRole("heading", { name: "Resultados de Clínica Sonríe" })).toBeVisible();
  await settle(page);
  await expect(page.getByRole("region", { name: "Resultados por marca" })).toHaveCount(0);
  await expectNoHorizontalScroll(page);
  await page.emulateMedia({ media: "print" });                    // la hoja impresa no lleva el menú ni los botones
  await expect(page.locator(".side")).toBeHidden();
  await expect(page.getByRole("button", { name: /Imprimir/ })).toBeHidden();
  const client = await (await browser.newContext({ viewport: page.viewportSize() })).newPage();
  await open(client, "cliente.lector", "/portal/reportes");
  await expect(client.getByRole("heading", { name: "Resultados de Café Tunki" })).toBeVisible();
  expect(await client.locator("main").innerText()).not.toContain("Clínica Sonríe");
  await expectNoHorizontalScroll(client);
  await expectAccessible(client);
  await client.context().close();
});

test("MED-01 a MED-03 subir, buscar, usar en una publicación y eliminar un archivo", async ({ page }) => {
  await open(page, "disenador", "/app/biblioteca");
  const file = name("foto");
  await page.getByLabel("Elegir archivos para subir").setInputFiles({ name: file + ".png", mimeType: "image/png", buffer: PNG });
  await page.getByRole("dialog", { name: "¿De qué marca son?" }).getByRole("button", { name: "Café Tunki" }).click();
  await page.getByLabel("Buscar por nombre").fill(file);
  const item = page.locator(".lb-i").filter({ hasText: file });
  await expect(item).toContainText("Sin usar");
  await item.click();
  await expectAccessible(page);
  await page.getByRole("dialog").getByRole("link", { name: "Crear publicación" }).click();
  await expect(page.locator(".mt-list li")).toContainText(file);
  await page.goto("/app/biblioteca");
  await page.getByLabel("Buscar por nombre").fill(file);
  await item.click();
  await page.getByRole("button", { name: /^Eliminar/ }).click();
  await expect(item).toHaveCount(0);
});

test("CRE-06 y MAR-02 editar una campaña y una marca conserva los cambios", async ({ page }) => {
  await open(page, "administrador", "/app/campanas");
  await page.getByRole("button", { name: "Editar Verano con café" }).click();
  const goal = name("Llenar los tres locales");
  await page.getByLabel("Objetivo (opcional)").fill(goal);
  await page.getByRole("button", { name: "Guardar cambios" }).click();
  await expect(page.locator(".cp").filter({ hasText: "Verano con café" })).toContainText(goal);
  await page.getByRole("button", { name: "Nueva campaña" }).click();
  await page.getByRole("dialog").getByLabel("Marca", { exact: true }).selectOption({ label: "Café Tunki" });
  await page.getByLabel("Nombre", { exact: true }).fill("Prueba");
  await page.getByLabel("Termina").fill("2020-01-01");
  await page.getByRole("button", { name: "Crear campaña" }).click();
  await expect(page.getByText("no puede terminar antes de empezar")).toBeVisible();
  await page.keyboard.press("Escape");

  await page.goto("/app/marcas");
  for (const sector of ["Cafetería de especialidad", "Cafetería · 3 locales"]) {
    await page.getByRole("button", { name: "Editar Café Tunki" }).click();
    await page.getByLabel("Rubro (opcional)").fill(sector);
    await page.getByRole("button", { name: "Guardar cambios" }).click();
    await expect(page.locator(".bcard").filter({ hasText: "Café Tunki" })).toContainText(sector);
  }
});

test("EQP-01 crear, mover, editar y eliminar una tarea", async ({ page }) => {
  await open(page, "disenador", "/app/tareas");
  const title = name("Revisar textos");
  await page.getByRole("button", { name: "Nueva tarea en En curso" }).click();
  await page.getByLabel("Título").fill(title);
  await page.getByRole("button", { name: "Crear tarea" }).click();
  await expect(page.getByRole("region", { name: "En curso" })).toContainText(title);
  await page.getByLabel(`Mover «${title}» a`).selectOption({ label: "Hecho" });
  await expect(page.getByRole("region", { name: "Hecho" })).toContainText(title);
  await page.getByRole("button", { name: "Editar " + title }).click();
  await page.getByRole("dialog").getByRole("button", { name: "Eliminar" }).click();
  await page.getByRole("button", { name: "Sí, eliminar" }).click();
  await expect(page.getByText(title)).toHaveCount(0);
});

test("USR-02 cambiar el acceso de una persona a una marca y dejarlo como estaba", async ({ page }) => {
  await open(page, "admin", "/app/usuarios");
  const edit = async (label: string) => {
    await page.getByRole("button", { name: "Editar a Diego Diseñador" }).click();
    const box = page.getByRole("dialog", { name: "Permisos de Diego Diseñador" }), sel = box.getByLabel("Academia Nova");
    const before = await sel.locator("option:checked").innerText();
    await sel.selectOption({ label: label || before });
    await box.getByRole("button", { name: "Guardar cambios" }).click();
    await expect(box).toHaveCount(0);
    return before;
  };
  const before = await edit("Solo ver");
  expect(await edit(before)).toBe("Solo ver");
});

test("POR-01 el resumen del cliente avisa lo que espera su respuesta y lleva a aprobar @adaptable", async ({ page }) => {
  await open(page, "cliente.aprobador", "/portal/resumen");
  await page.getByRole("link", { name: /esperan? tu aprobación/ }).click();
  await expect(page).toHaveURL(/\/portal\/aprobar/);
  await settle(page);
  await expect(page.locator(".appr").first().locator("img, .th-blank, video").first()).toBeVisible();
  await expectNoHorizontalScroll(page);
  await expectAccessible(page);
});
