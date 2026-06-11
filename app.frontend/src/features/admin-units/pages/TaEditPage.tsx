import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import TaForm from "../components/TaForm";
import { getTa, updateTa } from "../api";
import type { TaFormValues } from "../schemas";
import type { TaRecord } from "../types";

export default function TaEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [ta, setTa] = useState<TaRecord | null>(null);
  useEffect(() => { void getTa(id).then(setTa); }, [id]);
  if (!ta) return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;

  const submit = async (values: TaFormValues) => {
    await updateTa(id, values);
    navigate("/admin-units/tas");
  };

  return (
    <>
      <PageHeader
        title={`Edit ${ta.name}`}
        crumbs={[{ label: "Traditional Authorities", to: "/admin-units/tas" }, { label: ta.name }, { label: "Edit" }]}
      />
      <TaForm
        mode="edit"
        defaultValues={{ district_id: ta.district_id, code: ta.code, name: ta.name }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
