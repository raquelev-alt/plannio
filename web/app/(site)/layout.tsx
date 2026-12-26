import { ToastProvider } from "@/components/ui";

export default function SiteLayout({ children }: { children: React.ReactNode }) {
  return <ToastProvider>{children}</ToastProvider>;
}
