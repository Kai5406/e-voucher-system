import GrassIcon from "@mui/icons-material/esm/Grass";
import type { ResourceConfig } from "../../../resources/types";
import EpasListPage from "../pages/EpasListPage";
import EpaCreatePage from "../pages/EpaCreatePage";
import EpaEditPage from "../pages/EpaEditPage";

export const epasResource: ResourceConfig = {
  name: "epas",
  routeBase: "admin-units/epas",
  label: { singular: "EPA", plural: "EPAs" },
  icon: GrassIcon,
  navGroup: "administration",
  navSort: 22,
  permissions: ["locations.view"],
  pages: {
    list: EpasListPage,
    create: EpaCreatePage,
    edit: EpaEditPage,
  },
};
