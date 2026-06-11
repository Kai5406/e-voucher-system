import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import GvhForm from "../components/GvhForm";
import { createGvh } from "../api";

export default function GvhCreatePage() {
  const navigate = useNavigate();
  const submit = async (values: { ta_id: string; code: string; name: string }) => {
    await createGvh(values);
    navigate("/admin-units/gvhs");
  };
  return (
    <>
      <PageHeader title="New GVH" crumbs={[{ label: "GVHs", to: "/admin-units/gvhs" }, { label: "Create" }]} />
      <GvhForm mode="create" defaultValues={{}} submitLabel="Create GVH" onSubmit={submit} />
    </>
  );
}
