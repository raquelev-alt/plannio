import type { Metadata } from "next";
import { SitePage } from "@/components/site/chrome";
import { PlansRetry } from "@/components/site/plans-retry";
import { Signup } from "@/components/site/signup";
import { getSite } from "@/lib/site-server";

export const metadata: Metadata = { title: "Comprar", robots: { index: false }, alternates: { canonical: "/comprar" } };

export default async function Comprar() {
  const site = await getSite();
  return <SitePage site={site}>{site ? <Signup plans={site.plans} mode="buy" /> : <PlansRetry />}</SitePage>;
}
