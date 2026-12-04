import BusinessIcon from "@mui/icons-material/esm/Business";
import type { ResourceConfig } from "../../resources/types";
import SuppliersListPage from "./pages/SuppliersListPage";
import SupplierCreatePage from "./pages/SupplierCreatePage";
import SupplierViewPage from "./pages/SupplierViewPage";
import SupplierEditPage from "./pages/SupplierEditPage";

/** Agro-dealers: the companies over the selling points (as FISP's suppliers). */
export const suppliersResource: ResourceConfig = {
  name: "suppliers",
  routeBase: "suppliers",
  label: { singular: "Agro-dealer", plural: "Agro-dealers" },
  icon: BusinessIcon,
  navGroup: "redemption",
  navSort: -1,
  permissions: ["dealers.view"],
  pages: {
    list: SuppliersListPage,
    create: SupplierCreatePage,
    view: SupplierViewPage,
    edit: SupplierEditPage,
  },
};
