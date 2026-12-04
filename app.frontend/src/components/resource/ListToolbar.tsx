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
 * In-card toolbar (rendered inside `ResourceTable` via its `toolbar` prop):
 * search on the left, primary actions on the right. Slim, dialo-style.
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
        gap: 1.25,
        alignItems: "center",
        px: 2,
        py: 1.25,
        flexWrap: "wrap",
      }}
    >
      <TextField
        value={search}
        onChange={(event) => onSearchChange(event.target.value)}
        placeholder={searchPlaceholder}
        sx={{
          width: { xs: "100%", sm: 280 },
          "& .MuiOutlinedInput-root": { fontSize: 13 },
          "& .MuiOutlinedInput-input": { padding: "6px 10px" },
        }}
        InputProps={{
          startAdornment: (
            <InputAdornment position="start" sx={{ mr: 0.5 }}>
              <SearchIcon sx={{ fontSize: 16, color: "text.disabled" }} />
            </InputAdornment>
          ),
        }}
      />
      {actions && (
        <Box sx={{ display: "flex", gap: 1, flexWrap: "wrap", alignItems: "center", ml: { xs: 0, sm: "auto" } }}>{actions}</Box>
      )}
    </Box>
  );
}
