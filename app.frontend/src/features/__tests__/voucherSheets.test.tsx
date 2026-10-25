import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import VoucherSheetsPage from "../voucher-sheets/pages/VoucherSheetsPage";
import PrintSheetDialog from "../voucher-sheets/components/PrintSheetDialog";
import * as sheetApi from "../voucher-sheets/api";
import type { SheetFo, SheetPreviewResponse, SheetPrint } from "../voucher-sheets/types";

const toast = {
  success: vi.fn(),
  error: vi.fn(),
  info: vi.fn(),
  warning: vi.fn(),
  dismiss: vi.fn(),
};
vi.mock("../../lib/toast", () => ({ useToast: () => toast }));

// Which permissions the signed-in user holds, swapped per test.
let held: string[] = [];
vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: (p: string) => held.includes(p), user: null }),
}));

function wrap(node: React.ReactNode) {
  return <ThemeProvider theme={theme}>{node}</ThemeProvider>;
}

const ready: SheetFo = {
  fo_code: "MZS014",
  fo_name: "Chipalato",
  lines_total: 4,
  lines_numbered: 3,
  lines_unnumbered: 1,
  printable: true,
  prints: 0,
  last_printed_at: null,
};

const notReady: SheetFo = {
  fo_code: "MZS015",
  fo_name: "Kazomba",
  lines_total: 6,
  lines_numbered: 0,
  lines_unnumbered: 6,
  printable: false,
  prints: 0,
  last_printed_at: null,
};

const priorPrint: SheetPrint = {
  id: "p1",
  reference: "PR-5C6E4A4A",
  fo_code: "MZS014",
  fo_name: "Chipalato",
  district_name: "Mzimba",
  reprint_number: 1,
  lines_total: 4,
  lines_numbered: 3,
  lines_unnumbered: 1,
  code_format: "SEQUENTIAL",
  code_range: ["MZS014-0001", "MZS014-0003"],
  printed_by: "Jane Officer",
  printed_at: "2026-10-25T06:00:00+00:00",
  note: null,
};

const preview: SheetPreviewResponse = {
  data: {
    fo_code: "MZS014",
    fo_name: "Chipalato",
    district_name: "Mzimba",
    epa_name: "Kazomba",
    code_format: "SEQUENTIAL",
    verification_policy: "SECOND_FACTOR",
    totals: {
      lines_total: 4,
      lines_numbered: 3,
      lines_unnumbered: 1,
      lines_enrolled: 1,
    },
    first_code: "MZS014-0001",
    last_code: "MZS014-0003",
    rows: [],
    unnumbered_rows: [],
  },
  meta: {
    code_format_label: "Sequential (MZS014-0001)",
    code_format_guessable: true,
    verification_policy_label: "Fingerprint or national ID card",
    printable: true,
    prints: [],
    grants_nothing: true,
  },
};

function stubIndex(fos: SheetFo[] = [ready, notReady], prints: SheetPrint[] = []) {
  vi.spyOn(sheetApi, "listSheetFos").mockResolvedValue({
    data: fos,
    meta: { fos: fos.length, printable: fos.filter((f) => f.printable).length, why_not_printable: "" },
  });
  vi.spyOn(sheetApi, "listSheetPrints").mockResolvedValue(prints);
}

beforeEach(() => {
  held = [];
  vi.clearAllMocks();
});

describe("the voucher sheets page", () => {
  it("says a number on the sheet never proves who is collecting it", async () => {
    stubIndex();

    render(wrap(<VoucherSheetsPage />));

    await waitFor(() => expect(screen.getByText(/Farmer organisations/i)).toBeInTheDocument());
    expect(screen.getByText(/never proves who is collecting it/i)).toBeInTheDocument();
  });

  it("shows how many of an FO's beneficiaries have no number", async () => {
    stubIndex();

    render(wrap(<VoucherSheetsPage />));

    await waitFor(() => expect(screen.getByText("MZS014")).toBeInTheDocument());
    expect(screen.getByText(/1 without/i)).toBeInTheDocument();
    expect(screen.getByText(/6 without/i)).toBeInTheDocument();
  });

  it("will not let an FO with no numbers be printed", async () => {
    held = ["voucher_numbering.print_sheet"];
    stubIndex();

    render(wrap(<VoucherSheetsPage />));

    await waitFor(() => expect(screen.getByText("MZS015")).toBeInTheDocument());

    const buttons = screen.getAllByRole("button", { name: /^Print$/ });
    // MZS014 is printable, MZS015 is not. The disabled one is the second row.
    expect(buttons).toHaveLength(2);
    expect(buttons[0]).toBeEnabled();
    expect(buttons[1]).toBeDisabled();
  });

  it("disables printing for somebody without the permission", async () => {
    stubIndex([ready]);

    render(wrap(<VoucherSheetsPage />));

    await waitFor(() => expect(screen.getByText("MZS014")).toBeInTheDocument());
    expect(screen.getByRole("button", { name: /^Print$/ })).toBeDisabled();
  });

  it("calls a second print a reprint", async () => {
    held = ["voucher_numbering.print_sheet"];
    stubIndex([{ ...ready, prints: 2, last_printed_at: "2026-10-25T06:00:00+00:00" }]);

    render(wrap(<VoucherSheetsPage />));

    await waitFor(() => expect(screen.getByText("MZS014")).toBeInTheDocument());
    expect(screen.getByRole("button", { name: /Reprint/i })).toBeInTheDocument();
  });

  it("lists the sheets that have already left the building, by reference", async () => {
    stubIndex([ready], [priorPrint]);

    render(wrap(<VoucherSheetsPage />));

    await waitFor(() => expect(screen.getByText("PR-5C6E4A4A")).toBeInTheDocument());
    expect(screen.getByText("Jane Officer")).toBeInTheDocument();
    // The range, not every code — same as the audit row.
    expect(screen.getByText(/MZS014-0001 … MZS014-0003/)).toBeInTheDocument();
  });

  it("says nothing has been printed, rather than showing an empty table", async () => {
    stubIndex([ready], []);

    render(wrap(<VoucherSheetsPage />));

    await waitFor(() =>
      expect(screen.getByText(/Nothing has been printed yet/i)).toBeInTheDocument(),
    );
  });
});

describe("the print dialog", () => {
  it("shows what is about to go on paper before it goes on paper", async () => {
    held = ["voucher_numbering.print_sheet"];
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue(preview);

    render(
      wrap(
        <PrintSheetDialog foCode="MZS014" onClose={vi.fn()} onPrinted={vi.fn()} mayPrint />,
      ),
    );

    await waitFor(() => expect(screen.getByText(/3 voucher numbers/i)).toBeInTheDocument());
    expect(screen.getByText(/This sheet is a list of live voucher numbers/i)).toBeInTheDocument();
    expect(screen.getByText(/Fingerprint or national ID card/i)).toBeInTheDocument();
  });

  it("warns that people with no number are printed, not dropped", async () => {
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue(preview);

    render(
      wrap(
        <PrintSheetDialog foCode="MZS014" onClose={vi.fn()} onPrinted={vi.fn()} mayPrint />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByText(/printed at the end of the sheet rather than left off/i))
        .toBeInTheDocument(),
    );
  });

  it("asks nothing extra for a first print", async () => {
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue(preview);

    render(
      wrap(
        <PrintSheetDialog foCode="MZS014" onClose={vi.fn()} onPrinted={vi.fn()} mayPrint />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByLabelText(/Reason \(optional\)/i)).toBeInTheDocument(),
    );
    expect(screen.getByRole("button", { name: /Print the sheet/i })).toBeEnabled();
  });

  it("will not reprint without a reason", async () => {
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue({
      ...preview,
      meta: { ...preview.meta, prints: [priorPrint] },
    });
    const print = vi.spyOn(sheetApi, "printSheet");

    render(
      wrap(
        <PrintSheetDialog foCode="MZS014" onClose={vi.fn()} onPrinted={vi.fn()} mayPrint />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByLabelText(/Why is this being printed again/i)).toBeInTheDocument(),
    );
    expect(screen.getByRole("button", { name: /Print the sheet/i })).toBeDisabled();
    expect(print).not.toHaveBeenCalled();
  });

  it("prints with the reason once one is given", async () => {
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue({
      ...preview,
      meta: { ...preview.meta, prints: [priorPrint] },
    });
    const print = vi.spyOn(sheetApi, "printSheet").mockResolvedValue(undefined);
    const onPrinted = vi.fn();

    render(
      wrap(
        <PrintSheetDialog
          foCode="MZS014"
          onClose={vi.fn()}
          onPrinted={onPrinted}
          mayPrint
        />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByLabelText(/Why is this being printed again/i)).toBeInTheDocument(),
    );
    fireEvent.change(screen.getByLabelText(/Why is this being printed again/i), {
      target: { value: "The chairperson lost the first copy in the rain." },
    });
    fireEvent.click(screen.getByRole("button", { name: /Print the sheet/i }));

    await waitFor(() =>
      expect(print).toHaveBeenCalledWith(
        "MZS014",
        "The chairperson lost the first copy in the rain.",
      ),
    );
    expect(onPrinted).toHaveBeenCalled();
  });

  it("shows the server's refusal instead of a generic failure", async () => {
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue(preview);
    vi.spyOn(sheetApi, "printSheet").mockRejectedValue(
      new Error("Generate numbers for this FO first — Voucher numbering → Generate."),
    );

    render(
      wrap(
        <PrintSheetDialog foCode="MZS014" onClose={vi.fn()} onPrinted={vi.fn()} mayPrint />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByRole("button", { name: /Print the sheet/i })).toBeEnabled(),
    );
    fireEvent.click(screen.getByRole("button", { name: /Print the sheet/i }));

    await waitFor(() =>
      expect(screen.getByText(/Generate numbers for this FO first/i)).toBeInTheDocument(),
    );
  });

  it("tells the user the old copies still work", async () => {
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue({
      ...preview,
      meta: { ...preview.meta, prints: [priorPrint] },
    });

    render(
      wrap(
        <PrintSheetDialog foCode="MZS014" onClose={vi.fn()} onPrinted={vi.fn()} mayPrint />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByText(/the old copies still work/i)).toBeInTheDocument(),
    );
    expect(screen.getByText("PR-5C6E4A4A")).toBeInTheDocument();
  });

  it("refuses to print an FO with nothing on it", async () => {
    vi.spyOn(sheetApi, "previewSheet").mockResolvedValue({
      ...preview,
      data: {
        ...preview.data,
        totals: { lines_total: 6, lines_numbered: 0, lines_unnumbered: 6, lines_enrolled: 0 },
      },
      meta: { ...preview.meta, printable: false },
    });

    render(
      wrap(
        <PrintSheetDialog foCode="MZS015" onClose={vi.fn()} onPrinted={vi.fn()} mayPrint />,
      ),
    );

    await waitFor(() =>
      expect(screen.getByText(/the sheet would print an empty column/i)).toBeInTheDocument(),
    );
    expect(screen.getByRole("button", { name: /Print the sheet/i })).toBeDisabled();
  });
});
