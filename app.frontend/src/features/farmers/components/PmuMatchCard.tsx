import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { Box, Button, Card, CardContent, Chip, Stack, Typography } from "@mui/material";
import FactCheckIcon from "@mui/icons-material/esm/FactCheck";
import { getRosterEntry } from "../../roster/api";
import type { RosterEntry } from "../../roster/types";
import type { FarmerRecord } from "../types";

/**
 * The farmer beside their line on PMU's list.
 *
 * The farmer record exists to validate that list, so the two are shown
 * together, field by field: what PMU typed, and what was found on the card in
 * the field. A difference is marked, not hidden; it is usually a typing slip
 * on the list, and it is what a reviewer needs to see.
 */
export default function PmuMatchCard({ farmer, canSeeList }: { farmer: FarmerRecord; canSeeList: boolean }) {
  const navigate = useNavigate();
  const [line, setLine] = useState<RosterEntry | null>(null);
  const entryId = farmer.roster_entry?.id;

  useEffect(() => {
    if (!entryId || !canSeeList) return;
    getRosterEntry(entryId)
      .then(setLine)
      .catch(() => undefined);
  }, [entryId, canSeeList]);

  const status = farmer.roster_status;

  return (
    <Card>
      <CardContent sx={{ p: 3 }}>
        <Stack direction="row" alignItems="center" justifyContent="space-between" sx={{ mb: 2 }}>
          <Stack direction="row" spacing={1} alignItems="center">
            <FactCheckIcon sx={{ fontSize: 18, color: "text.secondary" }} />
            <Eyebrow>PMU beneficiary list</Eyebrow>
          </Stack>
          {status === "ON_LIST" && entryId && canSeeList && (
            <Button size="small" onClick={() => navigate(`/roster/${entryId}`)}>
              Open the line
            </Button>
          )}
          {status !== "ON_LIST" && canSeeList && (
            <Button size="small" variant="contained" onClick={() => navigate(`/matching/${farmer.id}`)}>
              Resolve
            </Button>
          )}
        </Stack>

        {status === "ON_LIST" ? (
          <>
            <Stack direction="row" spacing={1} alignItems="center" sx={{ mb: 2 }} flexWrap="wrap" useFlexGap>
              <Chip size="small" color="success" label="Verified against the list" />
              {line?.match_method_label && <Chip size="small" variant="outlined" label={line.match_method_label} />}
              {line?.matched_by && (
                <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                  by {line.matched_by.name}
                  {line.matched_at ? ` · ${new Date(line.matched_at).toLocaleDateString()}` : ""}
                </Typography>
              )}
            </Stack>

            <Box
              sx={{
                display: "grid",
                gridTemplateColumns: "110px 1fr 1fr",
                columnGap: 2,
                rowGap: 1,
                alignItems: "baseline",
                fontSize: 14,
              }}
            >
              <span />
              <Eyebrow>Found in the field</Eyebrow>
              <Eyebrow>On the PMU list</Eyebrow>
              <Compare label="Serial" field={null} list={line?.serial ?? farmer.roster_entry?.serial ?? null} mono />
              <Compare label="Name" field={farmer.full_name} list={line?.name ?? farmer.roster_entry?.name ?? null} />
              <Compare label="National ID" field={farmer.national_id} list={line?.national_id ?? null} mono />
              <Compare label="Gender" field={farmer.gender} list={line?.resolved_gender ?? line?.gender ?? null} />
              <Compare label="FO" field={farmer.group?.group_code ?? null} list={line?.fo_code ?? null} mono />
              <Compare label="Section" field={farmer.section?.name ?? null} list={line?.section_name ?? null} />
            </Box>
            {line?.match_note && (
              <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 2 }}>Note: {line.match_note}</Typography>
            )}
          </>
        ) : (
          <Box>
            <Chip
              size="small"
              color={status === "TO_CHECK" ? "warning" : "default"}
              variant="outlined"
              label={status === "TO_CHECK" ? "Not matched yet: still to check" : "Checked: not on the list"}
            />
            <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 1.5 }}>
              {status === "TO_CHECK"
                ? "This person was verified in the field, but no line on the PMU list is linked to them yet. Resolve finds the lines that might be theirs."
                : (farmer.roster_check_note ?? "Somebody searched the list and found no line for this person.")}
            </Typography>
            {status === "NOT_ON_LIST" && farmer.roster_checked_by && (
              <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 0.5 }}>
                Decided by {farmer.roster_checked_by.name}
                {farmer.roster_checked_at ? ` on ${new Date(farmer.roster_checked_at).toLocaleDateString()}` : ""}
              </Typography>
            )}
          </Box>
        )}
      </CardContent>
    </Card>
  );
}

function Eyebrow({ children }: { children: React.ReactNode }) {
  return (
    <Typography sx={{ fontSize: 11, fontWeight: 700, letterSpacing: 0.6, textTransform: "uppercase", color: "text.secondary" }}>
      {children}
    </Typography>
  );
}

/** One row of the side-by-side. A value that differs is marked in amber. */
function Compare({ label, field, list, mono = false }: { label: string; field: string | null; list: string | null; mono?: boolean }) {
  const comparable = field !== null && list !== null;
  const differs = comparable && field.trim().toUpperCase() !== list.trim().toUpperCase();
  const cell = (value: string | null) => (
    <Typography
      component="span"
      sx={{
        fontFamily: mono ? "monospace" : undefined,
        fontSize: 14,
        color: value === null ? "text.disabled" : differs ? "warning.dark" : "text.primary",
        fontWeight: differs ? 700 : 400,
        wordBreak: "break-word",
      }}
    >
      {value ?? "—"}
    </Typography>
  );
  return (
    <>
      <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>{label}</Typography>
      {cell(field)}
      {cell(list)}
    </>
  );
}
