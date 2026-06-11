import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import SectionForm from "../components/SectionForm";
import { createSection } from "../api";

export default function SectionCreatePage() {
  const navigate = useNavigate();
  const submit = async (values: {
    epa_id: string;
    code: string;
    name: string;
    village_ids?: string[];
  }) => {
    await createSection(values);
    navigate("/admin-units/sections");
  };
  return (
    <>
      <PageHeader title="New section" crumbs={[{ label: "Sections", to: "/admin-units/sections" }, { label: "Create" }]} />
      <SectionForm mode="create" defaultValues={{}} submitLabel="Create section" onSubmit={submit} />
    </>
  );
}
