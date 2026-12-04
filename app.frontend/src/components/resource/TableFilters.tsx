import { useState, type ReactNode } from "react";
import { Badge, Box, Button, Chip, Divider, Popover, Stack, Typography } from "@mui/material";
import FilterListIcon from "@mui/icons-material/esm/FilterListOutlined";
import CloseIcon from "@mui/icons-material/esm/Close";
import type { FilterDef } from "./FilterChips";

type Filters = Record<string, string>;

/** How many filters are in force. */
export function activeFilterCount(value: Filters): number {
  return Object.values(value).filter(Boolean).length;
}

interface FilterButtonProps {
  filters: FilterDef[];
  value: Filters;
  onChange: (next: Filters) => void;
  /** More controls under the choices, e.g. `<PlaceFilters stacked />`. */
  children?: ReactNode;
  /** Heading over `children`. */
  childrenLabel?: string;
}

function setOne(value: Filters, key: string, next: string): Filters {
  const merged = { ...value };
  if (!next || merged[key] === next) delete merged[key];
  else merged[key] = next;
  return merged;
}

/**
 * Filament's filter dropdown: one "Filters" button with the count in force,
 * opening a panel of every choice. The table keeps its full height; the
 * filters in force show as pills under the toolbar (`ActiveFilters`).
 */
export function FilterButton({ filters, value, onChange, children, childrenLabel }: FilterButtonProps) {
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const count = activeFilterCount(value);

  return (
    <>
      <Badge
        badgeContent={count}
        color="primary"
        overlap="rectangular"
        sx={{ "& .MuiBadge-badge": { fontSize: 10.5, height: 18, minWidth: 18, fontWeight: 700 } }}
      >
        <Button
          size="small"
          variant="outlined"
          color={count > 0 ? "primary" : "inherit"}
          startIcon={<FilterListIcon sx={{ fontSize: 18 }} />}
          onClick={(e) => setAnchor(e.currentTarget)}
          aria-haspopup="dialog"
          sx={{
            height: 34,
            borderColor: count > 0 ? "primary.main" : "divider",
            color: count > 0 ? "primary.main" : "text.secondary",
            fontWeight: 600,
          }}
        >
          Filters
        </Button>
      </Badge>
      <Popover
        open={Boolean(anchor)}
        anchorEl={anchor}
        onClose={() => setAnchor(null)}
        // Kept mounted so place names load for the pills before it opens.
        keepMounted
        anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
        transformOrigin={{ vertical: "top", horizontal: "right" }}
        slotProps={{
          paper: {
            role: "dialog",
            "aria-label": "Filters",
            sx: { width: { xs: "calc(100vw - 32px)", sm: 380 }, maxHeight: "70vh", mt: 0.75, display: "flex", flexDirection: "column" },
          },
        }}
      >
        <Stack
          direction="row"
          alignItems="center"
          justifyContent="space-between"
          sx={{ px: 2, py: 1.25, borderBottom: 1, borderColor: "divider" }}
        >
          <Typography sx={{ fontSize: 14, fontWeight: 700 }}>Filters</Typography>
          <Button size="small" disabled={count === 0} onClick={() => onChange({})} sx={{ fontWeight: 600 }}>
            Reset
          </Button>
        </Stack>
        <Box sx={{ overflowY: "auto", px: 2, py: 1.5 }}>
          <Stack gap={2}>
            {filters.map((filter) => {
              const current = value[filter.key] ?? "";
              return (
                <Box key={filter.key} role="group" aria-label={filter.label}>
                  <Typography sx={{ fontSize: 12.5, fontWeight: 600, color: "text.secondary", mb: 0.75 }}>
                    {filter.label}
                  </Typography>
                  <Stack direction="row" gap={0.75} sx={{ flexWrap: "wrap" }}>
                    {filter.options.map((option) => {
                      const active = current === option.value;
                      return (
                        <Chip
                          key={option.value}
                          size="small"
                          label={option.label}
                          aria-pressed={active}
                          onClick={() => onChange(setOne(value, filter.key, option.value))}
                          color={active ? "primary" : "default"}
                          variant={active ? "filled" : "outlined"}
                          sx={{ fontSize: 12.5, height: 28, fontWeight: 600, borderColor: active ? undefined : "divider" }}
                        />
                      );
                    })}
                  </Stack>
                </Box>
              );
            })}
            {children && filters.length > 0 && <Divider />}
            {children && (
              <Box>
                {childrenLabel && (
                  <Typography sx={{ fontSize: 12.5, fontWeight: 600, color: "text.secondary", mb: 1 }}>
                    {childrenLabel}
                  </Typography>
                )}
                {children}
              </Box>
            )}
          </Stack>
        </Box>
      </Popover>
    </>
  );
}

interface ActiveFiltersProps {
  filters: FilterDef[];
  value: Filters;
  onChange: (next: Filters) => void;
  /** Labels for filter keys that have no `FilterDef` (place pickers, links). */
  labels?: Record<string, string>;
  /** Display text for a value of one of those keys. */
  describe?: (key: string, value: string) => string | undefined;
  /** E.g. "1,204 farmers", at the right. */
  caption?: string;
}

/**
 * The filters in force, as pills with an ×, and the row count. Each pill
 * says what it narrows, so a short list never looks like missing data.
 */
export function ActiveFilters({ filters, value, onChange, labels = {}, describe, caption }: ActiveFiltersProps) {
  const entries = Object.entries(value).filter(([, v]) => Boolean(v));

  return (
    <Stack direction="row" alignItems="center" gap={0.75} sx={{ flexWrap: "wrap", minHeight: 28 }}>
      {entries.map(([key, raw]) => {
        const def = filters.find((f) => f.key === key);
        const label = def?.label ?? labels[key] ?? key;
        const shown = def?.options.find((o) => o.value === raw)?.label ?? describe?.(key, raw) ?? "…";
        return (
          <Chip
            key={key}
            size="small"
            label={
              <span>
                <Box component="span" sx={{ color: "text.secondary", fontWeight: 500 }}>
                  {label}:
                </Box>{" "}
                {shown}
              </span>
            }
            onDelete={() => {
              const next = { ...value };
              delete next[key];
              onChange(next);
            }}
            deleteIcon={<CloseIcon aria-label={`Remove ${label} filter`} />}
            variant="outlined"
            sx={{ height: 26, fontSize: 12, fontWeight: 600, borderColor: "divider", bgcolor: "background.paper" }}
          />
        );
      })}
      {entries.length > 1 && (
        <Button size="small" onClick={() => onChange({})} sx={{ fontSize: 12, fontWeight: 600, minWidth: 0, px: 1 }}>
          Clear all
        </Button>
      )}
      {caption && (
        <Typography sx={{ ml: "auto", fontSize: 12, color: "text.secondary", fontVariantNumeric: "tabular-nums" }}>
          {caption}
        </Typography>
      )}
    </Stack>
  );
}
