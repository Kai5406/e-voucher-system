import { useEffect, useState } from "react";

/**
 * Tiny hook for state that should survive reloads. Reads on mount; writes on
 * change. Falls back to `initial` if the stored value is missing or unparsable.
 */
export function useLocalStorage<T>(key: string, initial: T): [T, (value: T) => void] {
  const [value, setValue] = useState<T>(() => {
    try {
      const raw = localStorage.getItem(key);
      return raw === null ? initial : (JSON.parse(raw) as T);
    } catch {
      return initial;
    }
  });

  useEffect(() => {
    try {
      localStorage.setItem(key, JSON.stringify(value));
    } catch {
      // Ignore quota / availability errors.
    }
  }, [key, value]);

  return [value, setValue];
}
