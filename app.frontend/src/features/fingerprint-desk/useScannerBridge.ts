import { useEffect, useState } from "react";
import { scannerStatus, type BridgeStatus } from "../../lib/scannerBridge";

/**
 * The scanner bridge on this PC, checked every 10 seconds: somebody plugs
 * the reader in, or starts the bridge, while the page is open.
 */
export function useScannerBridge(): { bridge: BridgeStatus | null; scannerReady: boolean } {
  const [bridge, setBridge] = useState<BridgeStatus | null>(null);

  useEffect(() => {
    let alive = true;
    const check = async () => {
      try {
        const status = await scannerStatus();
        if (alive) setBridge(status);
      } catch {
        if (alive) setBridge(null);
      }
    };
    void check();
    const timer = window.setInterval(() => void check(), 10_000);
    return () => {
      alive = false;
      window.clearInterval(timer);
    };
  }, []);

  return { bridge, scannerReady: bridge?.reader === "READY" || bridge?.reader === "BUSY" };
}
