import { PageHead } from "@/components/shell";
import { BlockedFlag } from "@/components/ui";

// POR-02 / REP-14 · Reportes del cliente: pendiente (depende del motor de reportes, historias REP-01 a REP-15).
export default function PortalReportes() {
  return (
    <>
      <PageHead title="Reportes" text="Aquí verás los reportes que tu agencia prepare para tus marcas." />
      <section className="panel"><p><BlockedFlag>Pendiente de desarrollo</BlockedFlag></p><p>Los reportes en pantalla y en PDF aún no están disponibles en esta versión. Mientras tanto, tus resultados del periodo están en el Resumen.</p></section>
    </>
  );
}
