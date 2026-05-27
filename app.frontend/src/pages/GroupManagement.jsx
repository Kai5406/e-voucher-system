import React, { useEffect, useMemo, useState } from "react";
import {
  Paper,
  Typography,
  Divider,
  Grid,
  TextField,
  MenuItem,
  Table,
  TableHead,
  TableRow,
  TableCell,
  TableBody,
} from "@mui/material";
import { apiGet } from "../services/api.js";

export default function GroupManagement() {
  const [district, setDistrict] = useState("");
  const [epa, setEpa] = useState("");
  const [q, setQ] = useState("");
  const [groups, setGroups] = useState([]);
  const [selectedId, setSelectedId] = useState("");
  const [selected, setSelected] = useState(null);
  const [memberSearch, setMemberSearch] = useState("");

  const loadGroups = async () => {
    const res = await apiGet("/groups", {
      district: district || undefined,
      epa: epa || undefined,
      q: q || undefined,
    });
    setGroups(res.data);
    if (selectedId && !res.data.find((g) => g.id === selectedId)) {
      setSelectedId("");
      setSelected(null);
    }
  };

  const loadSelected = async (id) => {
    if (!id) {
      setSelected(null);
      return;
    }
    const res = await apiGet("/groups/by-id", { id });
    setSelected(res.data);
  };

  useEffect(() => {
    loadGroups();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [district, epa, q]);

  useEffect(() => {
    loadSelected(selectedId);
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [selectedId]);

  const memberRows = useMemo(() => {
    const rows = selected?.members || [];
    const ms = memberSearch.trim().toLowerCase();
    if (!ms) return rows;
    return rows.filter(
      (m) =>
        String(m.fullName || "").toLowerCase().includes(ms) ||
        String(m.nationalId || "").toLowerCase().includes(ms) ||
        String(m.phone || "").toLowerCase().includes(ms)
    );
  }, [selected, memberSearch]);

  return (
    <Paper sx={{ p: 2 }}>
      <Typography variant="h6" sx={{ fontWeight: 800 }}>
        Group Management
      </Typography>
      <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
        Search groups, select one, and view/search members.
      </Typography>

      <Divider sx={{ mb: 2 }} />

      <Grid item xs={12} md={2}>
          <TextField
            select
            label="Select Group"
            value={selectedId}
            onChange={(e) => setSelectedId(e.target.value)}
            fullWidth
          >
            <MenuItem value="">(none)</MenuItem>
            {groups.map((g) => (
              <MenuItem key={g.id} value={g.id}>
                {g.name} ({g.id})
              </MenuItem>
            ))}
          </TextField>
        </Grid>
      

      {!selected ? (
        <Typography variant="body2" color="text.secondary">
          Select a group to view members.
        </Typography>
      ) : (
        <>
          <Paper variant="outlined" sx={{ p: 2, mb: 2 }}>
            <Typography sx={{ fontWeight: 800 }}>
              {selected.name} — {selected.id}
            </Typography>
            <Typography variant="body2" color="text.secondary">
              {selected.district} • {selected.epa} • {selected.section}
            </Typography>
            {selected.chairman && (
              <Typography variant="body2" sx={{ mt: 1 }}>
                Chairman: {selected.chairman.fullName} • {selected.chairman.phone} •{" "}
                {selected.chairman.nationalId}
              </Typography>
            )}
          </Paper>

          <TextField
            label="Search members (name / National ID / phone)"
            value={memberSearch}
            onChange={(e) => setMemberSearch(e.target.value)}
            fullWidth
            sx={{ mb: 2 }}
          />

          <Table size="small">
            <TableHead>
              <TableRow>
                <TableCell>Full Name</TableCell>
                <TableCell>National ID</TableCell>
                <TableCell>Phone</TableCell>
                <TableCell>Age</TableCell>
                <TableCell>Disability Status</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {memberRows.map((m, idx) => (
                <TableRow key={idx}>
                  <TableCell>{m.fullName}</TableCell>
                  <TableCell>{m.nationalId}</TableCell>
                  <TableCell>{m.phone}</TableCell>
                  <TableCell>{m.age}</TableCell>
                  <TableCell>{m.disabilityStatus}</TableCell>
                </TableRow>
              ))}
              {memberRows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={5} align="center">
                    No members found.
                  </TableCell>
                </TableRow>
              )}
            </TableBody>
          </Table>
        </>
      )}
    </Paper>
  );
}