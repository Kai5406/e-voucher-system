import { useEffect, useState } from "react";
import type { Segment } from "../components/charts";
import { getBreakdowns, getStats, type Stats, type StatsBreakdowns } from "./api";

/** The programme's headline numbers and breakdowns, for the dashboards. */
export function useProgrammeStats() {
  const [stats, setStats] = useState<Stats | null>(null);
  const [breakdowns, setBreakdowns] = useState<StatsBreakdowns | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    let alive = true;
    Promise.all([getStats(), getBreakdowns()])
      .then(([s, b]) => {
        if (!alive) return;
        setStats(s);
        setBreakdowns(b);
      })
      .catch(() => alive && setError("The dashboard figures could not be loaded. Reload the page to try again."));
    return () => {
      alive = false;
    };
  }, []);

  return { stats, breakdowns, error };
}

/** Grouped digits, or null while loading (the tile draws a placeholder). */
export function count(n: number | undefined | null): string | null {
  return n === undefined || n === null ? null : n.toLocaleString();
}

/** part of whole, in whole percent. */
export function percent(part: number, whole: number): number {
  return whole === 0 ? 0 : Math.round((part / whole) * 100);
}

/** Turns a status count map into bar parts, in the meaning map's order. */
export function segmentsFrom(
  counts: Record<string, number> | undefined,
  meanings: Record<string, { label: string; tone: Segment["tone"] }>,
): Segment[] {
  return Object.entries(meanings).map(([key, meaning]) => ({
    key,
    label: meaning.label,
    tone: meaning.tone,
    value: counts?.[key] ?? 0,
  }));
}
