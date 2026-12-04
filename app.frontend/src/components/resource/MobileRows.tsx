import { Component, type ReactNode } from "react";
import { Box, ButtonBase, IconButton, Skeleton, Stack, Typography } from "@mui/material";
import ChevronLeftIcon from "@mui/icons-material/esm/ChevronLeft";
import ChevronRightIcon from "@mui/icons-material/esm/ChevronRight";
import type {
  GridColDef,
  GridPaginationModel,
  GridRenderCellParams,
  GridRowId,
  GridValidRowModel,
} from "@mui/x-data-grid";

/** A cell that throws on a phone shows its plain value instead. */
class CellBoundary extends Component<{ fallback: ReactNode; children: ReactNode }, { failed: boolean }> {
  state = { failed: false };
  static getDerivedStateFromError() {
    return { failed: true };
  }
  render() {
    return this.state.failed ? this.props.fallback : this.props.children;
  }
}

function plain(value: unknown): string {
  if (value === null || value === undefined || value === "") return "—";
  if (Array.isArray(value)) return value.join(", ");
  if (typeof value === "object") return "—";
  return String(value);
}

/**
 * Draws one grid cell outside the grid. Columns here only read `row`,
 * `value` and `field`, so that is what a phone card hands them.
 */
function renderCell<R extends GridValidRowModel>(column: GridColDef<R>, row: R, id: GridRowId): ReactNode {
  const raw = (row as Record<string, unknown>)[column.field];
  const getter = column.valueGetter as unknown as ((value: unknown, row: R, column: GridColDef<R>, api: unknown) => unknown) | undefined;
  const value = getter ? getter(raw, row, column, null) : raw;
  const formatter = column.valueFormatter as unknown as ((value: unknown, row: R, column: GridColDef<R>, api: unknown) => unknown) | undefined;
  const formatted = formatter ? formatter(value, row, column, null) : value;

  if (!column.renderCell) return plain(formatted);

  const params = {
    id,
    row,
    field: column.field,
    value,
    formattedValue: formatted,
    colDef: column,
    hasFocus: false,
    tabIndex: -1,
    cellMode: "view",
  } as unknown as GridRenderCellParams<R>;

  return <CellBoundary fallback={plain(formatted)}>{column.renderCell(params)}</CellBoundary>;
}

interface MobileRowsProps<R extends GridValidRowModel> {
  rows: readonly R[];
  columns: readonly GridColDef<R>[];
  hidden: string[];
  getRowId?: (row: R) => GridRowId;
  loading?: boolean;
  onRowClick?: (row: R) => void;
  /** Fields shown under the title, in order. Default: the next four columns. */
  fields?: string[];
  paginationMode?: "server" | "client";
  paginationModel: GridPaginationModel;
  onPaginationModelChange: (model: GridPaginationModel) => void;
  rowCount?: number;
  empty?: ReactNode;
}

/**
 * The table on a phone: one card per row.
 *
 * A wide grid on a narrow screen is a sideways scroll nobody finishes. Here
 * the first column is the card's title, a few more sit under it as label and
 * value, and the row's actions sit at the bottom, all drawn by the same
 * column definitions the desktop grid uses.
 */
export default function MobileRows<R extends GridValidRowModel>({
  rows,
  columns,
  hidden,
  getRowId,
  loading,
  onRowClick,
  fields,
  paginationMode,
  paginationModel,
  onPaginationModelChange,
  rowCount,
  empty,
}: MobileRowsProps<R>) {
  const visible = columns.filter((c) => !hidden.includes(c.field) && c.field !== "__check__");
  const actions = visible.find((c) => c.type === "actions" || c.field === "actions");
  const content = visible.filter((c) => c !== actions);
  const [title, ...rest] = content;
  const details = fields
    ? fields.map((f) => rest.find((c) => c.field === f)).filter((c): c is GridColDef<R> => Boolean(c))
    : rest.slice(0, 4);

  const { page, pageSize } = paginationModel;
  const total = paginationMode === "server" ? (rowCount ?? rows.length) : rows.length;
  const shown = paginationMode === "server" ? rows : rows.slice(page * pageSize, page * pageSize + pageSize);
  const first = total === 0 ? 0 : page * pageSize + 1;
  const last = Math.min(total, page * pageSize + pageSize);
  const id = (row: R): GridRowId => (getRowId ? getRowId(row) : (row as unknown as { id: GridRowId }).id);

  if (loading && shown.length === 0) {
    return (
      <Stack gap={1} sx={{ p: 1.5 }} aria-busy="true">
        {[0, 1, 2, 3].map((n) => (
          <Box key={n} sx={{ border: 1, borderColor: "divider", borderRadius: 2, p: 1.75 }}>
            <Skeleton width="60%" height={22} />
            <Skeleton width="40%" height={16} />
            <Skeleton width="80%" height={16} />
          </Box>
        ))}
      </Stack>
    );
  }

  if (shown.length === 0) {
    return <Box sx={{ minHeight: 320, display: "flex" }}>{empty}</Box>;
  }

  return (
    <Box sx={{ opacity: loading ? 0.6 : 1, transition: "opacity .15s ease-out" }}>
      <Stack component="ul" gap={1} sx={{ listStyle: "none", m: 0, p: 1.5 }}>
        {shown.map((row) => {
          const rowId = id(row);
          const body = (
            <>
              {title && (
                <Box sx={{ fontSize: 14, fontWeight: 600, minWidth: 0, width: "100%" }}>{renderCell(title, row, rowId)}</Box>
              )}
              {details.length > 0 && (
                <Box
                  component="dl"
                  sx={{
                    m: 0,
                    mt: 1,
                    display: "grid",
                    gridTemplateColumns: "minmax(88px, auto) 1fr",
                    columnGap: 1.5,
                    rowGap: 0.5,
                    width: "100%",
                    fontSize: 13,
                  }}
                >
                  {details.map((column) => (
                    <Box key={column.field} sx={{ display: "contents" }}>
                      <Typography component="dt" sx={{ fontSize: 12, color: "text.secondary", alignSelf: "center" }}>
                        {column.headerName}
                      </Typography>
                      <Box component="dd" sx={{ m: 0, minWidth: 0, display: "flex", alignItems: "center", overflowWrap: "anywhere" }}>
                        {renderCell(column, row, rowId)}
                      </Box>
                    </Box>
                  ))}
                </Box>
              )}
            </>
          );

          return (
            <Box
              component="li"
              key={rowId}
              sx={{ border: 1, borderColor: "divider", borderRadius: 2, bgcolor: "background.paper", overflow: "hidden" }}
            >
              {onRowClick ? (
                <ButtonBase
                  onClick={() => onRowClick(row)}
                  sx={{
                    display: "block",
                    width: "100%",
                    textAlign: "left",
                    p: 1.75,
                    "&:hover": { bgcolor: "action.hover" },
                    "&.Mui-focusVisible": { outline: 2, outlineColor: "primary.main", outlineOffset: -2 },
                  }}
                >
                  {body}
                </ButtonBase>
              ) : (
                <Box sx={{ p: 1.75 }}>{body}</Box>
              )}
              {actions && (
                <Box sx={{ px: 1.75, py: 1, borderTop: 1, borderColor: "divider", display: "flex", justifyContent: "flex-end" }}>
                  {renderCell(actions, row, rowId)}
                </Box>
              )}
            </Box>
          );
        })}
      </Stack>

      <Stack
        direction="row"
        alignItems="center"
        justifyContent="space-between"
        sx={{ px: 2, py: 1, borderTop: 1, borderColor: "divider" }}
      >
        <Typography sx={{ fontSize: 12, color: "text.secondary", fontVariantNumeric: "tabular-nums" }}>
          {first.toLocaleString()}–{last.toLocaleString()} of {total.toLocaleString()}
        </Typography>
        <Stack direction="row" gap={0.5}>
          <IconButton
            size="small"
            aria-label="Previous page"
            disabled={page === 0}
            onClick={() => onPaginationModelChange({ page: page - 1, pageSize })}
          >
            <ChevronLeftIcon />
          </IconButton>
          <IconButton
            size="small"
            aria-label="Next page"
            disabled={last >= total}
            onClick={() => onPaginationModelChange({ page: page + 1, pageSize })}
          >
            <ChevronRightIcon />
          </IconButton>
        </Stack>
      </Stack>
    </Box>
  );
}
