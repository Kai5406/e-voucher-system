import { Box, Chip, Stack, Typography } from "@mui/material";
import CloseIcon from "@mui/icons-material/esm/Close";

export interface FilterOption<V extends string = string> {
  value: V;
  label: string;
}

export interface FilterDef<V extends string = string> {
  /** Unique key, used as the URL/state param name. */
  key: string;
  /** Visible label ("Validation", "Gender"). */
  label: string;
  options: FilterOption<V>[];
}

interface FilterChipsProps {
  filters: FilterDef[];
  /** Current selections, keyed by `FilterDef.key`. */
  value: Record<string, string>;
  onChange: (next: Record<string, string>) => void;
  /** Optional total-matches caption (e.g. "12 of 145"). */
  caption?: string;
}

/**
 * Filament-style filter chip row. Each filter renders its options as a small
 * cluster of chips; clicking sets that value, clicking the active one clears
 * it. A subtle "Clear all" appears when anything is active.
 */
export default function FilterChips({ filters, value, onChange, caption }: FilterChipsProps) {
  const activeCount = Object.values(value).filter(Boolean).length;

  const setOne = (key: string, next: string) => {
    const merged = { ...value };
    if (!next || merged[key] === next) {
      delete merged[key];
    } else {
      merged[key] = next;
    }
    onChange(merged);
  };

  return (
    <Stack
      direction="row"
      alignItems="center"
      gap={1.5}
      sx={{ flexWrap: "wrap", py: 1, px: 0 }}
    >
      {filters.map((filter) => {
        const current = value[filter.key] ?? "";
        return (
          <Stack key={filter.key} direction="row" alignItems="center" gap={0.5}>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.5,
                textTransform: "uppercase",
                color: "text.secondary",
                mr: 0.5,
              }}
            >
              {filter.label}
            </Typography>
            <Stack direction="row" gap={0.5} sx={{ flexWrap: "wrap" }}>
              {filter.options.map((opt) => {
                const active = current === opt.value;
                return (
                  <Chip
                    key={opt.value || "all"}
                    size="small"
                    label={opt.label}
                    onClick={() => setOne(filter.key, opt.value)}
                    sx={{
                      fontSize: 11.5,
                      height: 24,
                      fontWeight: 600,
                      cursor: "pointer",
                      bgcolor: active ? "primary.main" : "background.paper",
                      color: active ? "primary.contrastText" : "text.secondary",
                      border: 1,
                      borderColor: active ? "primary.main" : "divider",
                      "&:hover": {
                        bgcolor: active ? "primary.dark" : "rgba(0,110,182,0.06)",
                        borderColor: active ? "primary.dark" : "primary.light",
                      },
                    }}
                  />
                );
              })}
            </Stack>
          </Stack>
        );
      })}
      {activeCount > 0 && (
        <Chip
          size="small"
          icon={<CloseIcon sx={{ fontSize: 14 }} />}
          label="Clear filters"
          variant="outlined"
          onClick={() => onChange({})}
          sx={{
            fontSize: 11.5,
            height: 24,
            color: "text.secondary",
            cursor: "pointer",
          }}
        />
      )}
      {caption && (
        <Box sx={{ flex: 1, textAlign: "right" }}>
          <Typography sx={{ fontSize: 11.5, color: "text.disabled" }}>{caption}</Typography>
        </Box>
      )}
    </Stack>
  );
}
