import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import SectionForm from "../components/SectionForm";
import { getSection, updateSection } from "../api";
import type { SectionRecord, VillageRecord } from "../types";

export default function SectionEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [section, setSection] = useState<SectionRecord | null>(null);
  useEffect(() => { void getSection(id).then(setSection); }, [id]);
  if (!section) return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;

  const districtId = section.extension_planning_area?.district?.id ?? "";

  const submit = async (values: {
    epa_id: string;
    code: string;
    name: string;
    village_ids?: string[];
  }) => {
    await updateSection(id, values);
    navigate("/admin-units/sections");
  };

  // Shallow villages on the section resource — synthesise placeholders so
  // the multi-pick can render the chips before a fresh search loads.
  const initialVillages: VillageRecord[] = (section.villages ?? []).map((v) => ({
    id: v.id,
    gvh_id: "",
    code: v.code,
    name: v.name,
    created_at: "",
    updated_at: "",
  }));

  return (
    <>
      <PageHeader
        title={`Edit ${section.name}`}
        crumbs={[{ label: "Sections", to: "/admin-units/sections" }, { label: section.name }, { label: "Edit" }]}
      />
      <SectionForm
        mode="edit"
        defaultValues={{
          district_id: districtId,
          epa_id: section.epa_id,
          code: section.code,
          name: section.name,
          village_ids: (section.villages ?? []).map((v) => v.id),
        }}
        initialVillages={initialVillages}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
