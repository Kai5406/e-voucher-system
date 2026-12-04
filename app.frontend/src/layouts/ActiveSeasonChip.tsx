import { useEffect, useState } from "react";
import { Chip } from "@mui/material";
import { useLocation } from "react-router-dom";
import { useAuth } from "../context/AuthContext";
import { listSeasons } from "../features/seasons/api";
import type { SeasonRecord } from "../features/seasons/types";

/**
 * The season the programme is running now, read from the server.
 *
 * This used to be the literal text "2025/26 Season", so activating a new
 * season on the Seasons page changed nothing up here. It re-reads on every
 * page change and office switch: activating a season ends on a navigation
 * back to the list, and each office keeps its own seasons.
 */
export default function ActiveSeasonChip() {
  const { user } = useAuth();
  const { pathname } = useLocation();
  const officeId = user?.office?.id;
  const [active, setActive] = useState<SeasonRecord | null | undefined>(undefined);

  useEffect(() => {
    let cancelled = false;

    listSeasons()
      .then((seasons) => {
        if (!cancelled) {
          setActive(seasons.find((season) => season.is_active) ?? null);
        }
      })
      .catch(() => {
        // A role without access to seasons simply sees no chip.
        if (!cancelled) {
          setActive(undefined);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [pathname, officeId]);

  if (active === undefined) {
    return null;
  }

  return (
    <Chip
      label={active ? `${active.name} Season` : "No active season"}
      color={active ? "default" : "warning"}
      variant="outlined"
      size="small"
      sx={{ fontWeight: 700, display: { xs: "none", sm: "inline-flex" } }}
    />
  );
}
