import DescriptionIcon from "@mui/icons-material/esm/Description";
import type { ResourceConfig } from "../../resources/types";
import VoucherSheetsPage from "./pages/VoucherSheetsPage";

/**
 * The printable per-FO sheet of voucher numbers.
 *
 * Sits next to Numbering, directly after it, because that is the order the
 * work happens in: decide the format, generate the numbers, print the sheet.
 *
 * Visible to anybody who can see numbering at all — an officer needs to know
 * whether a sheet exists and when it was last printed even if they cannot
 * print one. **Printing is a separate permission**, checked in the page, and
 * the button says why it is off rather than just being off.
 */
export const voucherSheetsResource: ResourceConfig = {
  name: "voucher-sheets",
  routeBase: "voucher-sheets",
  label: { singular: "Voucher sheet", plural: "Voucher sheets" },
  icon: DescriptionIcon,
  navGroup: "vouchers",
  navSort: 10,
  permissions: ["voucher_numbering.view"],
  pages: {
    list: VoucherSheetsPage,
  },
};
