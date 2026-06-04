import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import SeasonForm from "../components/SeasonForm";
import { createSeason } from "../api";
import type { SeasonFormValues } from "../schema";

export default function SeasonCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: SeasonFormValues) => {
    await createSeason({
      name: values.name,
      year: values.year,
      starts_at: values.starts_at || null,
      ends_at: values.ends_at || null,
      is_active: values.is_active,
    });
    navigate("/seasons");
  };

  return (
    <>
      <PageHeader title="New season" crumbs={[{ label: "Seasons", to: "/seasons" }, { label: "Create" }]} />
      <SeasonForm mode="create" defaultValues={{}} submitLabel="Create season" onSubmit={submit} />
    </>
  );
}
