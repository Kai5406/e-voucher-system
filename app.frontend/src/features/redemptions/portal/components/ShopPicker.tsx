import { useEffect, useState } from "react";
import { Alert, Autocomplete, Box, TextField, Typography } from "@mui/material";
import StorefrontIcon from "@mui/icons-material/esm/Storefront";
import { listDealers } from "../../../dealers/api";
import type { AgroDealerRecord } from "../../../dealers/types";

interface ShopPickerProps {
  value: string | null;
  onChange: (shopId: string | null) => void;
}

function shopLabel(shop: AgroDealerRecord): string {
  return [shop.shop_name, shop.shop_code, shop.district?.name].filter(Boolean).join(" · ");
}

/**
 * The shop a hand-over is booked to, for someone who works the counter for
 * any shop (the system admin). A dealer never sees this: their shop comes
 * from their account. Only accredited shops can be picked.
 */
export default function ShopPicker({ value, onChange }: ShopPickerProps) {
  const [shops, setShops] = useState<AgroDealerRecord[]>([]);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let alive = true;
    listDealers()
      .then((all) => {
        if (alive) setShops(all.filter((s) => s.accreditation_status === "ACCREDITED"));
      })
      .catch(() => {
        if (alive) setFailed(true);
      })
      .finally(() => {
        if (alive) setLoading(false);
      });
    return () => {
      alive = false;
    };
  }, []);

  const selected = shops.find((s) => s.id === value) ?? null;

  return (
    <Box sx={{ mb: 2.5, p: 2, border: 1, borderColor: "divider", borderRadius: 2, bgcolor: "background.paper" }}>
      <Typography sx={{ display: "flex", alignItems: "center", gap: 1, fontWeight: 700, fontSize: 14, mb: 1 }}>
        <StorefrontIcon sx={{ fontSize: 18, color: "primary.main" }} />
        Shop handing over the inputs
      </Typography>
      {failed ? (
        <Alert severity="error">Could not load the shops. Reload the page to try again.</Alert>
      ) : (
        <Autocomplete
          options={shops}
          loading={loading}
          value={selected}
          onChange={(_, shop) => onChange(shop?.id ?? null)}
          getOptionLabel={shopLabel}
          isOptionEqualToValue={(a, b) => a.id === b.id}
          renderInput={(params) => (
            <TextField {...params} size="small" placeholder="Search by shop name, code or district" inputProps={{ ...params.inputProps, "aria-label": "Shop" }} />
          )}
        />
      )}
      <Typography sx={{ fontSize: 12, color: "text.secondary", mt: 1 }}>
        Every hand-over you confirm is recorded against this shop, and under your name.
      </Typography>
    </Box>
  );
}
