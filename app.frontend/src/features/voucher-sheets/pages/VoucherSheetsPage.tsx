import { useCallback, useEffect, useState } from "react";
import Alert from "@mui/material/Alert";
import Box from "@mui/material/Box";
import Button from "@mui/material/Button";
import Card from "@mui/material/Card";
import CardContent from "@mui/material/CardContent";
import Chip from "@mui/material/Chip";
import CircularProgress from "@mui/material/CircularProgress";
import Stack from "@mui/material/Stack";
import Table from "@mui/material/Table";
import TableBody from "@mui/material/TableBody";
import TableCell from "@mui/material/TableCell";
import TableHead from "@mui/material/TableHead";
import TableRow from "@mui/material/TableRow";
import Tooltip from "@mui/material/Tooltip";
import Typography from "@mui/material/Typography";
import PrintIcon from "@mui/icons-material/esm/Print";
import PageHeader from "../../../components/resource/PageHeader";
import EmptyState from "../../../components/resource/EmptyState";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { listSheetFos, listSheetPrints } from "../api";
import PrintSheetDialog from "../components/PrintSheetDialog";
import type { SheetFo, SheetPrint } from "../types";

/**
 * The printed per-FO voucher sheet.
 *
 * The backup channel for telling a beneficiary their number, and the reason
 * pre-generated numbers are workable at all: the programme expects never to be
 * given an SMS gateway, so the number has to travel on paper.
 *
 * Two tables, in that order:
 *
 * 1. **Every FO**, with how many of its beneficiaries carry a number. An FO
 *    with none is listed but cannot be printed, with the reason on screen —
 *    the alternative is a disabled button nobody can explain.
 * 2. **Every sheet that has already left the building**, newest first. The
 *    signal to read here is repetition: a reprint is housekeeping, a run of
 *    them from one account is a question.
 */
export default function VoucherSheetsPage() {
  const { can } = useAuth();
  const toast = useToast();

  const mayPrint = can("voucher_numbering.print_sheet");

  const [fos, setFos] = useState<SheetFo[]>([]);
  const [prints, setPrints] = useState<SheetPrint[]>([]);
  const [loading, setLoading] = useState(true);
  const [printingFo, setPrintingFo] = useState<string | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [index, history] = await Promise.all([listSheetFos(), listSheetPrints()]);
      setFos(index.data);
      setPrints(history);
    } catch {
      toast.error("Unable to load the voucher sheets.");
    } finally {
      setLoading(false);
    }
  }, [toast]);

  useEffect(() => {
    void load();
  }, [load]);

  if (loading && fos.length === 0) {
    return (
      <Box sx={{ display: "flex", justifyContent: "center", p: 6 }}>
        <CircularProgress />
      </Box>
    );
  }

  const printableCount = fos.filter((f) => f.printable).length;

  return (
    <Box>
      <PageHeader
        title="Voucher sheets"
        subtitle="One printable sheet per farmer organisation, used as the paper channel for informing beneficiaries of their voucher numbers."
      />

      {/* Said once, at the top. The sheet is not an authorisation. */}
      <Alert severity="info" sx={{ mb: 2.5, fontSize: 12.5 }}>
        A sheet carries live voucher numbers. Every print is watermarked, stamped
        with a reference and recorded against the person who printed it. A number
        on the sheet confirms the entitlement; it never proves who is collecting
        it, and the counter must still verify the beneficiary by fingerprint or
        national ID card.
      </Alert>

      {fos.length === 0 ? (
        <EmptyState
          title="No farmer organisations on the roster"
          description="Import the beneficiary list first. Sheets are generated from the roster, one per FO."
        />
      ) : (
        <Card variant="outlined" sx={{ mb: 2.5 }}>
          <CardContent>
            <Stack
              direction="row"
              justifyContent="space-between"
              alignItems="center"
              sx={{ mb: 1.5 }}
            >
              <Typography sx={{ fontSize: 14, fontWeight: 700 }}>
                Farmer organisations
              </Typography>
              <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
                {printableCount} of {fos.length} ready to print
              </Typography>
            </Stack>

            <Table size="small">
              <TableHead>
                <TableRow>
                  <TableCell>FO</TableCell>
                  <TableCell align="right">On PMU list</TableCell>
                  <TableCell align="right">Numbered</TableCell>
                  <TableCell align="right">Prints</TableCell>
                  <TableCell>Last printed</TableCell>
                  <TableCell align="right" />
                </TableRow>
              </TableHead>
              <TableBody>
                {fos.map((fo) => (
                  <TableRow key={fo.fo_code} hover>
                    <TableCell>
                      <Typography sx={{ fontSize: 13.5, fontWeight: 600 }}>
                        {fo.fo_code}
                      </Typography>
                      {fo.fo_name && (
                        <Typography sx={{ fontSize: 12, color: "text.secondary" }}>
                          {fo.fo_name}
                        </Typography>
                      )}
                    </TableCell>
                    <TableCell align="right">{fo.lines_total}</TableCell>
                    <TableCell align="right">
                      {fo.lines_numbered}
                      {fo.lines_unnumbered > 0 && (
                        <Chip
                          size="small"
                          color="warning"
                          variant="outlined"
                          label={`${fo.lines_unnumbered} without`}
                          sx={{ ml: 0.75, fontSize: 10.5, height: 19, fontWeight: 600 }}
                        />
                      )}
                    </TableCell>
                    <TableCell align="right">{fo.prints}</TableCell>
                    <TableCell sx={{ fontSize: 12.5, color: "text.secondary" }}>
                      {fo.last_printed_at
                        ? new Date(fo.last_printed_at).toLocaleString()
                        : "Never"}
                    </TableCell>
                    <TableCell align="right">
                      {/* A disabled button with no reason beside it is a
                          support call. The tooltip carries the reason. */}
                      <Tooltip
                        title={
                          !mayPrint
                            ? "You do not have permission to print a voucher sheet."
                            : !fo.printable
                              ? "No beneficiary in this FO has a voucher number yet. Generate numbers first under Vouchers → Numbering."
                              : ""
                        }
                      >
                        <span>
                          <Button
                            size="small"
                            variant="outlined"
                            startIcon={<PrintIcon sx={{ fontSize: 16 }} />}
                            disabled={!mayPrint || !fo.printable}
                            onClick={() => setPrintingFo(fo.fo_code)}
                            sx={{ fontWeight: 600 }}
                          >
                            {fo.prints > 0 ? "Reprint" : "Print"}
                          </Button>
                        </span>
                      </Tooltip>
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      )}

      <Card variant="outlined">
        <CardContent>
          <Typography sx={{ fontSize: 14, fontWeight: 700, mb: 0.5 }}>
            Print history
          </Typography>
          <Typography sx={{ fontSize: 12.5, color: "text.secondary", mb: 1.5 }}>
            Every printed sheet carries a unique print reference. A sheet found
            outside its intended use can be traced to its record below.
          </Typography>

          {prints.length === 0 ? (
            <Typography sx={{ fontSize: 12.5, color: "text.secondary" }}>
              No sheets have been printed.
            </Typography>
          ) : (
            <Table size="small">
              <TableHead>
                <TableRow>
                  <TableCell>Reference</TableCell>
                  <TableCell>FO</TableCell>
                  <TableCell align="right">Print no.</TableCell>
                  <TableCell align="right">Numbers</TableCell>
                  <TableCell>Range</TableCell>
                  <TableCell>Printed by</TableCell>
                  <TableCell>Printed at</TableCell>
                  <TableCell>Reason</TableCell>
                </TableRow>
              </TableHead>
              <TableBody>
                {prints.map((p) => (
                  <TableRow key={p.id} hover>
                    <TableCell sx={{ fontFamily: "monospace", fontWeight: 600 }}>
                      {p.reference}
                    </TableCell>
                    <TableCell>{p.fo_code}</TableCell>
                    <TableCell align="right">
                      {p.reprint_number > 1 ? (
                        <Chip
                          size="small"
                          color="warning"
                          variant="outlined"
                          label={p.reprint_number}
                          sx={{ fontSize: 10.5, height: 19, fontWeight: 700 }}
                        />
                      ) : (
                        p.reprint_number
                      )}
                    </TableCell>
                    <TableCell align="right">{p.lines_numbered}</TableCell>
                    <TableCell sx={{ fontFamily: "monospace", fontSize: 12 }}>
                      {p.code_range[0] ?? "—"} … {p.code_range[1] ?? "—"}
                    </TableCell>
                    <TableCell>{p.printed_by ?? "—"}</TableCell>
                    <TableCell sx={{ fontSize: 12.5, color: "text.secondary" }}>
                      {p.printed_at ? new Date(p.printed_at).toLocaleString() : "—"}
                    </TableCell>
                    <TableCell sx={{ fontSize: 12.5, color: "text.secondary" }}>
                      {p.note ?? "—"}
                    </TableCell>
                  </TableRow>
                ))}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      <PrintSheetDialog
        foCode={printingFo}
        mayPrint={mayPrint}
        onClose={() => setPrintingFo(null)}
        onPrinted={() => {
          toast.success("Sheet printed and recorded.");
          void load();
        }}
      />
    </Box>
  );
}
