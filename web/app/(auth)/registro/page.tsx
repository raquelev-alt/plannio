import type { Metadata } from "next";
import { SitePage } from "@/components/site/chrome";
import { PlansRetry } from "@/components/site/plans-retry";
import { Signup } from "@/components/site/signup";
import { getSite } from "@/lib/site-server";

export const metadata: Metadata = { title: "Crea tu cuenta", robots: { index: false } };

// ACC-04 · Registro de una agencia nueva en 3 pasos.
export default async function Registro() {
  const site = await getSite();
  return <SitePage site={site}>{site ? <Signup plans={site.plans} mode="register" /> : <PlansRetry />}</SitePage>;
}
