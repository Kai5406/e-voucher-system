import StoreIcon from "@mui/icons-material/esm/Store";
import type { ResourceConfig } from "../../resources/types";
import DealersListPage from "./pages/DealersListPage";
import DealerCreatePage from "./pages/DealerCreatePage";
import DealerViewPage from "./pages/DealerViewPage";
import DealerEditPage from "./pages/DealerEditPage";

export const dealersResource: ResourceConfig = {
  name: "agro-dealers",
  routeBase: "agro-dealers",
  label: { singular: "Selling point", plural: "Selling points" },
  icon: StoreIcon,
  navGroup: "redemption",
  navSort: 0,
  permissions: ["dealers.view"],
  pages: {
    list: DealersListPage,
    create: DealerCreatePage,
    view: DealerViewPage,
    edit: DealerEditPage,
  },
};
