import { useCallback, useState } from "react";
import type { GridDensity } from "@mui/x-data-grid";

/** What a person chose for one table: row height and the columns they hid. */
export interface TableSettings {
  density: GridDensity;
  hidden: string[];
}

const DEFAULTS: TableSettings = { density: "standard", hidden: [] };

function read(key: string): TableSettings {
  try {
    const raw = window.localStorage.getItem(key);
    if (!raw) return DEFAULTS;
    const parsed = JSON.parse(raw) as Partial<TableSettings>;
    return {
      density: parsed.density === "compact" || parsed.density === "comfortable" ? parsed.density : "standard",
      hidden: Array.isArray(parsed.hidden) ? parsed.hidden.filter((f): f is string => typeof f === "string") : [],
    };
  } catch {
    return DEFAULTS;
  }
}

/**
 * A table's density and hidden columns, kept in this browser per table.
 *
 * The key is the table's own id, or the page address when it has none, so
 * the farmers table remembers its columns and the users table remembers its
 * own. Nothing goes to the server: it is a view preference, not data.
 */
export function useTableSettings(tableId?: string) {
  const key = `table:${tableId ?? (typeof window === "undefined" ? "" : window.location.pathname)}`;
  const [settings, setSettings] = useState<TableSettings>(() => read(key));

  const update = useCallback(
    (patch: Partial<TableSettings>) =>
      setSettings((previous) => {
        const next = { ...previous, ...patch };
        try {
          window.localStorage.setItem(key, JSON.stringify(next));
        } catch {
          // Private mode or a full store: the choice still holds for this visit.
        }
        return next;
      }),
    [key],
  );

  return [settings, update] as const;
}
