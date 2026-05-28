import type { ReactNode } from "react";
import { Box, InputAdornment, TextField } from "@mui/material";
import SearchIcon from "@mui/icons-material/esm/Search";

interface ListToolbarProps {
  search: string;
  onSearchChange: (value: string) => void;
  searchPlaceholder?: string;
  actions?: ReactNode;
}

/**
 * Standard list toolbar: search on the left, primary actions on the right —
 * sits directly above the resource table.
 */
export default function ListToolbar({
  search,
  onSearchChange,
  searchPlaceholder = "Search…",
  actions,
}: ListToolbarProps) {
  return (
    <Box
      sx={{
        display: "flex",
        gap: 1.5,
        alignItems: "center",
        justifyContent: "space-between",
        mb: 1.5,
        flexWrap: "wrap",
      }}
    >
      <TextField
        value={search}
        onChange={(event) => onSearchChange(event.target.value)}
        placeholder={searchPlaceholder}
        sx={{ width: { xs: "100%", sm: 280 } }}
        InputProps={{
          startAdornment: (
            <InputAdornment position="start">
              <SearchIcon sx={{ fontSize: 18, color: "text.disabled" }} />
            </InputAdornment>
          ),
        }}
      />
      {actions && <Box sx={{ display: "flex", gap: 1, ml: "auto" }}>{actions}</Box>}
    </Box>
  );
}
