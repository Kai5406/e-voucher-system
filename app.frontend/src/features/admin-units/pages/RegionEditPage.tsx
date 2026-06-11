import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import RegionForm from "../components/RegionForm";
import { getRegion, updateRegion } from "../api";
import { invalidateAdminUnitCaches } from "../pickers";
import type { RegionFormValues } from "../schemas";
import type { RegionRecord } from "../types";

export default function RegionEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [region, setRegion] = useState<RegionRecord | null>(null);

  useEffect(() => { void getRegion(id).then(setRegion); }, [id]);

  if (!region) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  const submit = async (values: RegionFormValues) => {
    await updateRegion(id, values);
    invalidateAdminUnitCaches("regions");
    navigate("/admin-units/regions");
  };

  return (
    <>
      <PageHeader
        title={`Edit ${region.name}`}
        crumbs={[{ label: "Regions", to: "/admin-units/regions" }, { label: region.name }, { label: "Edit" }]}
      />
      <RegionForm
        mode="edit"
        defaultValues={{ code: region.code, name: region.name }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
