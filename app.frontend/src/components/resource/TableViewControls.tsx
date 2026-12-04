import { useState } from "react";
import {
  Box,
  Checkbox,
  Divider,
  IconButton,
  ListItemIcon,
  ListItemText,
  Menu,
  MenuItem,
  ToggleButton,
  ToggleButtonGroup,
  Tooltip,
  Typography,
} from "@mui/material";
import type { GridColDef, GridDensity, GridValidRowModel } from "@mui/x-data-grid";
import ViewColumnIcon from "@mui/icons-material/esm/ViewColumnOutlined";
import DensitySmallIcon from "@mui/icons-material/esm/DensitySmall";
import DensityMediumIcon from "@mui/icons-material/esm/DensityMedium";
import DensityLargeIcon from "@mui/icons-material/esm/DensityLarge";

interface TableViewControlsProps<R extends GridValidRowModel> {
  columns: readonly GridColDef<R>[];
  hidden: string[];
  onHiddenChange: (hidden: string[]) => void;
  density: GridDensity;
  onDensityChange: (density: GridDensity) => void;
}

/** Columns a person may hide. Selection and row actions always stay. */
export function hideableColumns<R extends GridValidRowModel>(columns: readonly GridColDef<R>[]) {
  return columns.filter(
    (column) =>
      column.hideable !== false &&
      column.type !== "actions" &&
      column.field !== "actions" &&
      column.field !== "__check__" &&
      Boolean(column.headerName),
  );
}

const DENSITIES: { value: GridDensity; label: string; icon: typeof DensitySmallIcon }[] = [
  { value: "compact", label: "Compact rows", icon: DensitySmallIcon },
  { value: "standard", label: "Standard rows", icon: DensityMediumIcon },
  { value: "comfortable", label: "Roomy rows", icon: DensityLargeIcon },
];

/**
 * The table's own view controls: which columns show, and how tall rows are.
 * One button opens one menu, so the toolbar stays quiet.
 */
export default function TableViewControls<R extends GridValidRowModel>({
  columns,
  hidden,
  onHiddenChange,
  density,
  onDensityChange,
}: TableViewControlsProps<R>) {
  const [anchor, setAnchor] = useState<HTMLElement | null>(null);
  const options = hideableColumns(columns);
  const hiddenCount = options.filter((c) => hidden.includes(c.field)).length;

  const toggle = (field: string) => {
    const isHidden = hidden.includes(field);
    // The last visible column cannot go: an empty table explains nothing.
    if (!isHidden && options.length - hiddenCount <= 1) return;
    onHiddenChange(isHidden ? hidden.filter((f) => f !== field) : [...hidden, field]);
  };

  return (
    <>
      <Tooltip title="Columns and row height">
        <IconButton
          size="small"
          aria-label="Columns and row height"
          aria-haspopup="menu"
          onClick={(e) => setAnchor(e.currentTarget)}
          sx={{
            border: 1,
            borderColor: hiddenCount > 0 ? "primary.main" : "divider",
            color: hiddenCount > 0 ? "primary.main" : "text.secondary",
            borderRadius: 1.5,
            width: 34,
            height: 34,
          }}
        >
          <ViewColumnIcon sx={{ fontSize: 19 }} />
        </IconButton>
      </Tooltip>
      <Menu
        anchorEl={anchor}
        open={Boolean(anchor)}
        onClose={() => setAnchor(null)}
        anchorOrigin={{ vertical: "bottom", horizontal: "right" }}
        transformOrigin={{ vertical: "top", horizontal: "right" }}
        slotProps={{ paper: { sx: { minWidth: 240, maxHeight: 440, mt: 0.5 } } }}
      >
        <Box sx={{ px: 2, pt: 1, pb: 1 }}>
          <Typography sx={{ fontSize: 12, fontWeight: 700, color: "text.secondary", mb: 0.75 }}>Row height</Typography>
          <ToggleButtonGroup
            exclusive
            size="small"
            value={density}
            onChange={(_, next: GridDensity | null) => next && onDensityChange(next)}
            fullWidth
          >
            {DENSITIES.map(({ value, label, icon: Icon }) => (
              <ToggleButton key={value} value={value} aria-label={label} sx={{ py: 0.5 }}>
                <Tooltip title={label}>
                  <Icon sx={{ fontSize: 18 }} />
                </Tooltip>
              </ToggleButton>
            ))}
          </ToggleButtonGroup>
        </Box>
        {options.length > 0 && <Divider />}
        {options.length > 0 && (
          <Typography sx={{ fontSize: 12, fontWeight: 700, color: "text.secondary", px: 2, pt: 1.25, pb: 0.5 }}>
            Columns
          </Typography>
        )}
        {options.map((column) => {
          const shown = !hidden.includes(column.field);
          return (
            <MenuItem key={column.field} dense onClick={() => toggle(column.field)} sx={{ py: 0.25 }}>
              <ListItemIcon>
                <Checkbox size="small" edge="start" checked={shown} tabIndex={-1} disableRipple />
              </ListItemIcon>
              <ListItemText primaryTypographyProps={{ fontSize: 13 }}>{column.headerName}</ListItemText>
            </MenuItem>
          );
        })}
        {hiddenCount > 0 && <Divider />}
        {hiddenCount > 0 && (
          <MenuItem dense onClick={() => onHiddenChange([])} sx={{ fontSize: 13, color: "primary.main", fontWeight: 600 }}>
            Show all columns
          </MenuItem>
        )}
      </Menu>
    </>
  );
}
