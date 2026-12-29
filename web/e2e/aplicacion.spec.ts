import { expect, test, type Page } from "@playwright/test";
import { expectAccessible, expectNoHorizontalScroll, login, settle } from "./helpers";

const D = "@demo.plannio.test";

async function menu(page: Page): Promise<string[]> {
  return (await page.locator(".side .nav a span").allInnerTexts()).map((s) => s.trim());
}

test.describe("Acceso", () => {
  test("ACC-01 valida el correo, da un error genérico y lleva a cada rol a su inicio @adaptable", async ({ page }) => {
    await page.goto("/ingresar");
    await expectAccessible(page);
    await expectNoHorizontalScroll(page);
    await page.getByLabel("Correo").fill("no-es-correo");
    await page.getByLabel("Contraseña").fill("x");
    await page.getByRole("button", { name: "Ingresar" }).click();
    await expect(page.locator("#au-err")).toHaveText("Escribe un correo válido");
    await expect(page.getByLabel("Correo")).toBeFocused();
    await page.getByLabel("Correo").fill("admin" + D);
    await page.getByLabel("Contraseña").fill("incorrecta-123");
    await page.getByRole("button", { name: "Ingresar" }).click();
    await expect(page.locator("#au-err")).toHaveText("Correo o contraseña incorrectos");
  });

  for (const [email, home] of [["admin", "/app/resumen"], ["cliente.aprobador", "/portal/resumen"], ["superadmin", "/consola/agencias"]] as const) {
    test(`ACC-01 ${email} llega a ${home}`, async ({ page }) => {
      await login(page, email + D);
      await expect(page).toHaveURL(new RegExp(home + "$"));
    });
  }

  test("sin sesión, la aplicación redirige a ingresar", async ({ page }) => {
    await page.goto("/app/resumen");
    await expect(page).toHaveURL(/\/ingresar\?volver=/);
  });
});

test.describe("Agencia", () => {
  test("MET-02 el resumen muestra pendientes, marcas y avisa que hay cuentas de ejemplo @adaptable", async ({ page }) => {
    await login(page, "admin" + D);
    await settle(page);
    await expect(page.getByRole("heading", { level: 1 })).toContainText("Hola,");
    await expect(page.getByText("por aprobar del cliente")).toBeVisible();
    await expect(page.getByText("Cuentas de ejemplo").filter({ visible: true }).first()).toBeVisible();
    await expect(page.getByRole("region", { name: "Marcas" })).toContainText("Café Tunki");
    await expectNoHorizontalScroll(page);
    await expectAccessible(page);
  });

  test("USR-04 el menú cambia según el rol: dueño, administrador, analista y diseñador ven cosas distintas", async ({ browser }) => {
    const seen: Record<string, string[]> = {};
    for (const who of ["admin", "administrador", "analista", "disenador"]) {
      const ctx = await browser.newContext();
      const page = await ctx.newPage();
      await login(page, who + D);
      await settle(page);
      seen[who] = await menu(page);
      await ctx.close();
    }
    expect(seen.admin).toEqual(expect.arrayContaining(["Usuarios y permisos", "Plan y facturación", "Configuración"]));
    expect(seen.administrador).toContain("Usuarios y permisos");
    expect(seen.administrador).not.toContain("Plan y facturación");
    expect(seen.analista).toEqual(expect.arrayContaining(["Análisis con IA", "Accesos por vencer", "Meta Ads"]));
    expect(seen.analista).not.toContain("Usuarios y permisos");
    expect(seen.disenador).toEqual(expect.arrayContaining(["Publicar", "Calendario", "Biblioteca"]));
    expect(seen.disenador).not.toContain("Accesos por vencer");
    expect(seen.disenador).not.toContain("Meta Ads");
    expect(new Set(Object.values(seen).map((m) => m.join("|"))).size).toBe(4);
  });

  test("CAL-02 una sección sin permiso muestra «sin permiso» aunque se escriba la dirección", async ({ page }) => {
    await login(page, "disenador" + D);
    await page.goto("/app/usuarios");
    await expect(page.getByRole("heading", { name: "No tienes permiso para ver esto" })).toBeVisible();
    await page.goto("/consola/agencias");
    await expect(page.getByRole("heading", { name: "No tienes permiso para ver esto" })).toBeVisible();
  });

  test("PUB-01 y PUB-04 crear una publicación, verla en el calendario y cancelarla con «Deshacer»", async ({ page }) => {
    const title = "Prueba E2E " + Date.now();
    await login(page, "disenador" + D);
    await page.goto("/app/publicar");
    await settle(page);
    await page.getByLabel("Título interno (opcional)").fill(title);
    await page.getByLabel("Texto de la publicación").fill("Texto de la publicación de prueba.");
    await page.getByRole("button", { name: "Guardar borrador" }).click();
    await expect(page).toHaveURL(/\/app\/calendario/);
    await page.getByRole("button", { name: "Lista" }).click();
    await page.getByRole("button", { name: "Abrir " + title }).click();
    const dialog = page.getByRole("dialog");
    await expect(dialog).toContainText(title);
    await expect(dialog.getByRole("button", { name: "Cerrar" })).toBeVisible();
    await dialog.getByRole("button", { name: "Cancelar publicación" }).click();
    await page.getByRole("button", { name: "Sí, cancelar" }).click();
    await expect(page.getByText("Publicación cancelada")).toBeVisible();
    await expect(page.getByRole("dialog")).toHaveCount(0);
    await page.getByRole("button", { name: "Deshacer" }).click();
    await page.getByRole("button", { name: "Abrir " + title }).click();
    await page.keyboard.press("Escape");                       // el panel se cierra con Escape
    await expect(page.getByRole("dialog")).toHaveCount(0);
  });

  test("CAL-03 pantallas principales de la agencia sin violaciones serias de accesibilidad", async ({ page }) => {
    await login(page, "admin" + D);
    for (const path of ["/app/marcas", "/app/calendario", "/app/tareas", "/app/usuarios", "/app/conexiones", "/app/publicar", "/app/facturacion", "/app/configuracion", "/app/cola", "/app/perfil", "/app/pendiente/meta-ads", "/app/biblioteca", "/app/campanas", "/app/bandeja", "/app/reportes", "/app/ia", "/app/accesos", "/app/bienvenida"]) {
      await page.goto(path);
      await settle(page);
      await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
      await expectAccessible(page);
    }
  });

  test("CAL-04 las pantallas de la agencia no tienen desplazamiento horizontal @adaptable", async ({ page }) => {
    await login(page, "admin" + D);
    for (const path of ["/app/marcas", "/app/calendario", "/app/tareas", "/app/usuarios", "/app/conexiones", "/app/publicar", "/app/biblioteca", "/app/campanas", "/app/bandeja", "/app/reportes", "/app/configuracion", "/app/facturacion", "/app/perfil", "/app/ia", "/app/bienvenida"]) {
      await page.goto(path);
      await settle(page);
      await expectNoHorizontalScroll(page);
    }
  });

  test("CAL-01 si la API falla, la pantalla muestra el error con «Reintentar» y se recupera", async ({ page }) => {
    await login(page, "admin" + D);
    let fail = true;
    await page.route("**/api/brands", (route) => (fail ? route.fulfill({ status: 500, contentType: "application/json", body: '{"message":"Ocurrió un error inesperado. Inténtalo de nuevo."}' }) : route.continue()));
    await page.goto("/app/marcas");
    await expect(page.getByRole("heading", { name: "No pudimos cargar esta información" })).toBeVisible();
    fail = false;
    await page.getByRole("button", { name: "Reintentar" }).click();
    await expect(page.locator(".bcard").filter({ hasText: "Café Tunki" })).toBeVisible();
  });
});

test.describe("Portal del cliente", () => {
  test("POR-01 y POR-03 el cliente solo ve su marca; en el celular usa la barra inferior @adaptable", async ({ page, viewport }) => {
    await login(page, "cliente.aprobador" + D);
    await settle(page);
    await expect(page.getByText("Café Tunki").first()).toBeVisible();
    const text = await page.locator("main").innerText();
    for (const other of ["Clínica Sonríe", "Ferretería El Maestro", "Academia Nova", "Inmobiliaria Pachacámac"]) expect(text).not.toContain(other);
    const bottom = page.getByRole("navigation", { name: "Secciones del portal" });
    if ((viewport?.width ?? 1440) <= 860) {
      await expect(bottom).toBeVisible();
      await expect(page.locator(".side .nav")).toBeHidden();
      expect(await bottom.evaluate((el) => getComputedStyle(el).position)).toBe("fixed");
      await bottom.getByRole("link", { name: /Aprobaciones/ }).click();
      await expect(page).toHaveURL(/\/portal\/aprobar/);
    } else {
      await expect(bottom).toBeHidden();
    }
    await expectNoHorizontalScroll(page);
    await expectAccessible(page);
  });

  test("USR-04 el cliente de solo lectura ve «sin permiso» en Por aprobar y no entra a la aplicación de la agencia", async ({ page }) => {
    await login(page, "cliente.lector" + D);
    await page.goto("/portal/aprobar");
    await expect(page.getByRole("heading", { name: "No tienes permiso para ver esto" })).toBeVisible();
    await page.goto("/app/resumen");
    await expect(page.getByRole("heading", { name: "No tienes permiso para ver esto" })).toBeVisible();
  });

  test("APR-01 y APR-02 el aprobador puede pedir cambios con comentario obligatorio", async ({ page }) => {
    await login(page, "cliente.aprobador" + D);
    await page.goto("/portal/aprobar");
    await settle(page);
    await expect(page.getByRole("heading", { name: "Por aprobar" })).toBeVisible();
    const first = page.locator(".appr").first();
    await expect(first.getByRole("button", { name: /^Aprobar/ })).toBeVisible();
    await first.getByRole("button", { name: /^Pedir cambios/ }).click();
    await expect(first.getByRole("button", { name: "Enviar pedido de cambios" })).toBeDisabled();
    await first.getByLabel("¿Qué debe cambiar la agencia?").fill("Por favor cambien la foto principal.");
    await expect(first.getByRole("button", { name: "Enviar pedido de cambios" })).toBeEnabled();
    await first.getByRole("button", { name: "Cancelar" }).click();
    await expectAccessible(page);
  });
});

test.describe("Consola de la plataforma", () => {
  test("PLA-01 cada rol de plataforma ve un menú distinto y el auditor no tiene botones de cambio", async ({ browser }) => {
    const seen: Record<string, string[]> = {};
    for (const who of ["superadmin", "soporte", "finanzas", "comercial", "tecnico", "auditor"]) {
      const ctx = await browser.newContext();
      const page = await ctx.newPage();
      await login(page, who + D);
      await page.waitForURL(/\/consola\//);
      await page.waitForLoadState("networkidle");
      seen[who] = await menu(page);
      if (who === "auditor") {
        await page.goto("/consola/planes");
        await settle(page);
        await expect(page.getByRole("region", { name: "Planes" })).toBeVisible();
        await expect(page.getByRole("button", { name: /Editar/ })).toHaveCount(0);
      }
      await ctx.close();
    }
    expect(seen.soporte).toEqual(expect.arrayContaining(["Agencias", "Reclamaciones", "Solicitudes"]));
    expect(seen.soporte).not.toContain("Planes y precios");
    expect(seen.finanzas).toEqual(expect.arrayContaining(["Planes y precios", "Cupones"]));
    expect(seen.finanzas).not.toContain("Reclamaciones");
    expect(seen.comercial).toEqual(expect.arrayContaining(["Página de inicio", "Solicitudes", "Agenda de demos"]));
    expect(seen.tecnico).toEqual(expect.arrayContaining(["Integraciones", "Conexión con el CRM"]));
    expect(seen.tecnico).not.toContain("Agencias");
    expect(seen.superadmin).toContain("Equipo y roles");
    // Los cinco roles operativos ven menús distintos. El auditor ve todo, igual que el superadministrador, pero sin botones de cambio
    // (y la API le rechaza cualquier cambio: ver ConsolaTest «el auditor lee todo y no puede cambiar nada»).
    const { auditor, ...operativos } = seen;
    expect(new Set(Object.values(operativos).map((m) => m.join("|"))).size).toBe(5);
    expect(auditor).toEqual(seen.superadmin);
  });

  test("OPE-01 y OPE-03 agencias con datos agregados e estado real de las integraciones, accesibles @adaptable", async ({ page }) => {
    await login(page, "superadmin" + D);
    await settle(page);
    await expect(page.getByRole("heading", { name: "Agencias" })).toBeVisible();
    await expect(page.getByRole("region", { name: "Agencias" })).toContainText("Agencia Demo");
    await expectNoHorizontalScroll(page);
    await expectAccessible(page);
    for (const path of ["/consola/integraciones", "/consola/planes", "/consola/equipo", "/consola/sitio", "/consola/crm", "/consola/agenda", "/consola/reclamaciones"]) {
      await page.goto(path);
      await settle(page);
      await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
      await expectNoHorizontalScroll(page);
      await expectAccessible(page);
    }
    await page.goto("/consola/integraciones");
    await expect(page.getByText(/Falta|Sin configurar|Pendiente/).first()).toBeVisible();
    await expect(page.getByText("Conector de prueba")).toHaveCount(0);
  });

  test("el personal de la plataforma no entra a la aplicación de una agencia", async ({ page }) => {
    await login(page, "soporte" + D);
    await page.goto("/app/resumen");
    await expect(page.getByRole("heading", { name: "No tienes permiso para ver esto" })).toBeVisible();
    await page.goto("/consola/planes");
    await expect(page.getByRole("heading", { name: "No tienes permiso para ver esto" })).toBeVisible();
  });
});
