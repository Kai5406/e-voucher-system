import "@testing-library/jest-dom/vitest";
import { cleanup } from "@testing-library/react";
import { afterEach } from "vitest";

// Vitest runs without `globals`, so React Testing Library never registers its
// automatic cleanup. Without this, every render in a file stays in the document
// and queries start matching leftovers from earlier tests — which shows up as a
// baffling "found multiple elements" on a test that only rendered once.
afterEach(cleanup);
