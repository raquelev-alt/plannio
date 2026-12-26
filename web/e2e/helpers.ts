import AxeBuilder from "@axe-core/playwright";
import { expect, type Page } from "@playwright/test";

// Contraseña de las cuentas demo: viene del entorno (la misma PLANNIO_DEMO_PASSWORD de la API), no del código.
export const DEMO_PASSWORD = process.env.PLANNIO_DEMO_PASSWORD ?? "";

export async function login(page: Page, email: string) {
  expect(DEMO_PASSWORD, "Define PLANNIO_DEMO_PASSWORD para las pruebas E2E").not.toBe("");
  await page.goto("/ingresar");
  await page.getByLabel("Correo").fill(email);
  await page.getByLabel("Contraseña").fill(DEMO_PASSWORD);
  await page.getByRole("button", { name: "Ingresar" }).click();
  await page.waitForURL((u) => !u.pathname.startsWith("/ingresar"));
}

/** CAL-03: sin violaciones serias ni críticas de WCAG 2.2 AA. */
export async function expectAccessible(page: Page) {
  // El contraste se mide con la pantalla quieta: a mitad de una entrada los textos aún son traslúcidos.
  await page.evaluate(() => Promise.allSettled(document.getAnimations().filter((a) => a.playState === "running" && a.effect?.getTiming().iterations !== Infinity).map((a) => a.finished)));
  const r = await new AxeBuilder({ page: page as never }).withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa", "wcag22aa"]).analyze();
  const bad = r.violations.filter((v) => v.impact === "serious" || v.impact === "critical");
  expect(bad.map((v) => `${v.id} (${v.impact}): ${v.nodes.slice(0, 3).map((n) => n.target.join(" ")).join(" | ")}`), "violaciones serias o críticas de accesibilidad").toEqual([]);
}

/** CAL-04: sin desplazamiento horizontal. */
export async function expectNoHorizontalScroll(page: Page) {
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow, "desplazamiento horizontal en píxeles").toBeLessThanOrEqual(0);
}

export async function settle(page: Page) {
  await page.waitForLoadState("networkidle");
  await expect(page.locator('[aria-busy="true"]')).toHaveCount(0);
}
