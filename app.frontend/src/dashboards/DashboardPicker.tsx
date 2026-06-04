import { Box, FormControl, ListItemIcon, ListItemText, MenuItem, Select, Typography } from "@mui/material";
import type { DashboardConfig } from "./types";

interface DashboardPickerProps {
  dashboards: DashboardConfig[];
  value: string;
  onChange: (id: string) => void;
}

export default function DashboardPicker({ dashboards, value, onChange }: DashboardPickerProps) {
  if (dashboards.length <= 1) return null;
  const selected = dashboards.find((d) => d.id === value) ?? dashboards[0];

  return (
    <FormControl size="small" sx={{ minWidth: 220 }}>
      <Select
        value={value}
        onChange={(event) => onChange(event.target.value)}
        renderValue={() => {
          const Icon = selected.icon;
          return (
            <Box sx={{ display: "flex", alignItems: "center", gap: 1 }}>
              <Icon sx={{ fontSize: 16, color: "text.secondary" }} />
              <Typography sx={{ fontSize: 13, fontWeight: 600 }}>{selected.label}</Typography>
            </Box>
          );
        }}
      >
        {dashboards.map((d) => {
          const Icon = d.icon;
          return (
            <MenuItem key={d.id} value={d.id} sx={{ py: 1 }}>
              <ListItemIcon sx={{ minWidth: 32 }}>
                <Icon sx={{ fontSize: 18 }} />
              </ListItemIcon>
              <ListItemText
                primary={<Typography sx={{ fontSize: 13, fontWeight: 600 }}>{d.label}</Typography>}
                secondary={
                  d.description ? (
                    <Typography sx={{ fontSize: 11, color: "text.secondary" }}>
                      {d.description}
                    </Typography>
                  ) : null
                }
              />
            </MenuItem>
          );
        })}
      </Select>
    </FormControl>
  );
}
