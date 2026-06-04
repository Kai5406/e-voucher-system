import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import VoucherForm from "../components/VoucherForm";
import { createVoucher } from "../api";
import type { VoucherFormValues } from "../schema";

export default function VoucherCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: VoucherFormValues) => {
    await createVoucher(values);
    navigate("/vouchers");
  };

  return (
    <>
      <PageHeader title="Allocate voucher" crumbs={[{ label: "Vouchers", to: "/vouchers" }, { label: "Allocate" }]} />
      <VoucherForm defaultValues={{}} submitLabel="Allocate voucher" onSubmit={submit} />
    </>
  );
}
