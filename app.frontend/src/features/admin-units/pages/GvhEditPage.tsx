import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import GvhForm from "../components/GvhForm";
import { getGvh, updateGvh } from "../api";
import type { GvhRecord } from "../types";

export default function GvhEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [gvh, setGvh] = useState<GvhRecord | null>(null);
  useEffect(() => { void getGvh(id).then(setGvh); }, [id]);
  if (!gvh) return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;

  const submit = async (values: { ta_id: string; code: string; name: string }) => {
    await updateGvh(id, values);
    navigate("/admin-units/gvhs");
  };

  return (
    <>
      <PageHeader
        title={`Edit ${gvh.name}`}
        crumbs={[{ label: "GVHs", to: "/admin-units/gvhs" }, { label: gvh.name }, { label: "Edit" }]}
      />
      <GvhForm
        mode="edit"
        defaultValues={{
          district_id: gvh.traditional_authority?.district?.id ?? "",
          ta_id: gvh.ta_id,
          code: gvh.code,
          name: gvh.name,
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
