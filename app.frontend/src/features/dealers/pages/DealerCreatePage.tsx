import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import DealerForm from "../components/DealerForm";
import { createDealer } from "../api";
import type { DealerFormValues } from "../schema";

export default function DealerCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: DealerFormValues) => {
    await createDealer({
      shop_name: values.shop_name,
      owner_name: values.owner_name,
      district_id: values.district_id,
      village_id: values.village_id,
      section_id: values.section_id || null,
      device_type: values.device_type,
      accreditation_status: values.accreditation_status,
      user_id: values.user_id || null,
    });
    navigate("/agro-dealers");
  };

  return (
    <>
      <PageHeader title="New agro-dealer" crumbs={[{ label: "Agro-dealers", to: "/agro-dealers" }, { label: "Create" }]} />
      <DealerForm defaultValues={{}} submitLabel="Create dealer" onSubmit={submit} />
    </>
  );
}
