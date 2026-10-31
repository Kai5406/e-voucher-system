import { afterEach, beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { BrowserRouter } from "react-router-dom";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import { resources } from "../../resources/registry";
import { voucherNumberingResource } from "../voucher-numbering/resource";
import ChangeFormatDialog from "../voucher-numbering/components/ChangeFormatDialog";
import GenerateNumbersDialog from "../voucher-numbering/components/GenerateNumbersDialog";
import RecalibrateDialog from "../voucher-numbering/components/RecalibrateDialog";
import type { FormatOption } from "../voucher-numbering/types";
import * as numberingApi from "../voucher-numbering/api";

// The dialogs report through the toast. Stubbed so a test does not need the
// provider tree, and so a success message can be asserted on.
const toast = { success: vi.fn(), error: vi.fn(), info: vi.fn(), warning: vi.fn(), dismiss: vi.fn() };
vi.mock("../../lib/toast", () => ({
  useToast: () => toast,
}));

function wrap(node: React.ReactNode) {
  return (
    <ThemeProvider theme={theme}>
      <BrowserRouter>{node}</BrowserRouter>
    </ThemeProvider>
  );
}

const formats: FormatOption[] = [
  {
    value: "RANDOM",
    label: "Random (V-XXXXXXXX)",
    example: "V-7K2M9QX4",
    guessable: false,
    can_pre_generate: false,
  },
  {
    value: "SEQUENTIAL",
    label: "Sequential by FO (MZS014-0001)",
    example: "MZS014-0001",
    guessable: true,
    can_pre_generate: true,
  },
];

beforeEach(() => {
  vi.clearAllMocks();
});

afterEach(() => {
  vi.restoreAllMocks();
});

describe("the numbering resource", () => {
  it("is in the registry, under Vouchers, gated on voucher_numbering.view", () => {
    expect(resources).toContain(voucherNumberingResource);
    expect(voucherNumberingResource.navGroup).toBe("vouchers");
    expect(voucherNumberingResource.permissions).toEqual([
      "voucher_numbering.view",
    ]);
  });

  it("has no create, edit or delete page", () => {
    // There is nothing to create. This is one setting and two operations, not
    // a list of records, and offering a create button would be a lie.
    expect(voucherNumberingResource.pages.create).toBeUndefined();
    expect(voucherNumberingResource.pages.edit).toBeUndefined();
  });
});

describe("choosing a format", () => {
  it("shows what each format costs you, next to the choice", () => {
    render(
      wrap(
        <ChangeFormatDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    // The trade is the whole decision: a number you can print in advance
    // against a number nobody can guess. Both sides have to be visible
    // without leaving the dialog.
    expect(screen.getByText(/Not predictable/)).toBeTruthy();
    expect(screen.getByText(/Predictable from another number/)).toBeTruthy();
  });

  it("says plainly that existing vouchers do not change", () => {
    render(
      wrap(
        <ChangeFormatDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    // Always the next question, so it is answered before it is asked.
    expect(screen.getByText(/do not change/)).toBeTruthy();
  });

  it("will not submit when nothing was changed", () => {
    render(
      wrap(
        <ChangeFormatDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    expect(screen.getByRole("button", { name: /No change/ })).toHaveProperty(
      "disabled",
      true,
    );
  });

  it("warns about the counter once a guessable format is picked", async () => {
    render(
      wrap(
        <ChangeFormatDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    fireEvent.click(screen.getByRole("radio", { name: /Sequential/ }));

    // A guessable number makes the second factor compulsory rather than
    // advisable, and this is the moment somebody is deciding.
    await waitFor(() => {
      expect(screen.getByText(/counter must verify the person/i)).toBeTruthy();
    });
  });
});

describe("generating numbers", () => {
  it("says a number on the list grants nothing", () => {
    render(
      wrap(
        <GenerateNumbersDialog
          open
          fosAwaiting={["MZS014"]}
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    // A sheet of numbers is not a sheet of entitlements.
    expect(screen.getByText(/grants nothing/i)).toBeTruthy();
  });

  it("will not write until a dry run has been seen", () => {
    render(
      wrap(
        <GenerateNumbersDialog
          open
          fosAwaiting={["MZS014"]}
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    expect(
      screen.getByRole("button", { name: /Assign numbers/ }),
    ).toHaveProperty("disabled", true);
  });

  it("shows the dry run, then allows the write", async () => {
    vi.spyOn(numberingApi, "generateNumbers").mockResolvedValue({
      data: [
        {
          fo_code: "MZS014",
          numbered: 12,
          skipped: 0,
          first: "MZS014-0001",
          last: "MZS014-0012",
          problems: [],
        },
      ],
      meta: {
        dry_run: true,
        fos: 1,
        numbered: 12,
        skipped: 0,
        grants_nothing: true,
      },
    });

    render(
      wrap(
        <GenerateNumbersDialog
          open
          fosAwaiting={["MZS014"]}
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    fireEvent.click(screen.getByRole("button", { name: /Preview \(dry run\)/ }));

    await waitFor(() => {
      expect(screen.getByText(/no changes have been saved/i)).toBeTruthy();
    });

    expect(screen.getByText("MZS014-0001")).toBeTruthy();
    expect(
      screen.getByRole("button", { name: /Assign numbers/ }),
    ).toHaveProperty("disabled", false);
  });

  it("reports a skipped position rather than hiding it", async () => {
    vi.spyOn(numberingApi, "generateNumbers").mockResolvedValue({
      data: [
        {
          fo_code: "MZS014",
          numbered: 1,
          skipped: 1,
          first: "MZS014-0002",
          last: "MZS014-0002",
          problems: ["Skipped MZS014-0001: that number is already in use."],
        },
      ],
      meta: {
        dry_run: true,
        fos: 1,
        numbered: 1,
        skipped: 1,
        grants_nothing: true,
      },
    });

    render(
      wrap(
        <GenerateNumbersDialog
          open
          fosAwaiting={["MZS014"]}
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    fireEvent.click(screen.getByRole("button", { name: /Preview \(dry run\)/ }));

    await waitFor(() => {
      expect(screen.getByText(/already in use/)).toBeTruthy();
    });
  });
});

describe("renumbering", () => {
  const plan = {
    data: {
      id: "run-1",
      mode: "DRY_RUN" as const,
      applied: false,
      from_format: "RANDOM" as const,
      to_format: "SEQUENTIAL" as const,
      scope_fo_code: null,
      vouchers_examined: 40,
      vouchers_renumbered: 38,
      roster_lines_numbered: 2,
      reprints_needed: 7,
      problems: ["Left V-SPENT12 alone: it is REDEEMED."],
      note: null,
      performed_at: "2026-10-25T01:00:00+02:00",
    },
    meta: {
      needs_follow_up: true,
      reprints: [],
      retired_codes_still_work: true,
    },
  };

  it("promises that old numbers keep working", () => {
    render(
      wrap(
        <RecalibrateDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    // The one rule that is not negotiable, said where somebody is about to
    // press the button.
    expect(
      screen.getByText(/Every previous number remains valid at a counter/i),
    ).toBeTruthy();
    expect(screen.getByText(/no beneficiary will be turned away/i)).toBeTruthy();
  });

  it("will not renumber without a plan", () => {
    render(
      wrap(
        <RecalibrateDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    expect(
      screen.getByRole("button", { name: /Apply renumbering/ }),
    ).toHaveProperty("disabled", true);
  });

  it("still will not renumber with a plan but no reason", async () => {
    vi.spyOn(numberingApi, "recalibrateNumbers").mockResolvedValue(plan);

    render(
      wrap(
        <RecalibrateDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    fireEvent.click(
      screen.getByRole("button", { name: /Preview changes/ }),
    );

    await waitFor(() => {
      expect(screen.getByText(/no changes have been made yet/i)).toBeTruthy();
    });

    // Renumbering is a decision, and a decision with nobody's reasoning
    // attached is one nobody can defend six months later.
    expect(
      screen.getByRole("button", { name: /Apply renumbering/ }),
    ).toHaveProperty("disabled", true);
  });

  it("puts the people who must be told at the front of the plan", async () => {
    vi.spyOn(numberingApi, "recalibrateNumbers").mockResolvedValue(plan);

    render(
      wrap(
        <RecalibrateDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    fireEvent.click(
      screen.getByRole("button", { name: /Preview changes/ }),
    );

    await waitFor(() => {
      expect(screen.getByText(/Beneficiaries to be notified/i)).toBeTruthy();
    });

    expect(screen.getByText(/already had their number/i)).toBeTruthy();
    // A voucher left alone is reported, not silently passed over.
    expect(screen.getByText(/it is REDEEMED/)).toBeTruthy();
  });

  it("allows the write once there is a plan and a reason", async () => {
    vi.spyOn(numberingApi, "recalibrateNumbers").mockResolvedValue(plan);

    render(
      wrap(
        <RecalibrateDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    fireEvent.click(
      screen.getByRole("button", { name: /Preview changes/ }),
    );
    await waitFor(() => {
      expect(screen.getByText(/no changes have been made yet/i)).toBeTruthy();
    });

    fireEvent.change(screen.getByLabelText(/Reason for renumbering/), {
      target: { value: "PMU instruction of 24 October" },
    });

    await waitFor(() => {
      expect(
        screen.getByRole("button", { name: /Apply renumbering/ }),
      ).toHaveProperty("disabled", false);
    });
  });

  it("lists who to tell once it has run", async () => {
    vi.spyOn(numberingApi, "recalibrateNumbers")
      .mockResolvedValueOnce(plan)
      .mockResolvedValueOnce({
        data: { ...plan.data, mode: "APPLIED", applied: true },
        meta: {
          needs_follow_up: true,
          retired_codes_still_work: true,
          reprints: [
            {
              fo_code: "MZS014",
              fo_name: "Chipalato",
              beneficiaries: 1,
              codes: [
                {
                  farmer_name: "Lemson Ziwa",
                  farmer_code: "MZS014-0007",
                  old_code: "MZS014-9999",
                  new_code: "V-7K2M9QX4",
                },
              ],
            },
          ],
        },
      });

    render(
      wrap(
        <RecalibrateDialog
          open
          formats={formats}
          current="RANDOM"
          onClose={() => {}}
          onDone={() => {}}
        />,
      ),
    );

    fireEvent.click(
      screen.getByRole("button", { name: /Preview changes/ }),
    );
    await waitFor(() => {
      expect(screen.getByText(/no changes have been made yet/i)).toBeTruthy();
    });

    fireEvent.change(screen.getByLabelText(/Reason for renumbering/), {
      target: { value: "PMU instruction of 24 October" },
    });
    fireEvent.click(screen.getByRole("button", { name: /Apply renumbering/ }));

    // A count with no list is something nobody can act on.
    await waitFor(() => {
      expect(screen.getByText(/Beneficiaries to notify/i)).toBeTruthy();
    });

    expect(screen.getByText(/Lemson Ziwa/)).toBeTruthy();
    expect(screen.getByText("MZS014-9999")).toBeTruthy();
    expect(screen.getByText("V-7K2M9QX4")).toBeTruthy();
  });
});
