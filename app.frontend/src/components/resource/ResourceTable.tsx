import { alpha, useTheme, type Theme } from "@mui/material/styles";
import { useMemo, useState, type ReactNode } from "react";
import { Box, Collapse, Paper, useMediaQuery } from "@mui/material";
import {
  DataGrid,
  type DataGridProps,
  type GridPaginationModel,
  type GridRowParams,
  type GridValidRowModel,
} from "@mui/x-data-grid";
import TableViewControls from "./TableViewControls";
import MobileRows from "./MobileRows";
import { useTableSettings } from "./tableSettings";

interface ResourceTableProps<R extends GridValidRowModel> extends DataGridProps<R> {
  /** Toolbar rendered inside the card, above the grid (e.g. search + actions). */
  toolbar?: ReactNode;
  /**
   * A row under the toolbar for the filters in force (see `ActiveFilters`),
   * so what narrows the rows sits next to the rows.
   */
  filterBar?: ReactNode;
  /**
   * Actions for the selected rows. Shown inside the card, under the toolbar,
   * only while it is given: pass it when something is selected.
   */
  bulkBar?: ReactNode;
  /**
   * When true (default), the table card fills a fixed slice of the viewport
   * so every list page reads at the same height regardless of row count.
   * Set false for inline tables embedded inside other cards.
   */
  fillHeight?: boolean;
  /**
   * The column picker and row-height switch. Shown by default when the
   * table has a toolbar; set false to leave them out.
   */
  viewControls?: boolean;
  /** Key for the saved column and row-height choice. Default: the page address. */
  tableId?: string;
  /**
   * On a phone the rows become cards (default). Set false to keep the
   * sideways-scrolling grid, e.g. for a wide numeric report.
   */
  mobileCards?: boolean;
  /** Fields a phone card shows under its title. Default: the next four columns. */
  mobileFields?: string[];
}

/**
 * Card-wrapped list table — the canonical resource grid.
 *
 * One component, switched on and off per page:
 *   - toolbar, active filters and a bulk-action bar inside the one card;
 *   - a column picker and a row-height switch, remembered per table;
 *   - skeleton rows while loading, not a spinner over old rows;
 *   - cards on a phone, drawn from the same column definitions.
 *
 * Visual contract: horizontal rules only, uppercase hairline header, quiet
 * hover, a tinted selected row, tabular numerals, a visible keyboard focus
 * ring, and themed scrollbars, in light and dark.
 */
export default function ResourceTable<R extends GridValidRowModel>({
  toolbar,
  filterBar,
  bulkBar,
  fillHeight = true,
  viewControls,
  tableId,
  mobileCards = true,
  mobileFields,
  autoHeight: autoHeightProp,
  sx: sxProp,
  ...gridProps
}: ResourceTableProps<R>) {
  const theme = useTheme();
  const isPhone = useMediaQuery(theme.breakpoints.down("sm"), { noSsr: true });
  const asCards = isPhone && mobileCards;
  // Cards on a phone have no columns or row height to set.
  const showControls = (viewControls ?? Boolean(toolbar)) && !asCards;

  const [settings, updateSettings] = useTableSettings(tableId);

  // The page's own visibility choices win over the saved ones.
  const columnVisibilityModel = useMemo(
    () => ({
      ...Object.fromEntries(settings.hidden.map((field) => [field, false])),
      ...(gridProps.columnVisibilityModel ?? {}),
    }),
    [settings.hidden, gridProps.columnVisibilityModel],
  );

  // Pages that do not hold their own page number still page their cards.
  const [ownPage, setOwnPage] = useState<GridPaginationModel>({
    page: 0,
    pageSize: gridProps.initialState?.pagination?.paginationModel?.pageSize ?? 25,
  });
  const paginationModel = gridProps.paginationModel ?? ownPage;
  const onPaginationModelChange = (model: GridPaginationModel) => {
    setOwnPage(model);
    gridProps.onPaginationModelChange?.(model, {} as Parameters<NonNullable<DataGridProps<R>["onPaginationModelChange"]>>[1]);
  };

  // When the card fills the viewport, the DataGrid must not autoHeight.
  const useAutoHeight = autoHeightProp ?? !fillHeight;
  const cardFills = fillHeight && !asCards;

  const NoRows = gridProps.slots?.noRowsOverlay as (() => ReactNode) | undefined;

  return (
    <Paper
      variant="outlined"
      sx={{
        borderRadius: 2,
        overflow: "hidden",
        borderColor: "divider",
        ...(cardFills && {
          display: "flex",
          flexDirection: "column",
          height: "calc(100vh - 220px)",
          minHeight: 480,
        }),
      }}
    >
      {(toolbar || showControls) && (
        <Box
          sx={{
            display: "flex",
            alignItems: "center",
            borderBottom: 1,
            borderColor: "divider",
            flexShrink: 0,
          }}
        >
          <Box sx={{ flex: 1, minWidth: 0 }}>{toolbar}</Box>
          {showControls && (
            <Box sx={{ pr: 2, pl: toolbar ? 0 : 2, py: toolbar ? 0 : 1 }}>
              <TableViewControls
                columns={gridProps.columns}
                hidden={settings.hidden}
                onHiddenChange={(hidden) => updateSettings({ hidden })}
                density={settings.density}
                onDensityChange={(density) => updateSettings({ density })}
              />
            </Box>
          )}
        </Box>
      )}

      {filterBar && (
        <Box sx={{ px: 2, py: 1, borderBottom: 1, borderColor: "divider", flexShrink: 0 }}>{filterBar}</Box>
      )}

      <Collapse in={Boolean(bulkBar)} unmountOnExit sx={{ flexShrink: 0 }}>
        <Box
          role="region"
          aria-label="Actions for the selected rows"
          sx={{
            px: 2,
            py: 1,
            borderBottom: 1,
            borderColor: "divider",
            bgcolor: (t: Theme) => alpha(t.palette.primary.main, t.palette.mode === "dark" ? 0.16 : 0.06),
            display: "flex",
            alignItems: "center",
            gap: 1.5,
            flexWrap: "wrap",
          }}
        >
          {bulkBar}
        </Box>
      </Collapse>

      {asCards ? (
        <MobileRows<R>
          rows={gridProps.rows ?? []}
          columns={gridProps.columns}
          hidden={settings.hidden.filter((f) => columnVisibilityModel[f] === false)}
          getRowId={gridProps.getRowId}
          loading={gridProps.loading}
          onRowClick={
            gridProps.onRowClick
              ? (row) =>
                  gridProps.onRowClick?.(
                    { row, id: gridProps.getRowId ? gridProps.getRowId(row) : (row as unknown as { id: string }).id } as GridRowParams<R>,
                    {} as Parameters<NonNullable<DataGridProps<R>["onRowClick"]>>[1],
                    {} as Parameters<NonNullable<DataGridProps<R>["onRowClick"]>>[2],
                  )
              : undefined
          }
          fields={mobileFields}
          paginationMode={gridProps.paginationMode}
          paginationModel={paginationModel}
          onPaginationModelChange={onPaginationModelChange}
          rowCount={gridProps.rowCount}
          empty={NoRows ? <NoRows /> : undefined}
        />
      ) : (
        <DataGrid<R>
          autoHeight={useAutoHeight}
          disableColumnMenu
          disableRowSelectionOnClick
          columnHeaderHeight={44}
          rowHeight={56}
          density={settings.density}
          pageSizeOptions={[10, 25, 50]}
          initialState={{ pagination: { paginationModel: { pageSize: 10 } } }}
          sx={[
            {
              border: 0,
              fontSize: 13,
              fontFeatureSettings: '"tnum"',
              fontVariantNumeric: "tabular-nums",
              "--DataGrid-rowBorderColor": (t: Theme) => t.palette.divider,

              // ── Header band ───────────────────────────────────────
              "& .MuiDataGrid-columnHeaders, & .MuiDataGrid-container--top [role=row]": {
                backgroundColor: (t: Theme) => (t.palette.mode === "dark" ? alpha("#fff", 0.04) : "#f5f9fc"),
              },
              "& .MuiDataGrid-columnHeader": {
                "&:focus, &:focus-within": { outline: "none" },
                "&:focus-visible": {
                  outline: (t: Theme) => `2px solid ${t.palette.primary.main}`,
                  outlineOffset: -2,
                },
              },
              "& .MuiDataGrid-columnHeader--sortable": { cursor: "pointer" },
              "& .MuiDataGrid-columnHeader--sorted .MuiDataGrid-columnHeaderTitle": { color: "text.primary" },
              "& .MuiDataGrid-columnHeaderTitle": {
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 0.6,
                textTransform: "uppercase",
                color: "text.secondary",
              },
              "& .MuiDataGrid-sortIcon": { fontSize: 16 },
              "& .MuiDataGrid-columnSeparator": { display: "none" },

              // ── Cells ─────────────────────────────────────────────
              "& .MuiDataGrid-cell": {
                display: "flex",
                alignItems: "center",
                py: 0,
                px: 2,
                outline: "none",
                "&:focus, &:focus-within": { outline: "none" },
              },
              // Keyboard users still see where they are.
              "& .MuiDataGrid-cell:focus-visible": {
                outline: (t: Theme) => `2px solid ${t.palette.primary.main}`,
                outlineOffset: -2,
              },
              "& .MuiDataGrid-cell--textRight": { fontVariantNumeric: "tabular-nums" },
              "& .MuiDataGrid-columnHeader--alignRight .MuiDataGrid-columnHeaderTitleContainer": {
                justifyContent: "flex-end",
              },

              // ── Rows ──────────────────────────────────────────────
              "& .MuiDataGrid-row": { transition: "background-color .15s ease-out" },
              "& .MuiDataGrid-row:hover": {
                backgroundColor: (t: Theme) => alpha(t.palette.primary.main, t.palette.mode === "dark" ? 0.08 : 0.035),
              },
              "& .MuiDataGrid-row.Mui-selected": {
                backgroundColor: (t: Theme) => alpha(t.palette.primary.main, t.palette.mode === "dark" ? 0.18 : 0.08),
                "&:hover": {
                  backgroundColor: (t: Theme) => alpha(t.palette.primary.main, t.palette.mode === "dark" ? 0.22 : 0.11),
                },
              },
              ...(gridProps.onRowClick && { "& .MuiDataGrid-row": { cursor: "pointer" } }),

              "& .MuiDataGrid-cellCheckbox, & .MuiDataGrid-columnHeaderCheckbox": { pl: 1, pr: 0 },

              // ── Footer ────────────────────────────────────────────
              "& .MuiDataGrid-footerContainer": { borderColor: "divider", minHeight: 48, pl: 1.5 },
              "& .MuiTablePagination-root": { fontSize: 12 },
              "& .MuiTablePagination-selectLabel, & .MuiTablePagination-displayedRows": {
                fontSize: 12,
                color: "text.secondary",
                fontVariantNumeric: "tabular-nums",
              },
              "& .MuiTablePagination-actions .MuiIconButton-root": {
                border: 1,
                borderColor: "divider",
                borderRadius: 1.5,
                width: 30,
                height: 30,
                ml: 0.5,
              },

              // ── Scrollbars match the theme, not the browser ───────
              "& .MuiDataGrid-scrollbar, & .MuiDataGrid-virtualScroller": {
                scrollbarWidth: "thin",
                scrollbarColor: (t: Theme) => `${alpha(t.palette.text.primary, 0.25)} transparent`,
              },

              "& .MuiDataGrid-overlay": { bgcolor: "transparent" },
            },
            ...(Array.isArray(sxProp) ? sxProp : sxProp ? [sxProp] : []),
          ]}
          {...gridProps}
          columnVisibilityModel={columnVisibilityModel}
          onColumnVisibilityModelChange={(model, details) => {
            updateSettings({ hidden: Object.keys(model).filter((field) => model[field] === false) });
            gridProps.onColumnVisibilityModelChange?.(model, details);
          }}
          slotProps={{
            ...gridProps.slotProps,
            loadingOverlay: { variant: "skeleton", noRowsVariant: "skeleton", ...gridProps.slotProps?.loadingOverlay },
          }}
        />
      )}
    </Paper>
  );
}
