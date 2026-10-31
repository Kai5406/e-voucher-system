/**
 * Talking to the fingerprint bridge running on this computer.
 *
 * A web page cannot reach a USB scanner, and the thing that compares two
 * fingerprints is native code in the scanner's SDK. So a small program sits
 * beside the browser, owns the scanner, and answers questions over loopback.
 * This module is the browser's half of that conversation.
 *
 * ## What never crosses this boundary
 *
 * The live fingerprint. `verify` sends the STORED templates down to the bridge
 * and gets back a verdict and a score; the finger that was just read stays
 * inside that process and is discarded. A console that never holds a live
 * template cannot leak one, and the page has no use for it — the match is the
 * answer, not the image.
 *
 * ## Why every failure here has its own name
 *
 * "Could not verify" is useless at a counter. The bridge not being installed,
 * the scanner being unplugged, and the finger being placed badly need three
 * different people to do three different things, so each one keeps its own
 * code and its own sentence all the way to the screen.
 */

/** Where the bridge listens. It walks these in order; so do we. */
const PORTS = [4499, 4500, 4501, 4502];

const WIRE_VERSION = 1;

/**
 * Long enough for a loopback round trip, short enough not to stall a page.
 *
 * Raised from 1.5s after the first real use: the very first probe runs while
 * the browser is still fetching the bundle and the page's own API calls, and
 * the scanner showed as missing until somebody pressed "Check again". The
 * round trip is a millisecond when the machine is idle; the budget is for when
 * it is not.
 */
const PROBE_TIMEOUT_MS = 4000;

/** The bridge waits for a finger, so this has to outlast its own timeout. */
const SCAN_TIMEOUT_MS = 40_000;

export type ReaderState = "READY" | "NOT_ATTACHED" | "BUSY" | "SDK_MISSING" | "FAULTED";

export interface BridgeStatus {
  reader: ReaderState;
  detail: string | null;
  deviceModel: string | null;
  deviceSerial: string | null;
  builtWithSdk: boolean;
  bridgeVersion: string;
  wireVersion: number;
}

export interface MatchResult {
  matched: boolean;
  /** Which candidate matched — the `id` that was sent in. Null when none did. */
  id: string | null;
  score: number;
  quality: number;
  compared: number;
  skipped: number;
  deviceModel: string | null;
  deviceSerial: string | null;
}

export interface Candidate {
  id: string;
  template: string;
}

export type BridgeErrorCode =
  | "BRIDGE_NOT_FOUND"
  | "FORBIDDEN_ORIGIN"
  | "SDK_MISSING"
  | "NOT_ATTACHED"
  | "BUSY"
  | "CAPTURE_TIMEOUT"
  | "CAPTURE_FAILED"
  | "READER_FAULT"
  | "BAD_REQUEST"
  | "UNAUTHORISED"
  | "WIRE_MISMATCH"
  | "UNKNOWN";

export class BridgeError extends Error {
  constructor(
    readonly code: BridgeErrorCode,
    message: string,
  ) {
    super(message);
    this.name = "BridgeError";
  }
}

/**
 * What to put on screen for each failure, in words that name the next action.
 *
 * Deliberately not the bridge's own message for the cases an operator can fix:
 * the bridge is talking to a developer, and this is talking to somebody with a
 * queue in front of them.
 */
export function bridgeErrorMessage(code: BridgeErrorCode, fallback?: string): string {
  switch (code) {
    case "BRIDGE_NOT_FOUND":
      return "No fingerprint scanner software is running on this computer. Install the fingerprint bridge, or use a handset.";
    case "FORBIDDEN_ORIGIN":
      return "The fingerprint bridge on this computer is not configured for this site. Re-run its installer and enter the address of this site.";
    case "SDK_MISSING":
      return "The scanner software on this computer is incomplete, so it cannot read a finger.";
    case "NOT_ATTACHED":
      return "No scanner is connected. Connect the scanner and try again.";
    case "BUSY":
      return "The scanner is already busy with another read. Wait a moment and try again.";
    case "CAPTURE_TIMEOUT":
      return "No finger was read in time. Place the finger flat on the pad and hold it still.";
    case "CAPTURE_FAILED":
      return "The fingerprint image was not clear enough. Clean the pad and the finger, then try again.";
    case "WIRE_MISMATCH":
      return "The fingerprint bridge on this computer is not compatible with this version of the site. Update the bridge.";
    case "READER_FAULT":
      return "The scanner reported a fault. Disconnect and reconnect the scanner, then try again.";
    default:
      return fallback ?? "The scanner could not be used. Try again, or use a handset.";
  }
}

interface ErrorBody {
  code?: string;
  message?: string;
}

/**
 * The port and token, remembered between calls.
 *
 * Found by probing, because the bridge walks its fallback ports when something
 * else on a shared PC already holds 4499. Cached so a verification does not
 * spend four round trips rediscovering it, and thrown away whenever a call
 * fails in a way that suggests the bridge moved or restarted.
 */
let cached: { port: number; token: string | null } | null = null;

export function forgetBridge(): void {
  cached = null;
}

function url(port: number, path: string): string {
  return `http://127.0.0.1:${port}${path}`;
}

async function timed(input: string, init: RequestInit, timeoutMs: number): Promise<Response> {
  // AbortController rather than Promise.race: a request nobody is waiting for
  // still holds the scanner, and the bridge serialises access to it.
  const abort = new AbortController();
  const timer = window.setTimeout(() => abort.abort(), timeoutMs);
  try {
    return await fetch(input, { ...init, signal: abort.signal });
  } finally {
    window.clearTimeout(timer);
  }
}

/** Find the bridge, or say it is not there. */
async function findPort(): Promise<number> {
  if (cached) return cached.port;

  for (const port of PORTS) {
    try {
      const response = await timed(url(port, "/v1/status"), { method: "GET" }, PROBE_TIMEOUT_MS);

      // A 403 is the bridge: it answered, it just will not serve this site.
      // Said now rather than discovered later, because every other call would
      // report the same thing far less clearly.
      if (response.status === 403) {
        throw new BridgeError(
          "FORBIDDEN_ORIGIN",
          bridgeErrorMessage("FORBIDDEN_ORIGIN"),
        );
      }

      if (response.ok) {
        cached = { port, token: null };
        return port;
      }
    } catch (error) {
      if (error instanceof BridgeError) throw error;
      // Connection refused or aborted. Not this port; try the next.
    }
  }

  throw new BridgeError("BRIDGE_NOT_FOUND", bridgeErrorMessage("BRIDGE_NOT_FOUND"));
}

async function failure(response: Response): Promise<BridgeError> {
  let body: ErrorBody = {};
  try {
    body = (await response.json()) as ErrorBody;
  } catch {
    // An error with no body is still an error.
  }

  const code = (body.code ?? "UNKNOWN") as BridgeErrorCode;
  return new BridgeError(code, bridgeErrorMessage(code, body.message));
}

async function token(): Promise<{ port: number; token: string }> {
  const port = await findPort();

  if (cached?.token) {
    return { port, token: cached.token };
  }

  const response = await timed(
    url(port, "/v1/session"),
    { method: "POST", headers: { "Content-Type": "application/json" }, body: "{}" },
    PROBE_TIMEOUT_MS * 4,
  );

  if (!response.ok) {
    forgetBridge();
    throw await failure(response);
  }

  const session = (await response.json()) as { token: string; wireVersion: number };

  if (session.wireVersion !== WIRE_VERSION) {
    forgetBridge();
    throw new BridgeError("WIRE_MISMATCH", bridgeErrorMessage("WIRE_MISMATCH"));
  }

  cached = { port, token: session.token };
  return { port, token: session.token };
}

/**
 * Is there a usable scanner on this computer?
 *
 * Asked before offering a fingerprint option at all, so the choice on screen
 * matches what the machine can actually do. Returns null rather than throwing
 * when there is no bridge: a PC without one is the ordinary case, not a fault.
 */
export async function scannerStatus(): Promise<BridgeStatus | null> {
  try {
    const port = await findPort();
    const response = await timed(url(port, "/v1/status"), { method: "GET" }, PROBE_TIMEOUT_MS);
    if (!response.ok) return null;
    return (await response.json()) as BridgeStatus;
  } catch (error) {
    if (error instanceof BridgeError && error.code === "FORBIDDEN_ORIGIN") {
      throw error;
    }
    return null;
  }
}

/**
 * Read a finger and compare it against this person's stored templates.
 *
 * `candidates` are the templates the server served for ONE claimed person.
 * Comparing against a whole population is a different operation with
 * different arithmetic — false accepts multiply by the number of
 * comparisons — and the bridge caps the count to keep the two apart.
 */
export async function verifyFinger(
  candidates: Candidate[],
  fingerCode = 0,
): Promise<MatchResult> {
  if (candidates.length === 0) {
    // Refused here as well as in the bridge. A person with nothing enrolled
    // has to be sent down another route, not reported as an impostor.
    throw new BridgeError(
      "BAD_REQUEST",
      "No fingerprint is on file for this beneficiary, so fingerprint verification is not possible.",
    );
  }

  const run = async (retrying: boolean): Promise<MatchResult> => {
    const { port, token: bearer } = await token();

    const response = await timed(
      url(port, "/v1/verify"),
      {
        method: "POST",
        headers: { "Content-Type": "application/json", Authorization: `Bearer ${bearer}` },
        body: JSON.stringify({ candidates, fingerCode }),
      },
      SCAN_TIMEOUT_MS,
    );

    // The bridge restarted, or the session aged out. One silent retry with a
    // fresh token, because the operator did nothing wrong and a sign-in
    // prompt for a local helper program would mean nothing to them.
    if (response.status === 401 && !retrying) {
      cached = { port, token: null };
      return run(true);
    }

    if (!response.ok) {
      throw await failure(response);
    }

    return (await response.json()) as MatchResult;
  };

  return run(false);
}

/**
 * Read a finger and hand back its template, for enrolling somebody.
 *
 * Separate from verifyFinger on purpose: this one DOES give the page a live
 * template, which is only acceptable because storing it is the entire point.
 * Nothing in a verification flow should call this.
 */
export async function captureFinger(fingerCode = 0): Promise<{
  template: string;
  format: string;
  quality: number;
  deviceModel: string | null;
  deviceSerial: string | null;
}> {
  const { port, token: bearer } = await token();

  const response = await timed(
    url(port, "/v1/capture"),
    {
      method: "POST",
      headers: { "Content-Type": "application/json", Authorization: `Bearer ${bearer}` },
      body: JSON.stringify({ fingerCode }),
    },
    SCAN_TIMEOUT_MS,
  );

  if (!response.ok) {
    throw await failure(response);
  }

  return (await response.json()) as {
    template: string;
    format: string;
    quality: number;
    deviceModel: string | null;
    deviceSerial: string | null;
  };
}
