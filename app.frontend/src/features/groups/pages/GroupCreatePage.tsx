import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import GroupForm from "../components/GroupForm";
import { createGroup } from "../api";
import type { GroupFormValues } from "../schema";

export default function GroupCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: GroupFormValues) => {
    await createGroup({ ...values, section_id: values.section_id || null });
    navigate("/groups");
  };

  return (
    <>
      <PageHeader
        title="New group"
        crumbs={[{ label: "Groups", to: "/groups" }, { label: "Create" }]}
      />
      <GroupForm mode="create" defaultValues={{}} submitLabel="Create group" onSubmit={submit} />
    </>
  );
}
