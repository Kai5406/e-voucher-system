import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import TaForm from "../components/TaForm";
import { createTa } from "../api";
import type { TaFormValues } from "../schemas";

export default function TaCreatePage() {
  const navigate = useNavigate();
  const submit = async (values: TaFormValues) => {
    await createTa(values);
    navigate("/admin-units/tas");
  };
  return (
    <>
      <PageHeader title="New TA" crumbs={[{ label: "Traditional Authorities", to: "/admin-units/tas" }, { label: "Create" }]} />
      <TaForm mode="create" defaultValues={{}} submitLabel="Create TA" onSubmit={submit} />
    </>
  );
}
