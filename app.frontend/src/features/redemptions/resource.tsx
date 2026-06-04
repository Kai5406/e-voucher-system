import ReceiptLongIcon from "@mui/icons-material/esm/ReceiptLong";
import type { ResourceConfig } from "../../resources/types";
import RedemptionsListPage from "./pages/RedemptionsListPage";

export const redemptionsResource: ResourceConfig = {
  name: "redemptions",
  routeBase: "redemptions",
  label: { singular: "Redemption", plural: "Redemptions" },
  icon: ReceiptLongIcon,
  navGroup: "redemption",
  navSort: 2,
  permissions: ["redemptions.view"],
  pages: {
    list: RedemptionsListPage,
  },
};
