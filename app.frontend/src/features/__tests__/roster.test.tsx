import { describe, expect, it, vi, beforeEach, afterEach } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { BrowserRouter } from "react-router-dom";
import { ThemeProvider } from "@mui/material";
import { theme } from "../../theme";
import { resources } from "../../resources/registry";
import { rosterResource } from "../roster/resource";
import RosterRowDialog from "../roster/components/RosterRowDialog";
import type { RosterEntry } from "../roster/types";
import { MATCH_STATE_COLOURS } from "../roster/types";
import * as rosterApi from "../roster/api";

function wrap(node: React.ReactNode) {
  return (
    <ThemeProvider theme={theme}>
      <BrowserRouter>{node}</BrowserRouter>
    </ThemeProvider>
  );
}

const entry: RosterEntry = {
  id: "row-1",
  label: "MZS014-0001 · Lemson Ziwa",
  serial: "0001",
  name: "Lemson Ziwa",
  // Seven characters: one of the 614 in PMU's real file.
  national_id: "TSBS757",
  gender: "Male",
  fo_code: "MZS014",
  fo_name: "Chipalato Club",
  add: "Mzuzu",
  district_name: "Mzimba South",
  epa_name: "Emfeni",
  section_name: "Kamilawanthu",
  national_id_well_formed: false,
  resolved_gender: "M",
  placed: true,
  district_id: "d1",
  epa_id: "e1",
  section_id: "s1",
  match_state: "UNMATCHED",
  match_state_label: "Not verified",
  match_method: null,
  match_method_label: null,
  match_note: null,
  matched_at: null,
  farmer_id: null,
  source_file: "SAPP_II_Supported_EPAs.xlsx",
  source_sheet: "Mzimba South",
  source_row: 418,
};

describe("the roster resource", () => {
  it("is in the registry, under Registration, gated on roster.view", () => {
    expect(resources).toContain(rosterResource);
    expect(rosterResource.navGroup).toBe("registration");
    expect(rosterResource.permissions).toEqual(["roster.view"]);
  });

  it("offers no create or edit page", () => {
    // PMU's list is loaded from their file and married up at enrolment. A
    // console form that let somebody type a new beneficiary straight onto the
    // official list would be inventing one.
    expect(rosterResource.pages.create).toBeUndefined();
    expect(rosterResource.pages.edit).toBeUndefined();
  });

  it("does not paint 'not yet found' as a failure", () => {
    // Every row starts UNMATCHED and it is a valid place for one to end. Red
    // would tell an officer to go and fix something that is not broken.
    expect(MATCH_STATE_COLOURS.UNMATCHED).toBe("default");
    expect(MATCH_STATE_COLOURS.MATCHED).toBe("success");
  });
});

describe("one row, opened", () => {
  beforeEach(() => {
    vi.restoreAllMocks();
  });

  afterEach(() => {
    vi.restoreAllMocks();
  });

  it("shows PMU's value and our reading of it side by side", () => {
    render(wrap(<RosterRowDialog entry={entry} onClose={() => {}} onChanged={() => {}} />));

    // Both halves. Seeing the typo next to the verdict is what settles a
    // doubtful row: "the list says TSBS757, their card says H6AEQT1G".
    expect(screen.getByText("Source record (PMU)")).toBeInTheDocument();
    expect(screen.getByText("Interpreted values")).toBeInTheDocument();
    expect(screen.getByText("TSBS757")).toBeInTheDocument();
    expect(
      screen.getByText(/not 8 letters or numbers/i),
    ).toBeInTheDocument();
  });

  it("says which file and row it came from", () => {
    // So a row can always be read back against the spreadsheet somebody sent.
    render(wrap(<RosterRowDialog entry={entry} onClose={() => {}} onChanged={() => {}} />));

    expect(screen.getByText("SAPP_II_Supported_EPAs.xlsx")).toBeInTheDocument();
    expect(screen.getByText(/row 418/)).toBeInTheDocument();
  });

  it("offers no way to match from here", () => {
    // Matching happens at enrolment, with the beneficiary present and their
    // card in hand. It is the only place anybody can actually tell.
    render(wrap(<RosterRowDialog entry={entry} onClose={() => {}} onChanged={() => {}} />));

    expect(screen.queryByRole("button", { name: /^match$/i })).toBeNull();
  });

  it("will not set a line aside without a reason", async () => {
    render(wrap(<RosterRowDialog entry={entry} onClose={() => {}} onChanged={() => {}} />));

    fireEvent.click(screen.getByRole("button", { name: /exclude/i }));

    // The confirm button stays off until a reason is typed, rather than
    // scolding afterwards. Somebody will ask why this beneficiary vanished.
    const confirm = screen.getByRole("button", { name: /^exclude$/i });
    expect(confirm).toBeDisabled();

    fireEvent.change(screen.getByLabelText(/reason/i), {
      target: { value: "Duplicate of row 418 in the same FO" },
    });
    expect(confirm).toBeEnabled();
  });

  it("sends the reason when setting a line aside", async () => {
    const discard = vi
      .spyOn(rosterApi, "discardRosterEntry")
      .mockResolvedValue({ ...entry, match_state: "DISCARDED" });
    const onChanged = vi.fn();

    render(wrap(<RosterRowDialog entry={entry} onClose={() => {}} onChanged={onChanged} />));

    fireEvent.click(screen.getByRole("button", { name: /exclude/i }));
    fireEvent.change(screen.getByLabelText(/reason/i), {
      target: { value: "Moved to Lilongwe" },
    });
    fireEvent.click(screen.getByRole("button", { name: /^exclude$/i }));

    await waitFor(() => {
      expect(discard).toHaveBeenCalledWith("row-1", "Moved to Lilongwe");
    });
    expect(onChanged).toHaveBeenCalled();
  });

  it("offers to release a claim only on a row that has one", () => {
    const matched: RosterEntry = {
      ...entry,
      match_state: "MATCHED",
      match_state_label: "Verified",
      match_method: "NATIONAL_ID",
      match_method_label: "National ID",
      farmer_id: "f1",
      farmer: {
        id: "f1",
        farmer_code: "FA-0001",
        full_name: "Lemson Ziwa",
        national_id: "H6AEQT1G",
      },
    };

    const { unmount } = render(
      wrap(<RosterRowDialog entry={matched} onClose={() => {}} onChanged={() => {}} />),
    );
    expect(screen.getByRole("button", { name: /release claim/i })).toBeInTheDocument();
    // A matched row cannot be set aside — the claim comes off first.
    expect(screen.queryByRole("button", { name: /exclude/i })).toBeNull();
    unmount();

    render(wrap(<RosterRowDialog entry={entry} onClose={() => {}} onChanged={() => {}} />));
    expect(screen.queryByRole("button", { name: /release claim/i })).toBeNull();
  });

  it("promises the beneficiary survives a released claim", async () => {
    const matched: RosterEntry = {
      ...entry,
      match_state: "MATCHED",
      match_state_label: "Verified",
      farmer_id: "f1",
      farmer: {
        id: "f1",
        farmer_code: "FA-0001",
        full_name: "Lemson Ziwa",
        national_id: "H6AEQT1G",
      },
    };

    render(wrap(<RosterRowDialog entry={matched} onClose={() => {}} onChanged={() => {}} />));
    fireEvent.click(screen.getByRole("button", { name: /release claim/i }));

    // Saying so on screen matters: an officer who thinks releasing a claim
    // deletes the person will leave a wrong match in place instead.
    expect(
      screen.getByText(/remains enrolled, including fingerprints/i),
    ).toBeInTheDocument();
  });

  it("renders nothing when no row is open", () => {
    const { container } = render(
      wrap(<RosterRowDialog entry={null} onClose={() => {}} onChanged={() => {}} />),
    );
    expect(container).toBeEmptyDOMElement();
  });
});
