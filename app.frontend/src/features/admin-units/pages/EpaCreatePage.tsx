import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import EpaForm from "../components/EpaForm";
import { createEpa } from "../api";
import type { EpaFormValues } from "../schemas";

export default function EpaCreatePage() {
  const navigate = useNavigate();
  const submit = async (values: EpaFormValues) => {
    await createEpa(values);
    navigate("/admin-units/epas");
  };
  return (
    <>
      <PageHeader title="New EPA" crumbs={[{ label: "EPAs", to: "/admin-units/epas" }, { label: "Create" }]} />
      <EpaForm mode="create" defaultValues={{}} submitLabel="Create EPA" onSubmit={submit} />
    </>
  );
}
