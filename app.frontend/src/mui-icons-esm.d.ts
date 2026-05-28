// MUI icons ship per-icon ESM files (export default) under /esm, but without
// .d.ts there. We import from /esm to dodge the CJS default-interop bug in
// Vite's dev pre-bundle while keeping fast, per-icon bundling (importing from
// the package root barrel pulls in ~2k icons and cripples dev/test startup).
// Borrow the component type from the root declarations, which do ship .d.ts.
declare module "@mui/icons-material/esm/*" {
  const Icon: (typeof import("@mui/icons-material/Add"))["default"];
  export default Icon;
}
