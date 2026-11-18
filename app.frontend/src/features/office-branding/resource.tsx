import PaletteIcon from "@mui/icons-material/esm/Palette";
import type { ResourceConfig } from "../../resources/types";
import OfficeBrandingPage from "./pages/OfficeBrandingPage";

/**
 * The office's own look: donor name and logo, programme line, colours.
 * Admins by default (office.update): it is what the donor sees.
 */
export const officeBrandingResource: ResourceConfig = {
  name: "office-branding",
  routeBase: "office-branding",
  label: { singular: "Branding", plural: "Branding" },
  icon: PaletteIcon,
  navGroup: "administration",
  navSort: 20,
  permissions: ["office.update"],
  pages: {
    list: OfficeBrandingPage,
  },
};
