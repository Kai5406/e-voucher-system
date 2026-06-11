import AccountBalanceIcon from "@mui/icons-material/esm/AccountBalance";
import type { ResourceConfig } from "../../../resources/types";
import TasListPage from "../pages/TasListPage";
import TaCreatePage from "../pages/TaCreatePage";
import TaEditPage from "../pages/TaEditPage";

export const tasResource: ResourceConfig = {
  name: "tas",
  routeBase: "admin-units/tas",
  label: { singular: "TA", plural: "TAs" },
  icon: AccountBalanceIcon,
  navGroup: "administration",
  navSort: 23,
  permissions: ["locations.view"],
  pages: {
    list: TasListPage,
    create: TaCreatePage,
    edit: TaEditPage,
  },
};
