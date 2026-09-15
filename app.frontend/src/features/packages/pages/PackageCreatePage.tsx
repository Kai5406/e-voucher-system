import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import PackageForm from "../components/PackageForm";
import { createPackage } from "../api";
import type { PackageFormValues } from "../schema";

export default function PackageCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: PackageFormValues) => {
    await createPackage({
      season_id: values.season_id,
      name: values.name,
      type: values.type,
      covers: values.type === "COMBO" ? values.covers : undefined,
      is_active: values.is_active,
      allows_partial_redemption: values.allows_partial_redemption,
      items: values.items.map((item, index) => ({ ...item, order: index })),
    });
    navigate("/packages");
  };

  return (
    <>
      <PageHeader title="New package" crumbs={[{ label: "Packages", to: "/packages" }, { label: "Create" }]} />
      <PackageForm mode="create" defaultValues={{}} submitLabel="Create package" onSubmit={submit} />
    </>
  );
}
