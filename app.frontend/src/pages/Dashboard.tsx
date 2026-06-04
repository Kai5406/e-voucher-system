import { useMemo } from "react";
import { Box, Stack, Typography } from "@mui/material";
import { useAuth } from "../context/AuthContext";
import { useLocalStorage } from "../lib/useLocalStorage";
import { isVisibleToUser } from "../lib/authz";
import { dashboards } from "../dashboards/registry";
import DashboardPicker from "../dashboards/DashboardPicker";

export default function Dashboard() {
  const { can } = useAuth();

  const visible = useMemo(
    () => dashboards.filter((d) => isVisibleToUser(d, can)),
    [can],
  );

  const fallback = visible[0]?.id ?? "";
  const [selectedId, setSelectedId] = useLocalStorage<string>("dashboard.selected", fallback);
  const selected = visible.find((d) => d.id === selectedId) ?? visible[0];

  if (!selected) {
    return (
      <Box>
        <Typography variant="h5" sx={{ mb: 0.5 }}>Dashboard</Typography>
        <Typography sx={{ color: "text.secondary" }}>
          No dashboards are available for your current permissions.
        </Typography>
      </Box>
    );
  }

  const Body = selected.component;

  return (
    <Box>
      <Stack
        direction={{ xs: "column", sm: "row" }}
        alignItems={{ sm: "flex-start" }}
        justifyContent="space-between"
        gap={2}
        sx={{ mb: 2.5 }}
      >
        <Box>
          <Typography variant="h5" sx={{ mb: 0.25 }}>
            {selected.label}
          </Typography>
          {selected.description && (
            <Typography sx={{ fontSize: 13, color: "text.secondary" }}>{selected.description}</Typography>
          )}
        </Box>
        <DashboardPicker dashboards={visible} value={selected.id} onChange={setSelectedId} />
      </Stack>
      <Body />
    </Box>
  );
}
