import { describe, it, expect } from "vitest";
import { render, screen } from "@testing-library/react";
import { BrowserRouter } from "react-router-dom";
import { ThemeProvider } from "@mui/material";
import Login from "../Login";
import { AuthProvider } from "../../context/AuthContext";
import { theme } from "../../theme";

describe("Smoke", () => {
  it("renders the login page", () => {
    render(
      <ThemeProvider theme={theme}>
        <BrowserRouter>
          <AuthProvider>
            <Login />
          </AuthProvider>
        </BrowserRouter>
      </ThemeProvider>,
    );

    expect(screen.getByRole("button", { name: /sign in/i })).toBeInTheDocument();
  });
});
