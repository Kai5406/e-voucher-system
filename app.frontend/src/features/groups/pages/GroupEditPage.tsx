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
    await updateGroup(id, values);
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
          group_code: group.group_code,
          type: group.type,
          language: group.language ?? "ny",
          district_id: group.district_id ?? "",
          epa_id: group.epa_id ?? "",
          status: group.status,
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
