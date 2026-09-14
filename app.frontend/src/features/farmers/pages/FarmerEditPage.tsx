import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import FarmerForm from "../components/FarmerForm";
import { getFarmer, updateFarmer } from "../api";
import type { FarmerFormValues } from "../schema";
import type { FarmerRecord } from "../types";

export default function FarmerEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [farmer, setFarmer] = useState<FarmerRecord | null>(null);

  useEffect(() => {
    void getFarmer(id).then(setFarmer);
  }, [id]);

  if (!farmer) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const submit = async (values: FarmerFormValues) => {
    await updateFarmer(id, {
      ...values,
      office_role: values.office_role || null,
      language: values.language || null,
      biometric_ref: values.biometric_ref || null,
      ta_id: values.ta_id || null,
      gvh_id: values.gvh_id || null,
      village_id: values.village_id || null,
      section_id: values.section_id || null,
    });
    navigate(`/farmers/${id}`);
  };

  return (
    <>
      <PageHeader
        title={`Edit ${farmer.full_name}`}
        crumbs={[
          { label: "Farmers", to: "/farmers" },
          { label: farmer.full_name, to: `/farmers/${id}` },
          { label: "Edit" },
        ]}
      />
      <FarmerForm
        mode="edit"
        defaultValues={{
          group_id: farmer.group_id,
          ta_id: farmer.ta_id ?? "",
          gvh_id: farmer.gvh_id ?? "",
          village_id: farmer.village_id ?? "",
          section_id: farmer.section_id ?? "",
          full_name: farmer.full_name,
          national_id: farmer.national_id,
          phone: farmer.phone,
          gender: farmer.gender,
          age: farmer.age,
          household_size: farmer.household_size,
          farm_size_ha: farmer.farm_size_ha,
          disability_status: farmer.disability_status,
          biometric_ref: farmer.biometric_ref ?? "",
          office_role: farmer.office_role ?? "",
          language: farmer.language ?? "",
          validation_status: farmer.validation_status,
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
