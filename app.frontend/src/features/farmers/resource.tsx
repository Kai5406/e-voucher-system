import PersonIcon from "@mui/icons-material/esm/Person";
import type { ResourceConfig } from "../../resources/types";
import FarmersListPage from "./pages/FarmersListPage";
import FarmerCreatePage from "./pages/FarmerCreatePage";
import FarmerViewPage from "./pages/FarmerViewPage";
import FarmerEditPage from "./pages/FarmerEditPage";

export const farmersResource: ResourceConfig = {
  name: "farmers",
  routeBase: "farmers",
  label: { singular: "Farmer", plural: "Farmers" },
  icon: PersonIcon,
  navGroup: "registration",
  permissions: ["farmers.view"],
  pages: {
    list: FarmersListPage,
    create: FarmerCreatePage,
    view: FarmerViewPage,
    edit: FarmerEditPage,
  },
};
