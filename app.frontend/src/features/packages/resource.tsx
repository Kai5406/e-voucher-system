import Inventory2Icon from "@mui/icons-material/esm/Inventory2";
import type { ResourceConfig } from "../../resources/types";
import PackagesListPage from "./pages/PackagesListPage";
import PackageCreatePage from "./pages/PackageCreatePage";
import PackageViewPage from "./pages/PackageViewPage";
import PackageEditPage from "./pages/PackageEditPage";

export const packagesResource: ResourceConfig = {
  name: "packages",
  routeBase: "packages",
  label: { singular: "Package", plural: "Packages" },
  icon: Inventory2Icon,
  navGroup: "vouchers",
  navSort: 1,
  permissions: ["packages.view"],
  pages: {
    list: PackagesListPage,
    create: PackageCreatePage,
    view: PackageViewPage,
    edit: PackageEditPage,
  },
};
