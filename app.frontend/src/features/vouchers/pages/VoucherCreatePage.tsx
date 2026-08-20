import { useState } from "react";
import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import AllocationModeField, { type AllocationMode } from "../components/AllocationModeField";
import GroupAllocationResult from "../components/GroupAllocationResult";
import GroupVoucherForm from "../components/GroupVoucherForm";
import VoucherForm from "../components/VoucherForm";
import { allocateGroupVouchers, createVoucher } from "../api";
import type { GroupVoucherFormValues, VoucherFormValues } from "../schema";
import type { GroupAllocationReport } from "../types";

export default function VoucherCreatePage() {
  const navigate = useNavigate();
  const [mode, setMode] = useState<AllocationMode>("farmer");
  const [report, setReport] = useState<GroupAllocationReport | null>(null);

  const allocateOne = async (values: VoucherFormValues) => {
    await createVoucher(values);
    navigate("/vouchers");
  };

  // A group run has an outcome worth reading — who was served, who was passed
  // over and why — so it stays on the page instead of returning to the list.
  const allocateGroup = async (values: GroupVoucherFormValues) => {
    setReport(await allocateGroupVouchers(values));
  };

  const modeField = <AllocationModeField value={mode} onChange={setMode} />;

  return (
    <>
      <PageHeader
        title="Allocate voucher"
        crumbs={[{ label: "Vouchers", to: "/vouchers" }, { label: "Allocate" }]}
      />
      {report ? (
        <GroupAllocationResult
          report={report}
          onRunAnother={() => setReport(null)}
          onViewVouchers={() => navigate("/vouchers")}
        />
      ) : mode === "farmer" ? (
        <VoucherForm
          leading={modeField}
          defaultValues={{}}
          submitLabel="Allocate voucher"
          onSubmit={allocateOne}
        />
      ) : (
        <GroupVoucherForm
          leading={modeField}
          submitLabel="Run group allocation"
          onSubmit={allocateGroup}
        />
      )}
    </>
  );
}
