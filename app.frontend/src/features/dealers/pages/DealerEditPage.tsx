import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import DealerForm from "../components/DealerForm";
import { coordinateOrNull, getDealer, updateDealer } from "../api";
import type { DealerFormValues } from "../schema";
import type { AgroDealerRecord } from "../types";

export default function DealerEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [dealer, setDealer] = useState<AgroDealerRecord | null>(null);

  useEffect(() => { void getDealer(id).then(setDealer); }, [id]);

  if (!dealer) {
    return <Box sx={{ p: 6, display: "grid", placeItems: "center" }}><CircularProgress /></Box>;
  }

  const submit = async (values: DealerFormValues) => {
    await updateDealer(id, {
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
    navigate(`/agro-dealers/${id}`);
  };

  return (
    <>
      <PageHeader
        title={`Edit ${dealer.shop_name}`}
        crumbs={[
          { label: "Selling points", to: "/agro-dealers" },
          { label: dealer.shop_name, to: `/agro-dealers/${id}` },
          { label: "Edit" },
        ]}
      />
      <DealerForm
        defaultValues={{
          shop_name: dealer.shop_name,
          owner_name: dealer.owner_name,
          district_id: dealer.district_id ?? "",
          epa_id: dealer.epa_id ?? "",
          device_type: dealer.device_type,
          accreditation_status: dealer.accreditation_status,
          user_id: dealer.user_id ?? "",
          supplier_ids: (dealer.suppliers ?? []).map((s) => s.id),
          gps_lat: dealer.gps_lat == null ? "" : String(dealer.gps_lat),
          gps_lng: dealer.gps_lng == null ? "" : String(dealer.gps_lng),
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
