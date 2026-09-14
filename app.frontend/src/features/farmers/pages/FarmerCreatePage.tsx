import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import FarmerForm from "../components/FarmerForm";
import { createFarmer } from "../api";
import type { FarmerFormValues } from "../schema";

export default function FarmerCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: FarmerFormValues) => {
    await createFarmer({
      ...values,
      office_role: values.office_role || null,
      language: values.language || null,
      biometric_ref: values.biometric_ref || null,
      ta_id: values.ta_id || null,
      gvh_id: values.gvh_id || null,
      village_id: values.village_id || null,
      section_id: values.section_id || null,
    });
    navigate("/farmers");
  };

  return (
    <>
      <PageHeader
        title="New farmer"
        crumbs={[{ label: "Farmers", to: "/farmers" }, { label: "Create" }]}
      />
      <FarmerForm mode="create" defaultValues={{}} submitLabel="Create farmer" onSubmit={submit} />
    </>
  );
}
