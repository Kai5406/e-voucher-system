import CalendarMonthIcon from "@mui/icons-material/esm/CalendarMonth";
import type { ResourceConfig } from "../../resources/types";
import SeasonsListPage from "./pages/SeasonsListPage";
import SeasonCreatePage from "./pages/SeasonCreatePage";
import SeasonViewPage from "./pages/SeasonViewPage";
import SeasonEditPage from "./pages/SeasonEditPage";

export const seasonsResource: ResourceConfig = {
  name: "seasons",
  routeBase: "seasons",
  label: { singular: "Season", plural: "Seasons" },
  icon: CalendarMonthIcon,
  navGroup: "vouchers",
  navSort: 0,
  permissions: ["seasons.view"],
  pages: {
    list: SeasonsListPage,
    create: SeasonCreatePage,
    view: SeasonViewPage,
    edit: SeasonEditPage,
  },
};
