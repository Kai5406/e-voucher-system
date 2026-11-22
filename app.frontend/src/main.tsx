import React from "react";
import ReactDOM from "react-dom/client";
import { BrowserRouter } from "react-router-dom";
import App from "./App";
import BrandThemeProvider from "./components/brand/BrandThemeProvider";
import { ErrorBoundary } from "./components/ErrorBoundary";
import { AuthProvider } from "./context/AuthContext";
import { ColorModeProvider } from "./context/ColorModeContext";
import { ToastProvider } from "./lib/toast";

const rootElement = document.getElementById("root");
if (!rootElement) {
  throw new Error("Root element #root not found");
}

ReactDOM.createRoot(rootElement).render(
  <React.StrictMode>
    <ColorModeProvider>
      <BrowserRouter>
        {/* Inside the router, so the fallback can offer a way back. This is the
            last line of defence — a throw in a provider or the layout shell
            itself lands here rather than blanking the document. */}
        <ErrorBoundary>
          <AuthProvider>
            <BrandThemeProvider>
              <ToastProvider>
                <App />
              </ToastProvider>
            </BrandThemeProvider>
          </AuthProvider>
        </ErrorBoundary>
      </BrowserRouter>
    </ColorModeProvider>
  </React.StrictMode>,
);
