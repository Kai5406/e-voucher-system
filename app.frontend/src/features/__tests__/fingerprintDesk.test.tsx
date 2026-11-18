import { beforeEach, describe, expect, it, vi } from "vitest";
import { fireEvent, render, screen, waitFor } from "@testing-library/react";
import { ThemeProvider } from "@mui/material";
import { MemoryRouter } from "react-router-dom";
import { theme } from "../../theme";
import FingerprintDeskPage from "../fingerprint-desk/pages/FingerprintDeskPage";
import FingerCapture from "../fingerprint-desk/components/FingerCapture";
import * as deskApi from "../fingerprint-desk/api";
import * as farmersApi from "../farmers/api";
import * as bridge from "../../lib/scannerBridge";
import type { FarmerRecord } from "../farmers/types";

// A desk officer: may capture, may not recapture a finger on file.
vi.mock("../../context/AuthContext", () => ({
  useAuth: () => ({ can: (p: string) => p !== "farmers.recapture_biometrics" }),
}));

function wrap(node: React.ReactNode) {
  return (
    <ThemeProvider theme={theme}>
      <MemoryRouter>{node}</MemoryRouter>
    </ThemeProvider>
  );
}

const ready: bridge.BridgeStatus = {
  reader: "READY",
  detail: null,
  deviceModel: "DEV_UNKNOWN (0)",
  deviceSerial: "H39260503241",
  builtWithSdk: true,
  bridgeVersion: "1.0.0.0",
  wireVersion: 1,
};

function person(overrides: Partial<FarmerRecord> = {}): FarmerRecord {
  return {
    id: "farmer-1",
    full_name: "Jane Banda",
    national_id: "R5R5GC4S",
    farmer_code: "F-WUGJBQ",
    group: { id: "g-1", name: "Tigwirizane", group_code: "BLK007" },
    has_photo: true,
    photo_captured_at: "2026-10-31T09:00:00Z",
    fingerprint_count: 0,
    ...overrides,
  } as FarmerRecord;
}

const reading = (quality: number) => ({
  template: "dGVtcGxhdGU=",
  format: "ISO_19794_2",
  quality,
  deviceModel: "SDU03P",
  deviceSerial: "H39260503241",
});

function queueOf(...rows: FarmerRecord[]) {
  vi.spyOn(deskApi, "deskQueue").mockResolvedValue({
    data: rows,
    meta: { current_page: 1, per_page: 50, total: rows.length, last_page: 1 },
  });
}

beforeEach(() => {
  vi.restoreAllMocks();
  vi.spyOn(bridge, "scannerStatus").mockResolvedValue(ready);
  vi.spyOn(farmersApi, "getFarmerPhoto").mockResolvedValue(new Blob(["x"], { type: "image/jpeg" }));
  vi.spyOn(deskApi, "fingersOnFile").mockResolvedValue({
    onFile: [],
    missing: ["RIGHT_THUMB", "LEFT_THUMB", "RIGHT_INDEX", "LEFT_INDEX"],
    required: 3,
  });
  globalThis.URL.createObjectURL = vi.fn(() => "blob:photo");
  globalThis.URL.revokeObjectURL = vi.fn();
});

async function open(name = "Jane Banda") {
  render(wrap(<FingerprintDeskPage />));
  fireEvent.click(await screen.findByText(name));
  await screen.findByText(/is this the right person/i);
}

describe("Fingerprint desk", () => {
  it("asks only for today's people still short of fingers", async () => {
    queueOf(person());
    render(wrap(<FingerprintDeskPage />));
    await screen.findByText("Jane Banda");

    const params = vi.mocked(deskApi.deskQueue).mock.calls[0][0];
    expect(params?.since).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it("will not take a finger until the face has been checked", async () => {
    queueOf(person());
    const capture = vi.spyOn(bridge, "captureFinger").mockResolvedValue(reading(71));
    const save = vi.spyOn(deskApi, "saveDeskFinger").mockResolvedValue({ fingersOnFile: 1, required: 3 });
    await open();

    const thumb = await screen.findByRole("button", { name: /right thumb/i });
    expect(thumb).toBeDisabled();

    fireEvent.click(screen.getByLabelText(/person in this photo/i));
    await waitFor(() => expect(thumb).toBeEnabled());
    fireEvent.click(thumb);

    await screen.findByText(/right thumb saved/i);
    expect(capture).toHaveBeenCalledWith(1);
    expect(save).toHaveBeenCalledWith("farmer-1", expect.objectContaining({ finger: "RIGHT_THUMB" }), { kind: "PHOTO" }, undefined);
  });

  it("with no photo, takes a finger only after the National ID from the card matches", async () => {
    queueOf(person({ has_photo: false }));
    vi.spyOn(bridge, "captureFinger").mockResolvedValue(reading(71));
    const save = vi.spyOn(deskApi, "saveDeskFinger").mockResolvedValue({ fingersOnFile: 1, required: 3 });
    await open();

    expect(screen.queryByLabelText(/person in this photo/i)).toBeNull();
    const field = screen.getByLabelText(/national id from their card/i);
    const thumb = await screen.findByRole("button", { name: /right thumb/i });

    fireEvent.change(field, { target: { value: "R5R5GC45" } });
    expect(await screen.findByText(/not the number on file/i)).toBeInTheDocument();
    expect(thumb).toBeDisabled();

    fireEvent.change(field, { target: { value: "r5r5 gc4s" } });
    await waitFor(() => expect(thumb).toBeEnabled());
    fireEvent.click(thumb);

    await screen.findByText(/right thumb saved/i);
    expect(save).toHaveBeenCalledWith("farmer-1", expect.anything(), { kind: "NATIONAL_ID", nationalId: "R5R5GC4S" }, undefined);
  });

  it("does not save a read too faint to ever match", async () => {
    queueOf(person());
    vi.spyOn(bridge, "captureFinger").mockResolvedValue(reading(12));
    const save = vi.spyOn(deskApi, "saveDeskFinger");
    await open();

    fireEvent.click(screen.getByLabelText(/person in this photo/i));
    const thumb = await screen.findByRole("button", { name: /right thumb/i });
    await waitFor(() => expect(thumb).toBeEnabled());
    fireEvent.click(thumb);

    expect(await screen.findByText(/too faint \(quality 12\)/i)).toBeInTheDocument();
    expect(save).not.toHaveBeenCalled();
  });

  it("says when nobody is waiting", async () => {
    queueOf();
    render(wrap(<FingerprintDeskPage />));
    expect(await screen.findByText(/no beneficiaries are waiting/i)).toBeInTheDocument();
  });
});

describe("Recapturing a finger on file", () => {
  const onFile = () =>
    vi.spyOn(deskApi, "fingersOnFile").mockResolvedValue({
      onFile: ["RIGHT_THUMB"],
      missing: ["LEFT_THUMB", "RIGHT_INDEX", "LEFT_INDEX"],
      required: 3,
    });

  it("lets an administrator take a finger on file again, after saying so", async () => {
    onFile();
    vi.spyOn(bridge, "captureFinger").mockResolvedValue(reading(80));
    const save = vi.spyOn(deskApi, "saveDeskFinger").mockResolvedValue({ fingersOnFile: 1, required: 3 });
    render(wrap(<FingerCapture farmer={person()} scannerReady canRecapture onDone={() => undefined} />));

    fireEvent.click(await screen.findByLabelText(/person in this photo/i));
    fireEvent.click(await screen.findByText("Right thumb"));
    expect(await screen.findByText(/the finger on file will be replaced/i)).toBeInTheDocument();
    fireEvent.click(screen.getByRole("button", { name: "Recapture" }));

    await screen.findByText(/right thumb recaptured/i);
    expect(save).toHaveBeenCalledWith("farmer-1", expect.objectContaining({ finger: "RIGHT_THUMB" }), { kind: "PHOTO" }, undefined);
  });

  it("offers no recapture to somebody without the grant", async () => {
    onFile();
    render(wrap(<FingerCapture farmer={person()} scannerReady canRecapture={false} onDone={() => undefined} />));

    fireEvent.click(await screen.findByLabelText(/person in this photo/i));
    fireEvent.click(await screen.findByText("Right thumb"));
    expect(screen.queryByText(/the finger on file will be replaced/i)).toBeNull();
  });
});
