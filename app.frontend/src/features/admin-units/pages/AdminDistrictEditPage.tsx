import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import DistrictForm from "../components/DistrictForm";
import { getAdminDistrict, updateAdminDistrict } from "../api";
import { invalidateAdminUnitCaches } from "../pickers";
import type { DistrictFormValues } from "../schemas";
import type { AdminDistrictRecord } from "../types";

export default function AdminDistrictEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [district, setDistrict] = useState<AdminDistrictRecord | null>(null);

  useEffect(() => { void getAdminDistrict(id).then(setDistrict); }, [id]);

  if (!district) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  const submit = async (values: DistrictFormValues) => {
    await updateAdminDistrict(id, {
      region_id: values.region_id,
      code: values.code,
      vote_code: values.vote_code || null,
      name: values.name,
      sort_order: values.sort_order ?? 0,
    });
    invalidateAdminUnitCaches("districts");
    navigate("/admin-units/districts");
  };

  return (
    <>
      <PageHeader
        title={`Edit ${district.name}`}
        crumbs={[{ label: "Districts", to: "/admin-units/districts" }, { label: district.name }, { label: "Edit" }]}
      />
      <DistrictForm
        mode="edit"
        defaultValues={{
          region_id: district.region_id,
          code: district.code,
          vote_code: district.vote_code ?? "",
          name: district.name,
          sort_order: district.sort_order ?? 0,
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
