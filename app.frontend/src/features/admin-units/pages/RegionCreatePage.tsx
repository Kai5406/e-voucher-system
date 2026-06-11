import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import RegionForm from "../components/RegionForm";
import { createRegion } from "../api";
import { invalidateAdminUnitCaches } from "../pickers";
import type { RegionFormValues } from "../schemas";

export default function RegionCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: RegionFormValues) => {
    await createRegion(values);
    invalidateAdminUnitCaches("regions");
    navigate("/admin-units/regions");
  };

  return (
    <>
      <PageHeader title="New region" crumbs={[{ label: "Regions", to: "/admin-units/regions" }, { label: "Create" }]} />
      <RegionForm mode="create" defaultValues={{}} submitLabel="Create region" onSubmit={submit} />
    </>
  );
}
