import { beforeEach, describe, expect, it } from "vitest";
import { fireEvent, render, screen } from "@testing-library/react";
import { useTheme } from "@mui/material";
import { ColorModeProvider } from "../../context/ColorModeContext";
import ColorModeSwitch from "../../layouts/ColorModeSwitch";

function ModeShown() {
  const theme = useTheme();
  return <span data-testid="mode">{theme.palette.mode}</span>;
}

function renderSwitch() {
  return render(
    <ColorModeProvider>
      <ColorModeSwitch />
      <ModeShown />
    </ColorModeProvider>,
  );
}

beforeEach(() => {
  window.localStorage.clear();
});

describe("Light or dark", () => {
  it("starts light, switches to dark, and remembers it in this browser", () => {
    renderSwitch();
    expect(screen.getByTestId("mode")).toHaveTextContent("light");

    fireEvent.click(screen.getByRole("button", { name: /light or dark/i }));
    fireEvent.click(screen.getByRole("menuitem", { name: /dark/i }));

    expect(screen.getByTestId("mode")).toHaveTextContent("dark");
    expect(window.localStorage.getItem("evoucher.colorMode")).toBe("dark");
  });

  it("opens in the mode picked last time", () => {
    window.localStorage.setItem("evoucher.colorMode", "dark");
    renderSwitch();
    expect(screen.getByTestId("mode")).toHaveTextContent("dark");
  });

  it("ignores a stored value it does not know", () => {
    window.localStorage.setItem("evoucher.colorMode", "purple");
    renderSwitch();
    expect(screen.getByTestId("mode")).toHaveTextContent("light");
  });
});
