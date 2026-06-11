import AgricultureIcon from "@mui/icons-material/esm/Agriculture";
import type { ResourceConfig } from "../../../resources/types";
import SectionsListPage from "../pages/SectionsListPage";
import SectionCreatePage from "../pages/SectionCreatePage";
import SectionEditPage from "../pages/SectionEditPage";

export const sectionsResource: ResourceConfig = {
  name: "sections",
  routeBase: "admin-units/sections",
  label: { singular: "Section", plural: "Sections" },
  icon: AgricultureIcon,
  navGroup: "administration",
  navSort: 26,
  permissions: ["locations.view"],
  pages: {
    list: SectionsListPage,
    create: SectionCreatePage,
    edit: SectionEditPage,
  },
};
