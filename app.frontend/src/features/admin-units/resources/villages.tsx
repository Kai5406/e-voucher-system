import HomeWorkIcon from "@mui/icons-material/esm/HomeWork";
import type { ResourceConfig } from "../../../resources/types";
import VillagesListPage from "../pages/VillagesListPage";
import VillageCreatePage from "../pages/VillageCreatePage";
import VillageEditPage from "../pages/VillageEditPage";

export const villagesResource: ResourceConfig = {
  name: "villages",
  routeBase: "admin-units/villages",
  label: { singular: "Village", plural: "Villages" },
  icon: HomeWorkIcon,
  navGroup: "administration",
  navSort: 25,
  permissions: ["locations.view"],
  pages: {
    list: VillagesListPage,
    create: VillageCreatePage,
    edit: VillageEditPage,
  },
};
