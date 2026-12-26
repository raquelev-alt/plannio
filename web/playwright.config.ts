import { defineConfig, devices } from "@playwright/test";

// Pruebas de extremo a extremo con Playwright + axe-core. Requieren la API y la web levantadas con los datos demo:
//   api:  php artisan db:seed && php artisan serve --port=8000
//   web:  npm run build && npm run start
export default defineConfig({
  testDir: "./e2e",
  timeout: 45_000,
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [["list"], ["html", { open: "never", outputFolder: "playwright-report" }]],
  use: { baseURL: process.env.E2E_BASE_URL ?? "http://localhost:3000", locale: "es-PE", timezoneId: "America/Lima", screenshot: "only-on-failure", trace: "retain-on-failure" },
  projects: [
    { name: "escritorio-1440", use: { ...devices["Desktop Chrome"], viewport: { width: 1440, height: 900 } } },
    { name: "tableta-768", use: { ...devices["Desktop Chrome"], viewport: { width: 768, height: 1024 } }, grep: /@adaptable/ },
    { name: "celular-390", use: { ...devices["Desktop Chrome"], viewport: { width: 390, height: 844 }, hasTouch: true, isMobile: true }, grep: /@adaptable/ },
  ],
});
