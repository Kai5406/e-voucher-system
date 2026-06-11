import LocationCityIcon from "@mui/icons-material/esm/LocationCity";
import type { ResourceConfig } from "../../../resources/types";
import AdminDistrictsListPage from "../pages/AdminDistrictsListPage";
import AdminDistrictCreatePage from "../pages/AdminDistrictCreatePage";
import AdminDistrictEditPage from "../pages/AdminDistrictEditPage";

export const adminDistrictsResource: ResourceConfig = {
  name: "admin-districts",
  routeBase: "admin-units/districts",
  label: { singular: "District", plural: "Districts" },
  icon: LocationCityIcon,
  navGroup: "administration",
  navSort: 21,
  permissions: ["locations.view"],
  pages: {
    list: AdminDistrictsListPage,
    create: AdminDistrictCreatePage,
    edit: AdminDistrictEditPage,
  },
};
