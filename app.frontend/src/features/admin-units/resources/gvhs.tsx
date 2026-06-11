import GroupsIcon from "@mui/icons-material/esm/Groups";
import type { ResourceConfig } from "../../../resources/types";
import GvhsListPage from "../pages/GvhsListPage";
import GvhCreatePage from "../pages/GvhCreatePage";
import GvhEditPage from "../pages/GvhEditPage";

export const gvhsResource: ResourceConfig = {
  name: "gvhs",
  routeBase: "admin-units/gvhs",
  label: { singular: "GVH", plural: "GVHs" },
  icon: GroupsIcon,
  navGroup: "administration",
  navSort: 24,
  permissions: ["locations.view"],
  pages: {
    list: GvhsListPage,
    create: GvhCreatePage,
    edit: GvhEditPage,
  },
};
