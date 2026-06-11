import PublicIcon from "@mui/icons-material/esm/Public";
import type { ResourceConfig } from "../../../resources/types";
import RegionsListPage from "../pages/RegionsListPage";
import RegionCreatePage from "../pages/RegionCreatePage";
import RegionEditPage from "../pages/RegionEditPage";

export const regionsResource: ResourceConfig = {
  name: "regions",
  routeBase: "admin-units/regions",
  label: { singular: "Region", plural: "Regions" },
  icon: PublicIcon,
  navGroup: "administration",
  navSort: 20,
  permissions: ["locations.view"],
  pages: {
    list: RegionsListPage,
    create: RegionCreatePage,
    edit: RegionEditPage,
  },
};
