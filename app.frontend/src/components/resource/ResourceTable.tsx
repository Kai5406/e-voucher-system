import { Paper } from "@mui/material";
import { DataGrid, type DataGridProps, type GridValidRowModel } from "@mui/x-data-grid";

/**
 * Shared list table for resources — a premium, themed DataGrid:
 * muted uppercase headers, hover rows, no cell focus outline, comfortable rows.
 * Generic over the row type so `columns: GridColDef<Row>[]` type-checks.
 */
export default function ResourceTable<R extends GridValidRowModel>(props: DataGridProps<R>) {
  return (
    <Paper variant="outlined" sx={{ borderRadius: 2, overflow: "hidden", borderColor: "divider" }}>
      <DataGrid<R>
        autoHeight
        disableColumnMenu
        disableRowSelectionOnClick
        columnHeaderHeight={44}
        rowHeight={52}
        pageSizeOptions={[10, 25, 50]}
        initialState={{ pagination: { paginationModel: { pageSize: 10 } } }}
        sx={{
          border: 0,
          fontSize: 14,
          "& .MuiDataGrid-columnHeaders": { backgroundColor: "#f6f8f6" },
          "& .MuiDataGrid-columnHeaderTitle": {
            fontSize: 11.5,
            fontWeight: 700,
            letterSpacing: 0.5,
            textTransform: "uppercase",
            color: "text.secondary",
          },
          "& .MuiDataGrid-columnSeparator": { display: "none" },
          "& .MuiDataGrid-cell": { borderColor: "rgba(28,43,31,0.06)" },
          "& .MuiDataGrid-row:hover": { backgroundColor: "rgba(46,125,32,0.04)" },
          "& .MuiDataGrid-cell:focus, & .MuiDataGrid-cell:focus-within": { outline: "none" },
          "& .MuiDataGrid-columnHeader:focus, & .MuiDataGrid-columnHeader:focus-within": {
            outline: "none",
          },
          "& .MuiDataGrid-footerContainer": { borderColor: "rgba(28,43,31,0.06)" },
        }}
        {...props}
      />
    </Paper>
  );
}
