"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { PageHead } from "@/components/shell";
import { useSession } from "@/components/session";
import { Icon, useAction } from "@/components/ui";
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
      <ol className="wel">{STEPS.map(([t, text, href, action], i) => {
        const n = i + 1, state = step === n ? "cur" : step > n ? "done" : "";
        return (
          <li key={t} className={state} aria-current={step === n ? "step" : undefined}>
            <span className="wel-n">{state === "done" ? <Icon name="check" size={20} /> : n}</span>
            <div className="grow"><h2>{t}</h2><p>{text}</p>
              {step === n && <div className="row-actions"><Link className="btn primary" href={href}>{action}</Link>{n > 1 && <button className="btn" onClick={() => go(n - 1)}>Atrás</button>}{n < 4 ? <button className="btn" onClick={() => go(n + 1)}>Siguiente paso</button> : <button className="btn" onClick={() => { go(5); router.push("/app/resumen"); }}>Terminar</button>}</div>}
            </div>
          </li>
        );
      })}</ol>
    </>
  );
}
