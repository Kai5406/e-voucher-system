import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import PackageForm from "../components/PackageForm";
import { getPackage, updatePackage } from "../api";
import type { PackageFormValues } from "../schema";
import type { PackageRecord } from "../types";

export default function PackageEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [pkg, setPkg] = useState<PackageRecord | null>(null);

  useEffect(() => { void getPackage(id).then(setPkg); }, [id]);

  if (!pkg) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  const submit = async (values: PackageFormValues) => {
    await updatePackage(id, {
      season_id: values.season_id,
      name: values.name,
      type: values.type,
      covers: values.type === "COMBO" ? values.covers : undefined,
      is_active: values.is_active,
      allows_partial_redemption: values.allows_partial_redemption,
      items: values.items.map((item, index) => ({ ...item, order: index })),
    });
    navigate(`/packages/${id}`);
  };

  return (
    <>
      <PageHeader
        title={`Edit ${pkg.name}`}
        crumbs={[{ label: "Packages", to: "/packages" }, { label: pkg.name, to: `/packages/${id}` }, { label: "Edit" }]}
      />
      <PackageForm
        mode="edit"
        itemsFrozen={Boolean(pkg.has_vouchers)}
        defaultValues={{
          season_id: pkg.season_id,
          name: pkg.name,
          type: pkg.type,
          covers: pkg.covers ?? [],
          is_active: pkg.is_active,
          allows_partial_redemption: pkg.allows_partial_redemption,
          items: (pkg.items ?? []).map((item) => ({
            input_name: item.input_name,
            unit: item.unit,
            quantity: item.quantity,
          })),
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
