import { useCallback, useEffect, useState } from "react";
import type { ReactNode } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Alert, Box, Button, Card, CardContent, Chip, CircularProgress, Divider, Stack, Typography } from "@mui/material";
import PersonIcon from "@mui/icons-material/esm/Person";
import FactCheckIcon from "@mui/icons-material/esm/FactCheck";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import FarmerPhoto from "../../farmers/components/FarmerPhoto";
import { getRosterEntry } from "../api";
import { MATCH_STATE_COLOURS, type RosterEntry } from "../types";
import RosterRowDialog from "../components/RosterRowDialog";

/**
 * One line of PMU's beneficiary list, in full.
 *
 * Three things, side by side where there is room: what PMU sent, untouched;
 * what the system made of it; and, once somebody was verified against it,
 * that person, with their photo, so the line and the person can be compared
 * at a glance. Releasing or excluding the line is in the Manage dialog, as on
 * the list.
 */
export default function RosterViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const [entry, setEntry] = useState<RosterEntry | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [managing, setManaging] = useState(false);

  const load = useCallback(async () => {
    try {
      setEntry(await getRosterEntry(id));
    } catch {
      setError("Unable to load this line of the list.");
    }
  }, [id]);

  useEffect(() => {
    void load();
  }, [load]);

  if (error) return <Alert severity="error">{error}</Alert>;
  if (!entry) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const farmer = entry.farmer ?? null;

  return (
    <Box>
      <PageHeader
        title={entry.name ?? "Unnamed line"}
        subtitle={`PMU serial ${entry.serial ?? "—"} · ${entry.fo_name ?? "No FO"}`}
        crumbs={[{ label: "Beneficiary list", to: "/roster" }, { label: entry.label }]}
        actions={
          can("roster.match") ? (
            <Button size="small" variant="outlined" onClick={() => setManaging(true)}>
              Manage
            </Button>
          ) : undefined
        }
      />

      <Box sx={{ display: "grid", gridTemplateColumns: { xs: "1fr", lg: "1fr 1fr" }, gap: 2.5, alignItems: "start" }}>
        <Card>
          <CardContent sx={{ p: 3 }}>
            <Stack direction="row" spacing={1} alignItems="center" sx={{ mb: 2 }}>
              <FactCheckIcon sx={{ fontSize: 18, color: "text.secondary" }} />
              <Eyebrow>On the PMU list</Eyebrow>
              <Chip
                size="small"
                label={entry.match_state_label}
                color={MATCH_STATE_COLOURS[entry.match_state]}
                variant={entry.match_state === "MATCHED" ? "filled" : "outlined"}
              />
            </Stack>
            <Grid2>
              <Fact label="Serial" mono>{entry.serial}</Fact>
              <Fact label="Name">{entry.name}</Fact>
              <Fact label="National ID" mono warn={!entry.national_id_well_formed}>
                {entry.national_id}
              </Fact>
              <Fact label="Gender">{entry.resolved_gender ?? entry.gender}</Fact>
              <Fact label="FO" mono>{entry.fo_code}</Fact>
              <Fact label="FO name">{entry.fo_name}</Fact>
              <Fact label="District">{entry.district_name}</Fact>
              <Fact label="EPA">{entry.epa_name}</Fact>
              <Fact label="Section" warn={!entry.placed}>{entry.section_name}</Fact>
              <Fact label="Address">{entry.add}</Fact>
            </Grid2>
            <Divider sx={{ my: 2 }} />
            <Grid2>
              <Fact label="Source file">{entry.source_file}</Fact>
              <Fact label="Sheet / row">{`${entry.source_sheet ?? "—"} · row ${entry.source_row}`}</Fact>
            </Grid2>
          </CardContent>
        </Card>

        <Card>
          <CardContent sx={{ p: 3 }}>
            <Stack direction="row" spacing={1} alignItems="center" sx={{ mb: 2 }}>
              <PersonIcon sx={{ fontSize: 18, color: "text.secondary" }} />
              <Eyebrow>Verified as</Eyebrow>
            </Stack>
            {farmer ? (
              <>
                <Stack direction="row" spacing={2.5}>
                  <FarmerPhoto farmerId={farmer.id} hasPhoto={farmer.has_photo ?? false} width={110} />
                  <Box sx={{ minWidth: 0 }}>
                    <Typography sx={{ fontSize: 20, fontWeight: 800 }}>{farmer.full_name}</Typography>
                    <Typography sx={{ fontFamily: "monospace", color: "text.secondary", fontSize: 13.5 }}>
                      {farmer.farmer_code} · ID {farmer.national_id ?? "—"}
                    </Typography>
                    <Stack direction="row" spacing={1} sx={{ mt: 1 }} flexWrap="wrap" useFlexGap>
                      {farmer.validation_status && <Chip size="small" label={farmer.validation_status.toLowerCase()} />}
                      <Chip
                        size="small"
                        variant="outlined"
                        color={(farmer.fingerprint_count ?? 0) === 0 ? "error" : "default"}
                        label={`Fingers ${farmer.fingerprint_count ?? 0}`}
                      />
                    </Stack>
                    <Button size="small" sx={{ mt: 1.5, px: 0 }} onClick={() => navigate(`/farmers/${farmer.id}`)}>
                      Open the farmer record
                    </Button>
                  </Box>
                </Stack>
                <Divider sx={{ my: 2 }} />
                <Grid2>
                  <Fact label="Phone" mono>{farmer.phone}</Fact>
                  <Fact label="Group">{farmer.group_name}</Fact>
                  <Fact label="Gender · age">
                    {[farmer.gender === "M" ? "Male" : farmer.gender === "F" ? "Female" : null, farmer.age].filter(Boolean).join(" · ") || null}
                  </Fact>
                  <Fact label="Verified">{farmer.created_at ? new Date(farmer.created_at).toLocaleString() : null}</Fact>
                  <Fact label="Matched by">
                    {[entry.match_method_label, entry.matched_by?.name].filter(Boolean).join(" · ") || null}
                  </Fact>
                  <Fact label="Matched on">{entry.matched_at ? new Date(entry.matched_at).toLocaleString() : null}</Fact>
                </Grid2>
                {entry.national_id && farmer.national_id && entry.national_id.toUpperCase() !== farmer.national_id.toUpperCase() && (
                  <Alert severity="warning" sx={{ mt: 2 }}>
                    The ID on the list ({entry.national_id}) differs from the card ({farmer.national_id}). The card's ID
                    stays on the beneficiary.
                  </Alert>
                )}
                {entry.match_note && (
                  <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 2 }}>Note: {entry.match_note}</Typography>
                )}
              </>
            ) : (
              <Typography sx={{ color: "text.secondary", fontSize: 14 }}>
                {entry.match_state === "DISCARDED"
                  ? "This line was excluded from the list."
                  : "Nobody has been verified against this line yet."}
              </Typography>
            )}
          </CardContent>
        </Card>
      </Box>

      <RosterRowDialog
        entry={managing ? entry : null}
        onClose={() => setManaging(false)}
        onChanged={async () => {
          setManaging(false);
          await load();
        }}
      />
    </Box>
  );
}

function Eyebrow({ children }: { children: ReactNode }) {
  return (
    <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary" }}>
      {children}
    </Typography>
  );
}

function Grid2({ children }: { children: ReactNode }) {
  return <Box sx={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 2 }}>{children}</Box>;
}

function Fact({ label, children, mono = false, warn = false }: { label: string; children: ReactNode; mono?: boolean; warn?: boolean }) {
  const empty = children === null || children === undefined || children === "";
  return (
    <Box sx={{ minWidth: 0 }}>
      <Typography sx={{ fontSize: 11, textTransform: "uppercase", letterSpacing: 0.6, color: "text.secondary", fontWeight: 700, mb: 0.25 }}>
        {label}
      </Typography>
      <Typography
        sx={{
          fontSize: 14,
          fontFamily: mono ? "monospace" : undefined,
          color: empty ? "text.disabled" : warn ? "warning.dark" : "text.primary",
          wordBreak: "break-word",
        }}
      >
        {empty ? "—" : children}
      </Typography>
    </Box>
  );
}
