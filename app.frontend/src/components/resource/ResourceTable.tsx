import type { ReactNode } from "react";
import { Box, Paper } from "@mui/material";
import { DataGrid, type DataGridProps, type GridValidRowModel } from "@mui/x-data-grid";

interface ResourceTableProps<R extends GridValidRowModel> extends DataGridProps<R> {
  /** Toolbar rendered inside the card, above the grid (e.g. search + actions). */
  toolbar?: ReactNode;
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
  ...gridProps
}: ResourceTableProps<R>) {
  return (
    <Paper variant="outlined" sx={{ borderRadius: 2, overflow: "hidden", borderColor: "divider" }}>
      {toolbar && (
        <Box sx={{ borderBottom: 1, borderColor: "divider" }}>{toolbar}</Box>
      )}
      <DataGrid<R>
        autoHeight
        disableColumnMenu
        disableRowSelectionOnClick
        columnHeaderHeight={42}
        rowHeight={56}
        pageSizeOptions={[10, 25, 50]}
        initialState={{ pagination: { paginationModel: { pageSize: 10 } } }}
        sx={{
          border: 0,
          fontSize: 13,
          fontFeatureSettings: '"tnum"',
          fontVariantNumeric: "tabular-nums",

          // ── Header band ─────────────────────────────────────────────
          "& .MuiDataGrid-columnHeaders": {
            backgroundColor: "#f7faf7",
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
            borderColor: "rgba(28, 43, 31, 0.05)",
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
            backgroundColor: "rgba(46, 125, 32, 0.035)",
          },
          "& .MuiDataGrid-row.Mui-selected": {
            backgroundColor: "rgba(46, 125, 32, 0.07)",
            position: "relative",
            "&:hover": { backgroundColor: "rgba(46, 125, 32, 0.10)" },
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
        }}
        {...gridProps}
      />
    </Paper>
  );
}
