import { useCallback, useEffect, useState } from "react";
import { Alert, Box, Button, Stack, Typography } from "@mui/material";
import axios from "axios";
import { useAuth } from "../../../context/AuthContext";
import { useToast } from "../../../lib/toast";
import { redeemVoucher } from "../api";
import type { HandOverResult, RedemptionUserRef } from "../types";
import { getDealerDashboard, lookupVoucherRich } from "../portal/api";
import type { DealerDashboard, LookupResult } from "../portal/types";
import FlowStepper, { type FlowStep } from "../portal/components/FlowStepper";
import ScanScreen from "../portal/screens/ScanScreen";
import ReviewScreen, { type RedemptionChoice } from "../portal/screens/ReviewScreen";
import DoneScreen from "../portal/screens/DoneScreen";
import UnlinkedDealerScreen from "../portal/screens/UnlinkedDealerScreen";
import ShopPicker from "../portal/components/ShopPicker";

/**
 * Dealer-facing Redemption Portal.
 *
 * Three discrete states wrapped in one cohesive experience:
 *
 *   1. SCAN    — Hero input for the voucher code + today's stats + recent
 *                redemptions strip. Mobile-first big tap target, autofocus,
 *                auto-uppercased input.
 *   2. REVIEW  — Rich confirmation card showing the farmer, the package
 *                items (what to physically hand over), the four readiness
 *                gates, a district-mismatch warning if applicable.
 *   3. DONE    — Celebration + printable receipt + "redeem next" CTA.
 *
 * Errors are surfaced inline on the screen they belong to; no orphan alerts.
 */
interface SharedMember {
  voucher_code: string;
  full_name: string | null;
  farmer_code: string | null;
  status: string;
}

export default function RedemptionPortalPage() {
  const toast = useToast();
  const { user } = useAuth();

  const [step, setStep] = useState<FlowStep>("scan");
  const [code, setCode] = useState("");
  const [lookupBusy, setLookupBusy] = useState(false);
  const [lookupError, setLookupError] = useState<string | null>(null);
  // A voucher number two members share: the counter picks who is here.
  const [members, setMembers] = useState<SharedMember[] | null>(null);
  const [result, setResult] = useState<LookupResult | null>(null);
  const [redeemBusy, setRedeemBusy] = useState(false);
  const [redeemError, setRedeemError] = useState<string | null>(null);
  const [redeemedAt, setRedeemedAt] = useState<string | null>(null);
  const [confirmedBy, setConfirmedBy] = useState<RedemptionUserRef | null>(null);
  const [handOver, setHandOver] = useState<HandOverResult | null>(null);
  const [dashboard, setDashboard] = useState<DealerDashboard | null>(null);
  // The shop picked at the counter, for someone who works for any shop
  // (the system admin, PMU November 2026). A dealer's shop is their own.
  const [shopId, setShopId] = useState<string | null>(null);

  const loadDashboard = useCallback(async () => {
    try {
      setDashboard(await getDealerDashboard(shopId));
    } catch {
      // Silently degrade — dashboard is purely informational.
      setDashboard(null);
    }
  }, [shopId]);

  useEffect(() => {
    void loadDashboard();
  }, [loadDashboard]);

  const reset = () => {
    setStep("scan");
    setCode("");
    setResult(null);
    setLookupError(null);
    setMembers(null);
    setRedeemError(null);
    setRedeemedAt(null);
    setConfirmedBy(null);
    setHandOver(null);
  };

  const picksShop = dashboard?.picks_shop === true;
  const pickedShop = picksShop ? shopId : null;
  // Nothing can be redeemed until the shop is known.
  const needsShop = picksShop && !shopId;

  const onLookup = async (override?: string) => {
    const trimmed = (override ?? code).trim().toUpperCase();
    if (!trimmed) {
      setLookupError("Enter a voucher code.");
      return;
    }
    setLookupBusy(true);
    setLookupError(null);
    setMembers(null);
    try {
      const res = await lookupVoucherRich(trimmed, pickedShop);
      setResult(res);
      setStep("review");
    } catch (err) {
      if (axios.isAxiosError(err) && err.response?.status === 300) {
        setMembers((err.response.data as { members?: SharedMember[] }).members ?? []);
      } else if (axios.isAxiosError(err) && err.response?.status === 404) {
        setLookupError(`No voucher matches "${trimmed}". Check the code and try again.`);
      } else {
        const data = axios.isAxiosError(err)
          ? (err.response?.data as { message?: string } | undefined)
          : undefined;
        setLookupError(data?.message ?? "Unable to retrieve the voucher.");
      }
    } finally {
      setLookupBusy(false);
    }
  };

  const onConfirm = async (choice: RedemptionChoice) => {
    if (!result) return;
    setRedeemBusy(true);
    setRedeemError(null);
    try {
      const done = await redeemVoucher({
        voucher_id: result.voucher.id,
        ...(pickedShop ? { agro_dealer_id: pickedShop } : {}),
        items: choice.items,
        collected_by: choice.collected_by,
        collected_by_farmer_id: choice.collected_by_farmer_id,
        verification_method: choice.verification_method,
        verification_note: choice.verification_note,
        verification_ticket_id: choice.verification_ticket_id,
        verification_score: choice.verification_score,
        verification_finger: choice.verification_finger,
      });
      setHandOver(done);
      setRedeemedAt(done.redeemed_at ?? new Date().toISOString());
      // Stakeholder requirement: receipt names the human who confirmed the
      // redemption. Prefer the server-returned `redeemed_by` (matches what's
      // persisted in audit), fall back to the auth context user.
      setConfirmedBy(
        done.redeemed_by ??
          (user ? { id: user.id, name: user.name, email: user.email } : null),
      );
      setStep("done");
      const n = done.redemptions.length;
      toast.success(
        done.completes_voucher
          ? `Voucher redeemed — ${n} input${n === 1 ? "" : "s"} handed over.`
          : `${n} input${n === 1 ? "" : "s"} handed over — voucher remains open.`,
        { description: `${result.voucher.code} · ${result.farmer?.full_name ?? ""}`.trim() },
      );
      void loadDashboard();
    } catch (err) {
      if (axios.isAxiosError(err)) {
        const data = err.response?.data as
          | { message?: string; errors?: Record<string, string[]> }
          | undefined;
        const first = data?.errors ? Object.values(data.errors)[0]?.[0] : undefined;
        setRedeemError(first ?? data?.message ?? "Unable to redeem this voucher.");
      } else {
        setRedeemError("Unexpected error. Please try again.");
      }
    } finally {
      setRedeemBusy(false);
    }
  };

  // Block the redemption flow when the dealer-role user isn't linked to an
  // AgroDealer. Without this gate the user can scan a voucher and only hit
  // the "no agro-dealer linked" error at confirm-time — wasted effort and a
  // confusing UX.
  const isUnlinked = dashboard?.unlinked === true;

  return (
    <Box sx={{ pb: 4 }}>
      {/* Page header w/ inline stepper */}
      <Stack
        direction={{ xs: "column", md: "row" }}
        alignItems={{ md: "flex-end" }}
        justifyContent="space-between"
        gap={2}
        sx={{ mb: 3 }}
      >
        <Box>
          <Typography
            sx={{
              fontFamily: '"Albert Sans", sans-serif',
              fontSize: { xs: 22, md: 26 },
              fontWeight: 700,
              lineHeight: 1.2,
              color: "text.primary",
            }}
          >
            Redemption Portal
          </Typography>
          <Typography sx={{ fontSize: 13.5, color: "text.secondary", mt: 0.5 }}>
            {dashboard?.dealer
              ? `${dashboard.dealer.shop_name} · ${dashboard.dealer.shop_code} · ${dashboard.dealer.district}`
              : isUnlinked
              ? "Account setup is required before vouchers can be redeemed."
              : "Look up a voucher and confirm the inputs handed over to the farmer."}
          </Typography>
        </Box>
        {!isUnlinked && <FlowStepper current={step} />}
      </Stack>

      {isUnlinked && <UnlinkedDealerScreen onRetry={() => void loadDashboard()} />}

      {picksShop && (
        <ShopPicker
          value={shopId}
          onChange={(id) => {
            setShopId(id);
            reset();
          }}
        />
      )}

      {!isUnlinked && !needsShop && step === "scan" && (
        <ScanScreen
          code={code}
          setCode={setCode}
          onLookup={() => void onLookup()}
          busy={lookupBusy}
          error={lookupError}
          dashboard={dashboard}
        />
      )}

      {!isUnlinked && step === "scan" && members && (
        <Alert severity="info" sx={{ mt: 2 }}>
          <Typography sx={{ fontWeight: 700, mb: 1 }}>
            Two members share this voucher number. Who is collecting?
          </Typography>
          <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
            {members.map((m) => (
              <Button
                key={m.voucher_code}
                variant="outlined"
                disabled={lookupBusy}
                onClick={() => {
                  setCode(m.voucher_code);
                  void onLookup(m.voucher_code);
                }}
              >
                {m.full_name ?? m.voucher_code}
              </Button>
            ))}
          </Stack>
        </Alert>
      )}

      {!isUnlinked && step === "review" && result && (
        <ReviewScreen
          result={result}
          onBack={reset}
          onConfirm={(choice) => void onConfirm(choice)}
          busy={redeemBusy}
          error={redeemError}
        />
      )}

      {!isUnlinked && step === "done" && result && redeemedAt && (
        <DoneScreen
          result={result}
          redeemedAt={redeemedAt}
          dealerName={dashboard?.dealer?.shop_name}
          confirmedBy={confirmedBy}
          handOver={handOver}
          onNext={reset}
        />
      )}
    </Box>
  );
}
