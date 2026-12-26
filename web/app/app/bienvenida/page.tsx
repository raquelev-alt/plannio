"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { useAction } from "@/components/ui";
import { api } from "@/lib/api";

const STEPS: [string, string, string, string][] = [
  ["Logo y color de tu agencia", "Así te verán tus clientes en su portal y en los reportes.", "/app/configuracion", "Ir a marca blanca"],
  ["Crea tu primera marca", "Cada cliente puede tener una o varias marcas.", "/app/marcas", "Crear una marca"],
  ["Conecta las redes", "Conéctalas tú o envía un enlace seguro a tu cliente.", "/app/conexiones", "Ir a conexiones"],
  ["Invita a tu equipo y a tu cliente", "Cada persona con su rol y sus marcas.", "/app/usuarios", "Invitar personas"],
];

// ONB-01 · Recorrido de bienvenida en 4 pasos con progreso (se guarda en la agencia).
export default function Bienvenida() {
  const { me, reload } = useSession();
  const { run } = useAction();
  const router = useRouter();
  const [step, setStep] = useState(Math.min(me.current!.onboarding_step, 4));
  const go = (n: number) => { setStep(Math.min(n, 4)); void run(() => api("/settings/onboarding", { method: "PUT", body: { step: n } }).then(reload)); };
  return (
    <>
      <PageHead title="Te damos la bienvenida a Plannio" text="Cuatro pasos para dejar tu agencia lista. Puedes volver cuando quieras." />
      <section className="panel">
        <ol className="steps">{STEPS.map(([t], i) => <li key={t} className={step === i + 1 ? "cur" : step > i + 1 ? "done" : ""} aria-current={step === i + 1 ? "step" : undefined}><span>{i + 1}</span>{t}</li>)}</ol>
        <h2>{STEPS[step - 1]![0]}</h2><p className="muted">{STEPS[step - 1]![1]}</p>
        <div className="row-actions">
          <Link className="btn primary" href={STEPS[step - 1]![2]}>{STEPS[step - 1]![3]}</Link>
          {step > 1 && <button className="btn" onClick={() => go(step - 1)}>Atrás</button>}
          {step < 4 ? <button className="btn" onClick={() => go(step + 1)}>Siguiente paso</button> : <button className="btn" onClick={() => { go(5); router.push("/app/resumen"); }}>Terminar</button>}
        </div>
      </section>
    </>
  );
}
