import type { ReactNode } from "react";
import { Box, Breadcrumbs, Link as MuiLink, Typography } from "@mui/material";
import NavigateNextIcon from "@mui/icons-material/esm/NavigateNext";
import { Link as RouterLink } from "react-router-dom";

export interface Crumb {
  label: string;
  to?: string;
}

interface PageHeaderProps {
  title: string;
  subtitle?: string;
  crumbs?: Crumb[];
  actions?: ReactNode;
}

export default function PageHeader({ title, subtitle, crumbs, actions }: PageHeaderProps) {
  return (
    <Box
      sx={{
        display: "flex",
        alignItems: "flex-start",
        justifyContent: "space-between",
        gap: 2,
        mb: 2.5,
        flexWrap: "wrap",
      }}
    >
      <Box>
        {crumbs && crumbs.length > 0 && (
          <Breadcrumbs
            separator={<NavigateNextIcon sx={{ fontSize: 16, color: "text.disabled" }} />}
            sx={{ mb: 0.75, fontSize: 13 }}
          >
            {crumbs.map((crumb, index) =>
              crumb.to ? (
                <MuiLink
                  key={index}
                  component={RouterLink}
                  to={crumb.to}
                  underline="hover"
                  sx={{ fontSize: 13, color: "text.secondary" }}
                >
                  {crumb.label}
                </MuiLink>
              ) : (
                <Typography key={index} sx={{ fontSize: 13, color: "text.primary", fontWeight: 600 }}>
                  {crumb.label}
                </Typography>
              ),
            )}
          </Breadcrumbs>
        )}
        <Typography variant="h5">{title}</Typography>
        {subtitle && (
          <Typography color="text.secondary" sx={{ mt: 0.5, fontSize: 14 }}>
            {subtitle}
          </Typography>
        )}
      </Box>
      {actions && <Box sx={{ display: "flex", gap: 1, flexShrink: 0 }}>{actions}</Box>}
    </Box>
  );
}
