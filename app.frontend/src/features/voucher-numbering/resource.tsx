import PinIcon from "@mui/icons-material/esm/Pin";
import type { ResourceConfig } from "../../resources/types";
import VoucherNumberingPage from "./pages/VoucherNumberingPage";

/**
 * How voucher numbers are made, and what to do when that changes.
 *
 * Sits in Vouchers rather than Administration: it is not a system preference,
 * it is a decision about what a voucher *is*, and the people who argue about
 * it are the people looking at vouchers.
 *
 * Visible to anybody who can see vouchers at all, because the format changes
 * what an officer tells a beneficiary about their number. Changing it,
 * generating numbers and renumbering are three separate permissions, checked
 * inside the page.
 */
export const voucherNumberingResource: ResourceConfig = {
  name: "voucher-numbering",
  routeBase: "voucher-numbering",
  label: { singular: "Numbering", plural: "Numbering" },
  icon: PinIcon,
  navGroup: "vouchers",
  navSort: 9,
  permissions: ["voucher_numbering.view"],
  pages: {
    list: VoucherNumberingPage,
  },
};
