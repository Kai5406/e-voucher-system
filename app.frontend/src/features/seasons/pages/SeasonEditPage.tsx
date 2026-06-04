import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import SeasonForm from "../components/SeasonForm";
import { getSeason, updateSeason } from "../api";
import type { SeasonFormValues } from "../schema";
import type { SeasonRecord } from "../types";

export default function SeasonEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [season, setSeason] = useState<SeasonRecord | null>(null);

  useEffect(() => { void getSeason(id).then(setSeason); }, [id]);

  if (!season) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  const submit = async (values: SeasonFormValues) => {
    await updateSeason(id, {
      name: values.name,
      year: values.year,
      starts_at: values.starts_at || null,
      ends_at: values.ends_at || null,
      is_active: values.is_active,
    });
    navigate(`/seasons/${id}`);
  };

  return (
    <>
      <PageHeader
        title={`Edit ${season.name}`}
        crumbs={[{ label: "Seasons", to: "/seasons" }, { label: season.name, to: `/seasons/${id}` }, { label: "Edit" }]}
      />
      <SeasonForm
        mode="edit"
        defaultValues={{
          name: season.name,
          year: season.year,
          starts_at: season.starts_at ?? "",
          ends_at: season.ends_at ?? "",
          is_active: season.is_active,
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
