import { useMemo } from "react";
import { Box, Stack, Typography } from "@mui/material";
import ArrowForwardIcon from "@mui/icons-material/esm/ArrowForward";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import { reports, type ReportCategory, type ReportSpec } from "../registry";

function tint(hex: string, alpha: number): string {
  const r = parseInt(hex.slice(1, 3), 16);
  const g = parseInt(hex.slice(3, 5), 16);
  const b = parseInt(hex.slice(5, 7), 16);
  return `rgba(${r}, ${g}, ${b}, ${alpha})`;
}

function ReportTile({ spec }: { spec: ReportSpec }) {
  const navigate = useNavigate();
  const Icon = spec.icon;

  return (
    <Box
      onClick={() => navigate(`/reports/${spec.slug}`)}
      role="link"
      tabIndex={0}
      onKeyDown={(e) => {
        if (e.key === "Enter") navigate(`/reports/${spec.slug}`);
      }}
      sx={{
        position: "relative",
        cursor: "pointer",
        borderRadius: 2,
        border: 1,
        borderColor: "divider",
        bgcolor: "background.paper",
        overflow: "hidden",
        transition: "transform .14s ease, box-shadow .14s ease, border-color .14s ease",
        outline: "none",
        "&:hover, &:focus-visible": {
          transform: "translateY(-2px)",
          boxShadow: `0 12px 24px ${tint(spec.accent, 0.14)}`,
          borderColor: tint(spec.accent, 0.4),
        },
        "&:focus-visible": {
          boxShadow: `0 0 0 3px ${tint(spec.accent, 0.25)}`,
        },
      }}
    >
      <Box sx={{ height: 4, bgcolor: spec.accent }} />
      <Box sx={{ p: 2.5 }}>
        <Stack direction="row" alignItems="flex-start" gap={1.5} sx={{ mb: 1.5 }}>
          <Box
            sx={{
              width: 40,
              height: 40,
              borderRadius: 1.5,
              display: "grid",
              placeItems: "center",
              bgcolor: tint(spec.accent, 0.1),
              color: spec.accent,
              flexShrink: 0,
            }}
          >
            <Icon sx={{ fontSize: 22 }} />
          </Box>
          <Box sx={{ minWidth: 0 }}>
            <Typography
              sx={{
                fontSize: 10.5,
                fontWeight: 700,
                letterSpacing: 1,
                textTransform: "uppercase",
                color: spec.accent,
                lineHeight: 1,
                mb: 0.5,
              }}
            >
              {spec.category}
            </Typography>
            <Typography
              sx={{
                fontFamily: '"Albert Sans", sans-serif',
                fontSize: 17,
                fontWeight: 700,
                lineHeight: 1.2,
              }}
            >
              {spec.name}
            </Typography>
          </Box>
        </Stack>
        <Typography
          sx={{
            fontSize: 13.5,
            color: "text.secondary",
            lineHeight: 1.45,
            mb: 2,
            minHeight: 38,
          }}
        >
          {spec.question}
        </Typography>
        <Stack
          direction="row"
          alignItems="center"
          gap={0.5}
          sx={{
            fontSize: 12,
            fontWeight: 700,
            color: spec.accent,
            letterSpacing: 0.3,
          }}
        >
          Open report
          <ArrowForwardIcon sx={{ fontSize: 14 }} />
        </Stack>
      </Box>
    </Box>
  );
}

export default function ReportsIndexPage() {
  const grouped = useMemo(() => {
    const groups: Record<ReportCategory, ReportSpec[]> = { Reach: [], Operations: [] };
    reports.forEach((r) => groups[r.category].push(r));
    return groups;
  }, []);

  const categories: ReportCategory[] = ["Reach", "Operations"];

  return (
    <>
      <PageHeader
        title="Reports"
        subtitle="A short library of focused reports. Each one answers a single question and exports cleanly to CSV."
      />

      <Stack spacing={3}>
        {categories.map((cat) => (
          <Box key={cat}>
            <Typography
              sx={{
                fontSize: 11,
                fontWeight: 700,
                letterSpacing: 1.2,
                textTransform: "uppercase",
                color: "text.secondary",
                mb: 1.5,
              }}
            >
              {cat}
            </Typography>
            <Box
              sx={{
                display: "grid",
                gridTemplateColumns: { xs: "1fr", sm: "1fr 1fr", lg: "repeat(3, 1fr)" },
                gap: 2,
              }}
            >
              {grouped[cat].map((spec) => (
                <ReportTile key={spec.slug} spec={spec} />
              ))}
            </Box>
          </Box>
        ))}
      </Stack>
    </>
  );
}
