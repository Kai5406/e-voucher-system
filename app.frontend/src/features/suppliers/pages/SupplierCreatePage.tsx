import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import SupplierForm from "../components/SupplierForm";
import { createSupplier } from "../api";
import type { SupplierFormValues } from "../schema";

export default function SupplierCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: SupplierFormValues) => {
    const created = await createSupplier(values);
    navigate(`/suppliers/${created.id}`);
  };

  return (
    <>
      <PageHeader title="New agro-dealer" crumbs={[{ label: "Agro-dealers", to: "/suppliers" }, { label: "Create" }]} />
      <SupplierForm defaultValues={{}} submitLabel="Create agro-dealer" onSubmit={submit} />
    </>
  );
}
