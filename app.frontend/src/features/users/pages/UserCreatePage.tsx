import { useNavigate } from "react-router-dom";
import PageHeader from "../../../components/resource/PageHeader";
import UserForm from "../components/UserForm";
import { useAuth } from "../../../context/AuthContext";
import { createUser } from "../api";
import type { UserFormValues } from "../schema";

export default function UserCreatePage() {
  const navigate = useNavigate();
  const { user } = useAuth();

  const submit = async (values: UserFormValues) => {
    await createUser({
      ...values,
      working_district_id: values.working_district_id || null,
      // Nothing to choose with one office: the person joins this one.
      offices: values.offices.length > 0 ? values.offices : undefined,
    });
    navigate("/users");
  };

  return (
    <>
      <PageHeader
        title="New user"
        crumbs={[{ label: "Users", to: "/users" }, { label: "Create" }]}
      />
      <UserForm
        mode="create"
        defaultValues={{ offices: user?.office ? [user.office.id] : [] }}
        submitLabel="Create user"
        onSubmit={submit}
      />
    </>
  );
}
