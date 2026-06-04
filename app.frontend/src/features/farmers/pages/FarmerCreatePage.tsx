import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import FarmerForm from "../components/FarmerForm";
import { createFarmer } from "../api";
import type { FarmerFormValues } from "../schema";

export default function FarmerCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: FarmerFormValues) => {
    await createFarmer(values);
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
