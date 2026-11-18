import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import { Box, CircularProgress } from "@mui/material";
import PageHeader from "../../../components/resource/PageHeader";
import UserForm from "../components/UserForm";
import { getUser, updateUser } from "../api";
import type { UserFormValues } from "../schema";
import type { UserRecord } from "../types";

export default function UserEditPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const [user, setUser] = useState<UserRecord | null>(null);

  useEffect(() => {
    void getUser(id).then(setUser);
  }, [id]);

  if (!user) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  const submit = async (values: UserFormValues) => {
    await updateUser(id, {
      ...values,
      working_district_id: values.working_district_id || null,
      // Empty when the editor has one office: their offices stay as they are.
      offices: values.offices.length > 0 ? values.offices : undefined,
    });
    navigate(`/users/${id}`);
  };

  return (
    <>
      <PageHeader
        title={`Edit ${user.name}`}
        crumbs={[
          { label: "Users", to: "/users" },
          { label: user.name, to: `/users/${id}` },
          { label: "Edit" },
        ]}
      />
      <UserForm
        mode="edit"
        defaultValues={{
          name: user.name,
          email: user.email,
          user_type: user.user_type,
          roles: user.roles ?? [],
          password: "",
          working_district_id: user.working_district_id ?? "",
          offices: (user.offices ?? []).map((office) => office.id),
        }}
        submitLabel="Save changes"
        onSubmit={submit}
      />
    </>
  );
}
