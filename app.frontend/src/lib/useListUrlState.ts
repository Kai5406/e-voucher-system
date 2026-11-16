import { useCallback, useMemo } from "react";
import { useSearchParams } from "react-router-dom";

type Filters = Record<string, string>;
type Pagination = { page: number; pageSize: number };
type Update<T> = T | ((previous: T) => T);

const FILTER_PREFIX = "f_";

/**
 * A list page's search, filters and page, kept in the address bar.
 *
 * Opening a record and coming back, reloading, or sending somebody the link
 * all land on the same rows. Written with `replace`, so typing in the search
 * box does not fill the browser history with one entry per letter.
 *
 * In the URL: `q` is the search, `f_<key>` each filter, `page` (from 1) and
 * `per_page`. Anything else already in the URL is left alone.
 *
 * Changing the search or a filter goes back to the first page, here, in the
 * setter. A page must not also do that in an effect: the effect would run
 * when the page opens and throw away the page number it was opened with.
 */
export function useListUrlState(defaultPageSize = 25) {
  const [params, setParams] = useSearchParams();

  const search = params.get("q") ?? "";

  const filterKey = [...params.entries()]
    .filter(([key]) => key.startsWith(FILTER_PREFIX))
    .map(([key, value]) => `${key}=${value}`)
    .sort()
    .join("&");

  // Rebuilt only when a filter changes, so a page change does not hand the
  // page a new filters object and trigger a second fetch.
  const filters = useMemo<Filters>(() => {
    const out: Filters = {};
    for (const pair of filterKey ? filterKey.split("&") : []) {
      const at = pair.indexOf("=");
      out[pair.slice(FILTER_PREFIX.length, at)] = pair.slice(at + 1);
    }
    return out;
  }, [filterKey]);

  const pageParam = params.get("page");
  const perPageParam = params.get("per_page");
  const paginationModel = useMemo<Pagination>(
    () => ({
      page: Math.max(0, (Number(pageParam) || 1) - 1),
      pageSize: Number(perPageParam) || defaultPageSize,
    }),
    [pageParam, perPageParam, defaultPageSize],
  );

  const update = useCallback(
    (mutate: (next: URLSearchParams) => void) =>
      setParams(
        (previous) => {
          const next = new URLSearchParams(previous);
          mutate(next);
          return next;
        },
        { replace: true },
      ),
    [setParams],
  );

  const setSearch = useCallback(
    (value: string) =>
      update((next) => {
        if (value) next.set("q", value);
        else next.delete("q");
        next.delete("page");
      }),
    [update],
  );

  const setFilters = useCallback(
    (value: Update<Filters>) =>
      update((next) => {
        const current: Filters = {};
        [...next.keys()]
          .filter((key) => key.startsWith(FILTER_PREFIX))
          .forEach((key) => {
            current[key.slice(FILTER_PREFIX.length)] = next.get(key) ?? "";
            next.delete(key);
          });
        const chosen = typeof value === "function" ? value(current) : value;
        Object.entries(chosen).forEach(([key, v]) => {
          if (v !== undefined && v !== null && v !== "") next.set(FILTER_PREFIX + key, String(v));
        });
        next.delete("page");
      }),
    [update],
  );

  const setPaginationModel = useCallback(
    (value: Update<Pagination>) =>
      update((next) => {
        const current: Pagination = {
          page: Math.max(0, (Number(next.get("page")) || 1) - 1),
          pageSize: Number(next.get("per_page")) || defaultPageSize,
        };
        const chosen = typeof value === "function" ? value(current) : value;
        if (chosen.page > 0) next.set("page", String(chosen.page + 1));
        else next.delete("page");
        if (chosen.pageSize !== defaultPageSize) next.set("per_page", String(chosen.pageSize));
        else next.delete("per_page");
      }),
    [update, defaultPageSize],
  );

  return { search, setSearch, filters, setFilters, paginationModel, setPaginationModel };
}
