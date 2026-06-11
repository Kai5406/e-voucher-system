import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import VillageForm from "../components/VillageForm";
import { createVillage } from "../api";

export default function VillageCreatePage() {
  const navigate = useNavigate();
  const submit = async (values: {
    gvh_id: string;
    code: string;
    name: string;
    section_ids?: string[];
  }) => {
    await createVillage(values);
    navigate("/admin-units/villages");
  };
  return (
    <>
      <PageHeader title="New village" crumbs={[{ label: "Villages", to: "/admin-units/villages" }, { label: "Create" }]} />
      <VillageForm mode="create" defaultValues={{}} submitLabel="Create village" onSubmit={submit} />
    </>
  );
}
