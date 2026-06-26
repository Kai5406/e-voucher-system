import { Box, Button, Stack, Typography } from "@mui/material";
import StoreIcon from "@mui/icons-material/esm/Store";
import LinkOffIcon from "@mui/icons-material/esm/LinkOff";
import EmailIcon from "@mui/icons-material/esm/Email";
import OpenInNewIcon from "@mui/icons-material/esm/OpenInNew";
import RefreshIcon from "@mui/icons-material/esm/Refresh";
import { useNavigate } from "react-router-dom";
import { useAuth } from "../../../../context/AuthContext";

interface UnlinkedDealerScreenProps {
  /** Re-runs the dashboard fetch — the admin may have linked the user
   *  while this tab is open. */
  onRetry: () => void;
}

/**
 * Blocking explanatory state for a dealer-role user whose account isn't
 * linked to any AgroDealer row. We render this BEFORE the scan input so the
 * user can't waste time looking up a voucher only to fail at confirm-time.
 *
 * Cues:
 *  - Big red-tinged badge so it doesn't read like a normal empty state
 *  - Plain-language explanation of what "linked" means and why it's needed
 *  - Concrete next steps for both audiences: dealer (ask admin) and admin
 *    (link the account themselves via the deep link)
 *  - Retry button — the admin may fix it from another tab.
 */
export default function UnlinkedDealerScreen({ onRetry }: UnlinkedDealerScreenProps) {
  const { can } = useAuth();
  const isAdmin = can("dealers.update");
  const navigate = useNavigate();

  return (
    <Box
      sx={{
        borderRadius: 3,
        border: 1,
        borderColor: "rgba(198,40,40,0.25)",
        bgcolor: "background.paper",
        overflow: "hidden",
        maxWidth: 720,
        mx: "auto",
        mt: { xs: 2, md: 4 },
      }}
    >
      <Stack
        direction={{ xs: "column", sm: "row" }}
        alignItems={{ sm: "center" }}
        gap={2}
        sx={{
          px: 3,
          py: 2.5,
          bgcolor: "rgba(198,40,40,0.05)",
          borderBottom: 1,
          borderColor: "rgba(198,40,40,0.18)",
        }}
      >
        <Box
          sx={{
            width: 52,
            height: 52,
            borderRadius: "50%",
            display: "grid",
            placeItems: "center",
            bgcolor: "rgba(198,40,40,0.12)",
            color: "#b71c1c",
            flexShrink: 0,
          }}
        >
          <LinkOffIcon sx={{ fontSize: 26 }} />
        </Box>
        <Box>
          <Typography
            sx={{
              fontSize: 11,
              fontWeight: 700,
              letterSpacing: 0.7,
              textTransform: "uppercase",
              color: "#b71c1c",
              opacity: 0.85,
            }}
          >
            Account setup incomplete
          </Typography>
          <Typography
            sx={{
              fontFamily: '"Albert Sans", sans-serif',
              fontSize: 20,
              fontWeight: 800,
              color: "text.primary",
              lineHeight: 1.2,
              mt: 0.25,
            }}
          >
            Your account isn't linked to a dealer shop yet
          </Typography>
        </Box>
      </Stack>

      <Box sx={{ px: 3, py: 2.5 }}>
        <Typography sx={{ fontSize: 14, color: "text.secondary", lineHeight: 1.55 }}>
          You're signed in as a dealer, but no shop is connected to your account.
          Until an administrator links your account to your shop, you can sign in but
          you can't redeem vouchers.
        </Typography>

        <Box
          sx={{
            mt: 2,
            borderRadius: 2,
            border: 1,
            borderColor: "divider",
            bgcolor: "rgba(0,110,182,0.04)",
            p: 2,
          }}
        >
          <Stack direction="row" gap={1.25} alignItems="flex-start">
            <StoreIcon sx={{ fontSize: 18, color: "primary.dark", mt: 0.25, flexShrink: 0 }} />
            <Box>
              <Typography sx={{ fontSize: 13, fontWeight: 700, color: "primary.dark" }}>
                What to do
              </Typography>
              {isAdmin ? (
                <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 0.5 }}>
                  Open the agro-dealer record for this shop, pick your user account
                  in the <strong>Linked user</strong> field, and save. Then come back
                  and refresh.
                </Typography>
              ) : (
                <Typography sx={{ fontSize: 13, color: "text.secondary", mt: 0.5 }}>
                  Contact your programme administrator and ask them to open
                  <strong> Agro-dealers → your shop → Linked user</strong> and select
                  your account. Then refresh this page.
                </Typography>
              )}
            </Box>
          </Stack>
        </Box>

        <Stack
          direction={{ xs: "column-reverse", sm: "row" }}
          gap={1}
          sx={{ mt: 2.5, alignItems: { sm: "center" } }}
        >
          {!isAdmin && (
            <Button
              variant="text"
              color="inherit"
              startIcon={<EmailIcon sx={{ fontSize: 16 }} />}
              href="mailto:?subject=Please%20link%20my%20dealer%20account&body=Hello%2C%20my%20redemption%20portal%20account%20isn%27t%20linked%20to%20my%20shop%20yet.%20Could%20you%20open%20Agro-dealers%20%E2%86%92%20my%20shop%20%E2%86%92%20Linked%20user%20and%20select%20my%20account%3F%20Thanks."
              sx={{ fontWeight: 600, fontSize: 13 }}
            >
              Email admin
            </Button>
          )}
          {isAdmin && (
            <Button
              variant="contained"
              color="primary"
              startIcon={<OpenInNewIcon sx={{ fontSize: 16 }} />}
              onClick={() => navigate("/agro-dealers")}
              sx={{ fontWeight: 700 }}
            >
              Open Agro-dealers
            </Button>
          )}
          <Box sx={{ flex: 1 }} />
          <Button
            variant="outlined"
            color="inherit"
            startIcon={<RefreshIcon sx={{ fontSize: 16 }} />}
            onClick={onRetry}
            sx={{ fontWeight: 600, fontSize: 13 }}
          >
            I've been linked — refresh
          </Button>
        </Stack>
      </Box>
    </Box>
  );
}
