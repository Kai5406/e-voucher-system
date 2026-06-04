import GroupsIcon from "@mui/icons-material/esm/Groups";
import type { ResourceConfig } from "../../resources/types";
import GroupsListPage from "./pages/GroupsListPage";
import GroupCreatePage from "./pages/GroupCreatePage";
import GroupViewPage from "./pages/GroupViewPage";
import GroupEditPage from "./pages/GroupEditPage";

export const groupsResource: ResourceConfig = {
  name: "groups",
  routeBase: "groups",
  label: { singular: "Group", plural: "Groups" },
  icon: GroupsIcon,
  navGroup: "registration",
  permissions: ["groups.view"],
  pages: {
    list: GroupsListPage,
    create: GroupCreatePage,
    view: GroupViewPage,
    edit: GroupEditPage,
  },
};
