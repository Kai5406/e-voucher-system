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
    await updateGroup(id, { ...values, section_id: values.section_id || null });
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
          district_id: group.district_id ?? "",
          village_id: group.village_id ?? "",
          section_id: group.section_id ?? "",
          chairperson_name: group.chairperson.name ?? "",
          chairperson_national_id: group.chairperson.national_id ?? "",
          chairperson_phone: group.chairperson.phone ?? "",
          chairperson_biometric_ref: group.chairperson.biometric_ref ?? "",
          secretary_name: group.secretary.name ?? "",
          secretary_national_id: group.secretary.national_id ?? "",
          secretary_phone: group.secretary.phone ?? "",
          secretary_biometric_ref: group.secretary.biometric_ref ?? "",
          treasurer_name: group.treasurer.name ?? "",
          treasurer_national_id: group.treasurer.national_id ?? "",
          treasurer_phone: group.treasurer.phone ?? "",
          treasurer_biometric_ref: group.treasurer.biometric_ref ?? "",
          status: group.status,
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
