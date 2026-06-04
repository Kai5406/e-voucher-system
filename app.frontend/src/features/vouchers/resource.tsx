import ConfirmationNumberIcon from "@mui/icons-material/esm/ConfirmationNumber";
import type { ResourceConfig } from "../../resources/types";
import VouchersListPage from "./pages/VouchersListPage";
import VoucherCreatePage from "./pages/VoucherCreatePage";
import VoucherViewPage from "./pages/VoucherViewPage";

export const vouchersResource: ResourceConfig = {
  name: "vouchers",
  routeBase: "vouchers",
  label: { singular: "Voucher", plural: "Vouchers" },
  icon: ConfirmationNumberIcon,
  navGroup: "vouchers",
  navSort: 2,
  permissions: ["vouchers.view"],
  pages: {
    list: VouchersListPage,
    create: VoucherCreatePage,
    view: VoucherViewPage,
  },
};
