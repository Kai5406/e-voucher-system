import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import UserForm from "../components/UserForm";
import { createUser } from "../api";
import type { UserFormValues } from "../schema";

export default function UserCreatePage() {
  const navigate = useNavigate();

  const submit = async (values: UserFormValues) => {
    await createUser({ ...values, working_district_id: values.working_district_id || null });
    navigate("/users");
  };

  return (
    <>
      <PageHeader
        title="New user"
        crumbs={[{ label: "Users", to: "/users" }, { label: "Create" }]}
      />
      <UserForm mode="create" defaultValues={{}} submitLabel="Create user" onSubmit={submit} />
    </>
  );
}
