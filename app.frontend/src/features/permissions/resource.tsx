import LockIcon from "@mui/icons-material/esm/Lock";
import type { ResourceConfig } from "../../resources/types";
import PermissionMatrixPage from "./pages/PermissionMatrixPage";

export const permissionsResource: ResourceConfig = {
  name: "permissions",
  routeBase: "permissions",
  label: { singular: "Permission", plural: "Roles & Permissions" },
  icon: LockIcon,
  navGroup: "identity-access-management",
  navSort: 1,
  permissions: ["roles.view"],
  pages: {
    list: PermissionMatrixPage,
  },
};
