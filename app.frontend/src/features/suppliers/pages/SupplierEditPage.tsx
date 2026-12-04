import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import SupplierForm from "../components/SupplierForm";
import { getSupplier, updateSupplier } from "../api";
import type { SupplierFormValues } from "../schema";
import type { SupplierRecord } from "../types";

export default function SupplierEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [supplier, setSupplier] = useState<SupplierRecord | null>(null);

  useEffect(() => {
    void getSupplier(id).then(setSupplier);
  }, [id]);

  if (!supplier) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const submit = async (values: SupplierFormValues) => {
    await updateSupplier(id, values);
    navigate(`/suppliers/${id}`);
  };

  return (
    <>
      <PageHeader
        title={`Edit ${supplier.name}`}
        crumbs={[{ label: "Agro-dealers", to: "/suppliers" }, { label: supplier.code, to: `/suppliers/${id}` }, { label: "Edit" }]}
      />
      <SupplierForm
        defaultValues={{
          code: supplier.code,
          name: supplier.name,
          is_active: supplier.is_active,
          selling_point_ids: (supplier.selling_points ?? []).map((p) => p.id),
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
