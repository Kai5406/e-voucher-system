import AdminPanelSettingsIcon from "@mui/icons-material/esm/AdminPanelSettings";
import type { ResourceConfig } from "../../resources/types";
import UsersListPage from "./pages/UsersListPage";
import UserCreatePage from "./pages/UserCreatePage";
import UserViewPage from "./pages/UserViewPage";
import UserEditPage from "./pages/UserEditPage";

export const usersResource: ResourceConfig = {
  name: "users",
  routeBase: "users",
  label: { singular: "User", plural: "Users" },
  icon: AdminPanelSettingsIcon,
  navGroup: "identity-access-management",
  navSort: 0,
  permissions: ["users.view"],
  pages: {
    list: UsersListPage,
    create: UserCreatePage,
    view: UserViewPage,
    edit: UserEditPage,
  },
};
