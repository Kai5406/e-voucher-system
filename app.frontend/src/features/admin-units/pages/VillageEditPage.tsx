import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import VillageForm from "../components/VillageForm";
import { getVillage, updateVillage } from "../api";
import type { VillageRecord, SectionRecord } from "../types";

export default function VillageEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [village, setVillage] = useState<VillageRecord | null>(null);
  useEffect(() => { void getVillage(id).then(setVillage); }, [id]);
  if (!village) return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;

  const districtId = village.group_village_head?.traditional_authority?.district?.id ?? "";
  const taId = village.group_village_head?.traditional_authority?.id ?? "";

  const submit = async (values: {
    gvh_id: string;
    code: string;
    name: string;
    section_ids?: string[];
  }) => {
    await updateVillage(id, values);
    navigate("/admin-units/villages");
  };

  // Section info on the village resource is shallow ({id, code, name}) but
  // the form's picker expects SectionRecord with parent EPA — synthesise the
  // missing parent so the chip renders cleanly; the multi-pick will refresh
  // it with the full record once a district is picked / search runs.
  const initialSections: SectionRecord[] = (village.sections ?? []).map((s) => ({
    id: s.id,
    epa_id: "",
    code: s.code,
    name: s.name,
    created_at: "",
    updated_at: "",
  }));

  return (
    <>
      <PageHeader
        title={`Edit ${village.name}`}
        crumbs={[{ label: "Villages", to: "/admin-units/villages" }, { label: village.name }, { label: "Edit" }]}
      />
      <VillageForm
        mode="edit"
        defaultValues={{
          district_id: districtId,
          ta_id: taId,
          gvh_id: village.gvh_id,
          code: village.code,
          name: village.name,
          section_ids: (village.sections ?? []).map((s) => s.id),
        }}
        initialSections={initialSections}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
