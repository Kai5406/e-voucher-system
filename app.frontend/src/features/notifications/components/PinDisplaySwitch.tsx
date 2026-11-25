import { useEffect, useState } from "react";
import { Alert, FormControlLabel, Switch, Typography } from "@mui/material";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { getPinDisplay, setPinDisplay, type PinDisplay } from "../api";

/**
 * Show PINs on the SMS log, for this office. Only with the log driver,
 * where nothing is sent and the log is the only place a PIN exists (a
 * demo). Changing it needs notifications.show_pins.
 */
export default function PinDisplaySwitch() {
  const { can } = useAuth();
  const toast = useToast();
  const [state, setState] = useState<PinDisplay | null>(null);
  const mayChange = can("notifications.show_pins");

  useEffect(() => {
    if (!mayChange) return;
    getPinDisplay()
      .then(setState)
      .catch(() => setState(null));
  }, [mayChange]);

  if (!mayChange || state === null) return null;

  const toggle = async (show: boolean) => {
    try {
      setState(await setPinDisplay(show));
      toast.success(show ? "New PIN messages will show the PIN." : "PINs are hidden again.");
    } catch {
      toast.error("The setting was not saved.");
    }
  };

  return (
    <Alert severity={state.show_pins && state.applies ? "warning" : "info"} sx={{ mb: 2 }}>
      <FormControlLabel
        sx={{ mr: 0 }}
        control={
          <Switch
            size="small"
            checked={state.show_pins}
            onChange={(e) => void toggle(e.target.checked)}
          />
        }
        label="Show PINs on this log (this office only)"
      />
      <Typography variant="body2" sx={{ mt: 0.5 }}>
        {state.applies
          ? "Messages are not sent (log driver), so this log is the only place a PIN exists. Applies to new messages only. Use for demos."
          : `Has no effect: messages go out through ${state.gateway}, and PINs stay hidden.`}
      </Typography>
    </Alert>
  );
}
