import MenuItem from "@mui/material/MenuItem";
import TextField from "@mui/material/TextField";
import { FINGER_CODE } from "./types";

/** Every finger, in the scanner's order. */
export const FINGER_NAMES: Record<string, string> = {
  RIGHT_THUMB: "Right thumb",
  RIGHT_INDEX: "Right index",
  RIGHT_MIDDLE: "Right middle",
  RIGHT_RING: "Right ring",
  RIGHT_LITTLE: "Right little",
  LEFT_THUMB: "Left thumb",
  LEFT_INDEX: "Left index",
  LEFT_MIDDLE: "Left middle",
  LEFT_RING: "Left ring",
  LEFT_LITTLE: "Left little",
};

/**
 * Pick a finger beyond the ones asked for: a scarred thumb, a missing index.
 * Lists only the fingers not already shown, and resets after each pick.
 */
export default function AnotherFinger({
  exclude,
  disabled,
  onPick,
}: {
  exclude: string[];
  disabled?: boolean;
  onPick: (finger: string) => void;
}) {
  const options = Object.keys(FINGER_CODE).filter((f) => !exclude.includes(f));
  if (options.length === 0) return null;

  return (
    <TextField
      select
      size="small"
      label="Another finger"
      value=""
      disabled={disabled}
      onChange={(e) => onPick(e.target.value)}
      sx={{ minWidth: 180 }}
    >
      {options.map((finger) => (
        <MenuItem key={finger} value={finger}>
          {FINGER_NAMES[finger] ?? finger}
        </MenuItem>
      ))}
    </TextField>
  );
}
