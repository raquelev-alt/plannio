import next from "eslint-config-next";

const config = [
  ...next,
  {
    rules: {
      // Varias pantallas leen el navegador (URL, almacenamiento local, tamaño de pantalla) después de montar para no
      // romper la hidratación del HTML del servidor. Esa lectura única dentro de un efecto es intencional.
      "react-hooks/set-state-in-effect": "off",
    },
  },
  { ignores: [".next/**", "node_modules/**", "playwright-report/**", "test-results/**", "components/site/gen/**", "next-env.d.ts"] },
];

export default config;
