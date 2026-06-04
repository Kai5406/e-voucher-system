import { Box, Stack, Typography } from "@mui/material";
import CheckIcon from "@mui/icons-material/esm/Check";

export type FlowStep = "scan" | "review" | "done";

const STEPS: { id: FlowStep; label: string; hint: string }[] = [
  { id: "scan", label: "Scan", hint: "Find the voucher" },
  { id: "review", label: "Review", hint: "Confirm the package" },
  { id: "done", label: "Done", hint: "Issue the inputs" },
];

const ORDER: Record<FlowStep, number> = { scan: 0, review: 1, done: 2 };

interface FlowStepperProps {
  current: FlowStep;
}

/**
 * Three-dot stepper for the redemption flow. Compact, premium — the dot
 * fills as steps complete and gets a maize ring on the active step.
 */
export default function FlowStepper({ current }: FlowStepperProps) {
  const currentIdx = ORDER[current];

  return (
    <Stack direction="row" alignItems="center" gap={1.25} sx={{ flexWrap: "nowrap" }}>
      {STEPS.map((step, i) => {
        const completed = i < currentIdx;
        const active = i === currentIdx;
        return (
          <Stack key={step.id} direction="row" alignItems="center" gap={1.25} sx={{ minWidth: 0 }}>
            <Stack direction="row" alignItems="center" gap={1}>
              <Box
                aria-current={active ? "step" : undefined}
                sx={{
                  width: 26,
                  height: 26,
                  borderRadius: "50%",
                  display: "grid",
                  placeItems: "center",
                  fontSize: 12,
                  fontWeight: 800,
                  flexShrink: 0,
                  bgcolor: completed || active ? "primary.main" : "rgba(28,43,31,0.06)",
                  color: completed || active ? "primary.contrastText" : "text.disabled",
                  boxShadow: active ? "0 0 0 4px rgba(249,168,37,0.25)" : "none",
                  transition: "box-shadow .15s ease, background-color .15s ease",
                }}
              >
                {completed ? <CheckIcon sx={{ fontSize: 16 }} /> : i + 1}
              </Box>
              <Box sx={{ display: { xs: "none", sm: "block" }, lineHeight: 1.2 }}>
                <Typography
                  sx={{
                    fontSize: 12,
                    fontWeight: 700,
                    color: active ? "text.primary" : "text.secondary",
                    lineHeight: 1.2,
                  }}
                >
                  {step.label}
                </Typography>
                <Typography sx={{ fontSize: 10.5, color: "text.disabled", lineHeight: 1.2 }}>
                  {step.hint}
                </Typography>
              </Box>
            </Stack>
            {i < STEPS.length - 1 && (
              <Box
                aria-hidden
                sx={{
                  width: { xs: 16, sm: 32 },
                  height: 2,
                  borderRadius: 1,
                  bgcolor: completed ? "primary.main" : "rgba(28,43,31,0.08)",
                  transition: "background-color .15s ease",
                }}
              />
            )}
          </Stack>
        );
      })}
    </Stack>
  );
}
