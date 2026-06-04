import type { ReactNode } from "react";
import { useEffect, useState } from "react";
import { Link as RouterLink, useNavigate, useParams } from "react-router-dom";
import {
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  CircularProgress,
  Divider,
  Link as MuiLink,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableRow,
  Typography,
} from "@mui/material";
import EditIcon from "@mui/icons-material/esm/Edit";
import PageHeader from "../../../components/resource/PageHeader";
import { useAuth } from "../../../context/AuthContext";
import { getGroup } from "../api";
import type { GroupRecord, GroupRosterMember } from "../types";

type ValidationStatus = GroupRosterMember["validation_status"];

const VALIDATION_LABEL: Record<ValidationStatus, string> = {
  PENDING: "Pending",
  VALIDATED: "Validated",
  REJECTED: "Rejected",
  DEREGISTERED: "Deregistered",
};

const VALIDATION_COLOR: Record<ValidationStatus, "default" | "success" | "warning" | "error"> = {
  PENDING: "warning",
  VALIDATED: "success",
  REJECTED: "error",
  DEREGISTERED: "default",
};

function Field({ label, children }: { label: string; children: ReactNode }) {
  return (
    <Box>
      <Typography
        sx={{
          fontSize: 11,
          textTransform: "uppercase",
          letterSpacing: 0.6,
          color: "text.secondary",
          fontWeight: 700,
          mb: 0.5,
        }}
      >
        {label}
      </Typography>
      <Box sx={{ fontSize: 14 }}>{children}</Box>
    </Box>
  );
}

function SectionTitle({ children }: { children: ReactNode }) {
  return (
    <Typography
      sx={{
        fontSize: 11,
        fontWeight: 700,
        letterSpacing: 0.6,
        textTransform: "uppercase",
        color: "text.secondary",
        mb: 1.5,
      }}
    >
      {children}
    </Typography>
  );
}

export default function GroupViewPage() {
  const { id = "" } = useParams();
  const navigate = useNavigate();
  const { can } = useAuth();
  const canWrite = can("groups.update");
  const [group, setGroup] = useState<GroupRecord | null>(null);

  useEffect(() => {
    void getGroup(id).then(setGroup);
  }, [id]);

  if (!group) {
    return (
      <Box sx={{ p: 6, display: "grid", placeItems: "center" }}>
        <CircularProgress />
      </Box>
    );
  }

  return (
    <>
      <PageHeader
        title={group.name}
        crumbs={[{ label: "Groups", to: "/groups" }, { label: group.name }]}
        actions={
          canWrite ? (
            <Button
              variant="contained"
              size="small"
              startIcon={<EditIcon sx={{ fontSize: 16 }} />}
              onClick={() => navigate(`/groups/${id}/edit`)}
            >
              Edit
            </Button>
          ) : null
        }
      />
      <Card sx={{ maxWidth: 800 }}>
        <CardContent sx={{ p: 3 }}>
          <Stack spacing={3}>
            <Box>
              <SectionTitle>Group details</SectionTitle>
              <Stack spacing={2}>
                <Field label="Name">
                  <Typography>{group.name}</Typography>
                </Field>
                <Field label="Code">
                  <Typography sx={{ fontFamily: "monospace" }}>{group.group_code}</Typography>
                </Field>
                <Field label="Type">
                  <Chip
                    size="small"
                    variant="outlined"
                    label={group.type === "COOP" ? "Cooperative" : "Club"}
                    sx={{ fontSize: 11, height: 22 }}
                  />
                </Field>
                <Field label="Status">
                  <Chip
                    size="small"
                    color={group.status === "ACTIVE" ? "success" : "default"}
                    label={group.status === "ACTIVE" ? "Active" : "Suspended"}
                    sx={{ fontSize: 11, height: 22 }}
                  />
                </Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Location</SectionTitle>
              <Stack spacing={2}>
                <Field label="District"><Typography>{group.district}</Typography></Field>
                <Field label="EPA"><Typography>{group.epa}</Typography></Field>
                <Field label="Section">
                  <Typography>{group.section ?? "—"}</Typography>
                </Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <SectionTitle>Group leader</SectionTitle>
              <Stack spacing={2}>
                <Field label="Name"><Typography>{group.leader_name}</Typography></Field>
                <Field label="National ID">
                  <Typography sx={{ fontFamily: "monospace" }}>{group.leader_national_id}</Typography>
                </Field>
                <Field label="Phone"><Typography>{group.leader_phone}</Typography></Field>
              </Stack>
            </Box>
            <Divider />
            <Box>
              <Stack direction="row" alignItems="baseline" justifyContent="space-between" sx={{ mb: 1.5 }}>
                <SectionTitle>Members</SectionTitle>
                <Typography sx={{ fontSize: 12, color: "text.secondary", fontVariantNumeric: "tabular-nums" }}>
                  {group.farmers_count ?? group.farmers?.length ?? 0} / {group.max_members}
                </Typography>
              </Stack>
              {(group.farmers?.length ?? 0) === 0 ? (
                <Typography sx={{ fontSize: 13, color: "text.disabled" }}>
                  No farmers registered in this group yet.
                </Typography>
              ) : (
                <Table
                  size="small"
                  sx={{
                    "& th": { fontSize: 11, fontWeight: 700, letterSpacing: 0.4, textTransform: "uppercase", color: "text.secondary" },
                    "& td": { fontSize: 13 },
                  }}
                >
                  <TableHead>
                    <TableRow>
                      <TableCell>Name</TableCell>
                      <TableCell>Code</TableCell>
                      <TableCell>Phone</TableCell>
                      <TableCell>Status</TableCell>
                    </TableRow>
                  </TableHead>
                  <TableBody>
                    {group.farmers!.map((farmer) => (
                      <TableRow key={farmer.id} hover>
                        <TableCell>
                          <MuiLink component={RouterLink} to={`/farmers/${farmer.id}`} underline="hover" sx={{ color: "text.primary", fontWeight: 600 }}>
                            {farmer.full_name}
                          </MuiLink>
                        </TableCell>
                        <TableCell sx={{ fontFamily: "monospace", color: "text.secondary" }}>{farmer.farmer_code}</TableCell>
                        <TableCell sx={{ color: "text.secondary" }}>{farmer.phone}</TableCell>
                        <TableCell>
                          <Chip
                            size="small"
                            label={VALIDATION_LABEL[farmer.validation_status]}
                            color={VALIDATION_COLOR[farmer.validation_status]}
                            sx={{ fontSize: 11, height: 22 }}
                          />
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              )}
            </Box>
          </Stack>
        </CardContent>
      </Card>
    </>
  );
}
