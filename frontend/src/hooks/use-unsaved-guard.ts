"use client";

import { useRouter } from "next/navigation";
import { useCallback, useEffect, useState } from "react";

export function useUnsavedGuard(isDirty: boolean) {
  const router = useRouter();
  const [pendingHref, setPendingHref] = useState<string | null>(null);
  const [dialogOpen, setDialogOpen] = useState(false);

  const requestNavigation = useCallback(
    (href: string) => {
      if (!isDirty) {
        router.push(href);
        return;
      }
      setPendingHref(href);
      setDialogOpen(true);
    },
    [isDirty, router]
  );

  const cancelNavigation = useCallback(() => {
    setDialogOpen(false);
    setPendingHref(null);
  }, []);

  const confirmDiscard = useCallback(() => {
    const href = pendingHref;
    setDialogOpen(false);
    setPendingHref(null);
    if (href === "__browser_back__") {
      window.history.back();
      return;
    }
    if (href) {
      router.push(href);
    }
  }, [pendingHref, router]);

  const navigateWithoutGuard = useCallback(
    (href: string) => {
      setDialogOpen(false);
      setPendingHref(null);
      router.push(href);
    },
    [router]
  );

  useEffect(() => {
    if (!isDirty) return;

    const onBeforeUnload = (event: BeforeUnloadEvent) => {
      event.preventDefault();
      event.returnValue = "";
    };

    window.addEventListener("beforeunload", onBeforeUnload);
    return () => window.removeEventListener("beforeunload", onBeforeUnload);
  }, [isDirty]);

  useEffect(() => {
    if (!isDirty) return;

    const onPopState = () => {
      window.history.pushState(null, "", window.location.href);
      setPendingHref("__browser_back__");
      setDialogOpen(true);
    };

    window.history.pushState(null, "", window.location.href);
    window.addEventListener("popstate", onPopState);
    return () => window.removeEventListener("popstate", onPopState);
  }, [isDirty]);

  useEffect(() => {
    if (!isDirty) return;

    const onDocumentClick = (event: MouseEvent) => {
      const target = event.target;
      if (!(target instanceof Element)) return;

      const anchor = target.closest("a[href]");
      if (!anchor || anchor.getAttribute("target") === "_blank") return;

      const href = anchor.getAttribute("href");
      if (!href || href.startsWith("#") || href.startsWith("mailto:") || href.startsWith("tel:")) {
        return;
      }

      if (href.startsWith("http") && !href.startsWith(window.location.origin)) {
        return;
      }

      const path = href.startsWith("http") ? new URL(href).pathname : href;
      if (path === window.location.pathname) return;

      event.preventDefault();
      event.stopPropagation();
      setPendingHref(path);
      setDialogOpen(true);
    };

    document.addEventListener("click", onDocumentClick, true);
    return () => document.removeEventListener("click", onDocumentClick, true);
  }, [isDirty]);

  return {
    dialogOpen,
    setDialogOpen,
    pendingHref,
    requestNavigation,
    cancelNavigation,
    confirmDiscard,
    navigateWithoutGuard,
  };
}
