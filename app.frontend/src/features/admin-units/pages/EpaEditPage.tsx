import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import EpaForm from "../components/EpaForm";
import { getEpa, updateEpa } from "../api";
import type { EpaFormValues } from "../schemas";
import type { EpaRecord } from "../types";

export default function EpaEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [epa, setEpa] = useState<EpaRecord | null>(null);
  useEffect(() => { void getEpa(id).then(setEpa); }, [id]);
  if (!epa) return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;

  const submit = async (values: EpaFormValues) => {
    await updateEpa(id, values);
    navigate("/admin-units/epas");
  };

  return (
    <>
      <PageHeader
        title={`Edit ${epa.name}`}
        crumbs={[{ label: "EPAs", to: "/admin-units/epas" }, { label: epa.name }, { label: "Edit" }]}
      />
      <EpaForm
        mode="edit"
        defaultValues={{ district_id: epa.district_id, code: epa.code, name: epa.name }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
