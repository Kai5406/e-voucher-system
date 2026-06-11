import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import DistrictForm from "../components/DistrictForm";
import { createAdminDistrict } from "../api";
import { invalidateAdminUnitCaches } from "../pickers";
import type { DistrictFormValues } from "../schemas";

export default function AdminDistrictCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: DistrictFormValues) => {
    await createAdminDistrict({
      region_id: values.region_id,
      code: values.code,
      vote_code: values.vote_code || null,
      name: values.name,
      sort_order: values.sort_order ?? 0,
    });
    invalidateAdminUnitCaches("districts");
    navigate("/admin-units/districts");
  };

  return (
    <>
      <PageHeader title="New district" crumbs={[{ label: "Districts", to: "/admin-units/districts" }, { label: "Create" }]} />
      <DistrictForm mode="create" defaultValues={{}} submitLabel="Create district" onSubmit={submit} />
    </>
  );
}
