import type { Theme } from "@mui/material/styles";
import type { ReactNode } from "react";
import { Box, Paper } from "@mui/material";
import { DataGrid, type DataGridProps, type GridValidRowModel } from "@mui/x-data-grid";

interface ResourceTableProps<R extends GridValidRowModel> extends DataGridProps<R> {
  /** Toolbar rendered inside the card, above the grid (e.g. search + actions). */
  toolbar?: ReactNode;
  /**
   * When true (default), the table card fills a fixed slice of the viewport
   * so every list page reads at the same height regardless of row count or
   * whether a filter / bulk-actions bar is shown above. Empty states then
   * occupy a substantial, consistent area instead of collapsing.
   *
   * Set false for inline tables embedded inside other cards (e.g. a "Members"
   * grid on a Group view page).
   */
  fillHeight?: boolean;
}

/**
 * Card-wrapped list table — the canonical resource grid.
 *
 * Visual contract (kept here so every list page looks the same without
 * per-page styling):
 *   - 56px rows: tall enough for "name + subtitle" identity cells without
 *     cramping single-line content; not so tall they feel airy.
 *   - Every cell vertically centered via flexbox — no drift when one column
 *     has multi-line content and another has a chip.
 *   - Horizontal-only borders, no column separators.
 *   - Quiet hover (faint green tint), refined selected state with a maize
 *     accent rail on the left of the selected row.
 *   - Tabular numerics by default — numbers in the same column line up.
 *   - Header band is a single hairline, no double-border.
 */
export default function ResourceTable<R extends GridValidRowModel>({
  toolbar,
  fillHeight = true,
  autoHeight: autoHeightProp,
  sx: sxProp,
  ...gridProps
}: ResourceTableProps<R>) {
  // When the card fills the viewport, the DataGrid must not autoHeight —
  // otherwise it sizes to its rows and the empty state collapses to the
  // header height. autoHeight stays available when consumers opt out.
  const useAutoHeight = autoHeightProp ?? !fillHeight;

  return (
    <Paper
      variant="outlined"
      sx={{
        borderRadius: 2,
        overflow: "hidden",
        borderColor: "divider",
        ...(fillHeight && {
          display: "flex",
          flexDirection: "column",
          // 220px ≈ topbar (64) + main padding (32) + PageHeader (~70) +
          // chrome buffer. Anything above the table (filter chip bar, bulk
          // bar) eats into this; minHeight guarantees a comfortable
          // empty-state stage even on very small viewports.
          height: "calc(100vh - 220px)",
          minHeight: 480,
        }),
      }}
    >
      {toolbar && (
        <Box sx={{ borderBottom: 1, borderColor: "divider", flexShrink: 0 }}>{toolbar}</Box>
      )}
      <DataGrid<R>
        autoHeight={useAutoHeight}
        disableColumnMenu
        disableRowSelectionOnClick
        columnHeaderHeight={42}
        rowHeight={56}
        pageSizeOptions={[10, 25, 50]}
        initialState={{ pagination: { paginationModel: { pageSize: 10 } } }}
        sx={[{
          border: 0,
          fontSize: 13,
          fontFeatureSettings: '"tnum"',
          fontVariantNumeric: "tabular-nums",

          // ── Header band ─────────────────────────────────────────────
          "& .MuiDataGrid-columnHeaders": {
            // A faint blue band on light; a lifted surface on dark.
            backgroundColor: (t: Theme) => (t.palette.mode === "dark" ? "rgba(255,255,255,0.04)" : "#f5f9fc"),
            borderBottom: 1,
            borderColor: "divider",
          },
          "& .MuiDataGrid-columnHeader": {
            // Drop the inner bottom rule so the header is one clean line.
            "&:focus, &:focus-within": { outline: "none" },
          },
          "& .MuiDataGrid-columnHeaderTitle": {
            fontSize: 10.5,
            fontWeight: 700,
            letterSpacing: 0.7,
            textTransform: "uppercase",
            color: "text.secondary",
          },
          "& .MuiDataGrid-columnSeparator": { display: "none" },

          // ── Cells: force perfect vertical centering ────────────────
          // The .MuiDataGrid-cell wrapper is a flex container by default in
          // v7 but we re-state it explicitly so multi-line content (identity
          // cells, group cells) sits in the middle, never floats down.
          "& .MuiDataGrid-cell": {
            borderColor: "divider",
            display: "flex",
            alignItems: "center",
            paddingTop: 0,
            paddingBottom: 0,
            paddingLeft: 2,
            paddingRight: 2,
            outline: "none",
            "&:focus, &:focus-within": { outline: "none" },
          },

          // Numeric / right-aligned cells stay tabular and tight.
          "& .MuiDataGrid-cell--textRight": {
            fontVariantNumeric: "tabular-nums",
          },
          "& .MuiDataGrid-columnHeader--alignRight .MuiDataGrid-columnHeaderTitleContainer": {
            justifyContent: "flex-end",
          },

          // ── Rows ───────────────────────────────────────────────────
          "& .MuiDataGrid-row": {
            transition: "background-color .12s ease",
          },
          "& .MuiDataGrid-row:hover": {
            backgroundColor: "rgba(0, 110, 182, 0.035)",
          },
          "& .MuiDataGrid-row.Mui-selected": {
            backgroundColor: "rgba(0, 110, 182, 0.07)",
            position: "relative",
            "&:hover": { backgroundColor: "rgba(0, 110, 182, 0.10)" },
            // Maize accent rail on the selected row, full-bleed.
            "&::before": {
              content: '""',
              position: "absolute",
              left: 0,
              top: 0,
              bottom: 0,
              width: 3,
              backgroundColor: "#f9a825",
            },
          },

          // ── Checkbox column tightening ─────────────────────────────
          "& .MuiDataGrid-cellCheckbox, & .MuiDataGrid-columnHeaderCheckbox": {
            paddingLeft: 1,
            paddingRight: 0,
          },

          // ── Footer ─────────────────────────────────────────────────
          "& .MuiDataGrid-footerContainer": {
            borderColor: "divider",
            minHeight: 48,
            paddingLeft: 1.5,
          },
          "& .MuiTablePagination-root": { fontSize: 12 },
          "& .MuiTablePagination-selectLabel, & .MuiTablePagination-displayedRows": {
            fontSize: 12,
            color: "text.secondary",
          },

          // ── Overlays ───────────────────────────────────────────────
          "& .MuiDataGrid-overlay": { bgcolor: "transparent" },
        }, ...(Array.isArray(sxProp) ? sxProp : sxProp ? [sxProp] : [])]}
        {...gridProps}
      />
    </Paper>
  );
}
