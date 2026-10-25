import { useState } from "react";
import Alert from "@mui/material/Alert";
import AlertTitle from "@mui/material/AlertTitle";
import Button from "@mui/material/Button";
import Dialog from "@mui/material/Dialog";
import DialogActions from "@mui/material/DialogActions";
import DialogContent from "@mui/material/DialogContent";
import DialogTitle from "@mui/material/DialogTitle";
import FormControlLabel from "@mui/material/FormControlLabel";
import Radio from "@mui/material/Radio";
import RadioGroup from "@mui/material/RadioGroup";
import Stack from "@mui/material/Stack";
import TextField from "@mui/material/TextField";
import Typography from "@mui/material/Typography";
import { useToast } from "../../../lib/toast";
import { setNumberFormat } from "../api";
import type { FormatOption, VoucherCodeFormat } from "../types";

interface Props {
  open: boolean;
  formats: FormatOption[];
  current: VoucherCodeFormat;
  onClose: () => void;
  onDone: () => void;
}

/**
 * Pick the format for numbers issued from now on.
 *
 * Each option carries its own consequence next to it, rather than in help text
 * somebody has to go looking for. The choice between these two is a trade — a
 * number you can print in advance against a number nobody can guess — and the
 * person making it should be able to see both sides without leaving the dialog.
 */
export default function ChangeFormatDialog({
  open,
  formats,
  current,
  onClose,
  onDone,
}: Props) {
  const toast = useToast();
  const [chosen, setChosen] = useState<VoucherCodeFormat>(current);
  const [note, setNote] = useState("");
  const [saving, setSaving] = useState(false);

  const selected = formats.find((f) => f.value === chosen);
  const changed = chosen !== current;

  const save = async () => {
    setSaving(true);
    try {
      const result = await setNumberFormat({
        format: chosen,
        note: note.trim() || undefined,
      });
      toast.success(result.meta.message);
      onDone();
    } catch {
      toast.error("Could not change the format.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog
      open={open}
      onClose={saving ? undefined : onClose}
      maxWidth="sm"
      fullWidth
    >
      <DialogTitle>Number format for new vouchers</DialogTitle>
      <DialogContent>
        <RadioGroup
          value={chosen}
          onChange={(event) =>
            setChosen(event.target.value as VoucherCodeFormat)
          }
        >
          <Stack spacing={2}>
            {formats.map((format) => (
              <Stack key={format.value} spacing={0.5}>
                <FormControlLabel
                  value={format.value}
                  control={<Radio />}
                  label={
                    <Stack>
                      <Typography variant="body1">
                        {format.label}
                        {format.value === current && " (in use now)"}
                      </Typography>
                      <Typography variant="caption" color="text.secondary">
                        Looks like {format.example}
                      </Typography>
                    </Stack>
                  }
                />
                <Typography
                  variant="caption"
                  color={format.guessable ? "warning.main" : "success.main"}
                  sx={{ pl: 4 }}
                >
                  {format.guessable
                    ? "Can be guessed from another number. Can be printed before anybody is enrolled."
                    : "Cannot be guessed. Cannot be printed in advance — the number does not exist until the voucher does."}
                </Typography>
              </Stack>
            ))}
          </Stack>
        </RadioGroup>

        {selected?.guessable && changed && (
          <Alert severity="warning" sx={{ mt: 3 }}>
            <AlertTitle>The counter must check the person</AlertTitle>
            Once numbers run in order, the number alone is not proof of anything
            — whoever holds the paper can read off the next one. A fingerprint
            or ID check at redemption stops being optional.
          </Alert>
        )}

        <Alert severity="info" sx={{ mt: 2 }}>
          Vouchers already issued <strong>do not change</strong>. No printed
          sheet becomes wrong because of this. Renumbering what already exists
          is a separate, deliberate step.
        </Alert>

        <TextField
          label="Why (optional)"
          placeholder="e.g. PMU instruction of 24 October"
          fullWidth
          multiline
          minRows={2}
          value={note}
          onChange={(event) => setNote(event.target.value)}
          sx={{ mt: 3 }}
          helperText="Recorded against the change. Somebody will ask in six months."
        />
      </DialogContent>
      <DialogActions>
        <Button onClick={onClose} disabled={saving}>
          Cancel
        </Button>
        <Button
          variant="contained"
          onClick={() => void save()}
          disabled={saving || !changed}
        >
          {changed ? "Use this format" : "No change"}
        </Button>
      </DialogActions>
    </Dialog>
  );
}
