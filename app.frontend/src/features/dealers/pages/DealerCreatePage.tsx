import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import DealerForm from "../components/DealerForm";
import { coordinateOrNull, createDealer } from "../api";
import type { DealerFormValues } from "../schema";

export default function DealerCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: DealerFormValues) => {
    await createDealer({
      shop_name: values.shop_name,
      owner_name: values.owner_name,
      district_id: values.district_id,
      epa_id: values.epa_id,
      device_type: values.device_type,
      accreditation_status: values.accreditation_status,
      user_id: values.user_id || null,
      supplier_ids: values.supplier_ids,
      gps_lat: coordinateOrNull(values.gps_lat),
      gps_lng: coordinateOrNull(values.gps_lng),
    });
    navigate("/agro-dealers");
  };

  return (
    <>
      <PageHeader title="New selling point" crumbs={[{ label: "Selling points", to: "/agro-dealers" }, { label: "Create" }]} />
      <DealerForm defaultValues={{}} submitLabel="Create selling point" onSubmit={submit} />
    </>
  );
}
