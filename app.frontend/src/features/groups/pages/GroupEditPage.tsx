import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import GroupForm from "../components/GroupForm";
import { getGroup, updateGroup } from "../api";
import type { GroupFormValues } from "../schema";
import type { GroupRecord } from "../types";

export default function GroupEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [group, setGroup] = useState<GroupRecord | null>(null);

  useEffect(() => {
    void getGroup(id).then(setGroup);
  }, [id]);

  if (!group) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const submit = async (values: GroupFormValues) => {
    await updateGroup(id, { ...values, section: values.section || null });
    navigate(`/groups/${id}`);
  };

  return (
    <>
      <PageHeader
        title={`Edit ${group.name}`}
        crumbs={[
          { label: "Groups", to: "/groups" },
          { label: group.name, to: `/groups/${id}` },
          { label: "Edit" },
        ]}
      />
      <GroupForm
        mode="edit"
        defaultValues={{
          name: group.name,
          type: group.type,
          district: group.district,
          epa: group.epa,
          section: group.section ?? "",
          leader_name: group.leader_name,
          leader_national_id: group.leader_national_id,
          leader_phone: group.leader_phone,
          status: group.status,
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
