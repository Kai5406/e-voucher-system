{{--
  Shared PDF layout for report exports. Brand-aligned: UNDP blue (#006eb6)
  primary, maize accent (#f9a825), strong typographic hierarchy.
  DomPDF doesn't reliably load Google Fonts so we lean on Helvetica with
  heavy size/weight/letter-spacing contrast to convey the brand feel.

  Sections:
    @yield('title')     - small page name (used in the breadcrumb-ish strip)
    @yield('headline')  - editorial sentence answering the report's question
    @yield('body')      - KPI cards, summary lists, etc.
--}}
@php
    // The office's brand: its colour, name line and the donor's logo inline
    // (the PDF renderer cannot fetch a URL). SAPP II alone with no office.
    $brandService = app(\App\Services\BrandService::class);
    $officeBrand = $brandService->current() + [
        'logo_data_uri' => $brandService->logoDataUri(\App\Support\Tenancy\Tenancy::tenant()),
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>@yield('title') · SAPP II e-Voucher · {{ $officeBrand['donor_name'] }}</title>
<style>
  @page { margin: 28mm 18mm 22mm 18mm; }
  body {
    font-family: Helvetica, Arial, sans-serif;
    color: #0f172a;
    font-size: 11pt;
    line-height: 1.45;
    margin: 0;
  }

  /* ── Header strip (fixed on every page) ────────────────────────── */
  .pdf-header {
    position: fixed;
    top: -22mm;
    left: -18mm; right: -18mm;
    height: 18mm;
    padding: 6mm 18mm 0 18mm;
    background: {{ $officeBrand['primary_color'] }};
    color: #fff;
  }
  /* The donor's logo, on white so any logo reads on the office colour. */
  .pdf-header .donor {
    position: absolute;
    top: 3.5mm;
    right: 72mm;
    height: 11mm;
    padding: 0.8mm;
    background: #fff;
    border-radius: 2pt;
  }
  .pdf-header .brand {
    font-size: 9pt;
    letter-spacing: 1.6pt;
    text-transform: uppercase;
    font-weight: bold;
  }
  .pdf-header .programme {
    font-size: 13pt;
    font-weight: bold;
    margin-top: 1mm;
  }
  .pdf-header .meta {
    position: absolute;
    top: 6mm;
    right: 18mm;
    text-align: right;
    font-size: 8.5pt;
    color: rgba(255,255,255,0.85);
  }

  /* ── Footer strip ──────────────────────────────────────────────── */
  .pdf-footer {
    position: fixed;
    bottom: -16mm;
    left: -18mm; right: -18mm;
    height: 12mm;
    padding: 4mm 18mm 0 18mm;
    border-top: 0.5pt solid #cbd5e1;
    font-size: 8pt;
    color: #64748b;
  }
  .pdf-footer .left { float: left; }
  .pdf-footer .right { float: right; }
  /* DomPDF resolves `counter(page)` per page but returns 0 for
     `counter(pages)`, so the total cannot come from CSS. A caller that wants
     "of N" renders twice and passes the count in as `$pageTotal`; the sheet
     does, because a page missing from a list of voucher numbers has to be
     noticeable. Everything else prints an honest "Page 3". */
  .pdf-footer .pager:after {
    content: "Page " counter(page){!! isset($pageTotal) ? ' " of '.(int) $pageTotal.'"' : '' !!};
  }

  /* ── Section + typography ──────────────────────────────────────── */
  .eyebrow {
    font-size: 8pt;
    letter-spacing: 1.4pt;
    text-transform: uppercase;
    color: #64748b;
    font-weight: bold;
    margin: 0 0 3mm 0;
  }
  .page-title {
    font-size: 22pt;
    font-weight: bold;
    color: #0f172a;
    margin: 0 0 1mm 0;
    line-height: 1.1;
    letter-spacing: -0.3pt;
  }
  .page-subtitle {
    font-size: 10pt;
    color: #64748b;
    margin: 0 0 8mm 0;
  }

  .headline-block {
    border-left: 1.2mm solid #006eb6;
    padding: 3mm 0 3mm 6mm;
    margin: 0 0 8mm 0;
  }
  .headline {
    font-size: 14pt;
    font-weight: bold;
    color: #0f172a;
    line-height: 1.3;
    margin: 0;
  }
  .subhead {
    font-size: 9.5pt;
    color: #64748b;
    margin: 2mm 0 0 0;
  }

  /* ── KPI cards row ─────────────────────────────────────────────── */
  .kpi-row { width: 100%; border-collapse: separate; border-spacing: 3mm 0; margin: 0 -3mm 8mm -3mm; }
  .kpi-row td {
    background: #f1f5f9;
    border: 0.5pt solid #cbd5e1;
    border-radius: 1.5mm;
    padding: 4mm 4mm;
    vertical-align: top;
  }
  .kpi-label {
    font-size: 7.5pt;
    letter-spacing: 1pt;
    text-transform: uppercase;
    color: #64748b;
    font-weight: bold;
    margin: 0;
  }
  .kpi-value {
    font-size: 22pt;
    font-weight: bold;
    color: #0f172a;
    margin: 1.5mm 0 0 0;
    line-height: 1;
  }
  .kpi-hint {
    font-size: 8pt;
    color: #64748b;
    margin: 1.5mm 0 0 0;
  }
  .kpi-accent .kpi-value { color: #006eb6; }
  .kpi-maize .kpi-value { color: #b67900; }
  /* Status colours (PMU, November 2026): pending blue, validated green. */
  .kpi-pending .kpi-value { color: #0277bd; }
  .kpi-validated .kpi-value { color: #2e7d32; }

  /* ── Summary list ──────────────────────────────────────────────── */
  .summary-card {
    border: 0.5pt solid #cbd5e1;
    border-radius: 1.5mm;
    padding: 5mm 6mm;
    margin-bottom: 5mm;
  }
  .summary-card h3 {
    font-size: 9pt;
    letter-spacing: 1.4pt;
    text-transform: uppercase;
    color: #64748b;
    margin: 0 0 3mm 0;
    font-weight: bold;
  }
  .summary-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 10pt;
  }
  .summary-table th, .summary-table td {
    padding: 2.5mm 0;
    border-bottom: 0.4pt solid #e2e8f0;
    text-align: left;
  }
  .summary-table th {
    font-size: 7.5pt;
    letter-spacing: 1pt;
    text-transform: uppercase;
    color: #64748b;
    font-weight: bold;
    border-bottom: 0.6pt solid #cbd5e1;
  }
  .summary-table tr:last-child td { border-bottom: 0; }
  .summary-table .num { text-align: right; font-variant-numeric: tabular-nums; }
  .rank-pill {
    display: inline-block;
    width: 5mm; height: 5mm; line-height: 5mm;
    text-align: center;
    background: #e2e8f0;
    color: #006eb6;
    border-radius: 50%;
    font-size: 8pt;
    font-weight: bold;
    margin-right: 2.5mm;
  }
  .pill {
    display: inline-block;
    padding: 0.7mm 2.2mm;
    font-size: 7.5pt;
    font-weight: bold;
    letter-spacing: 0.4pt;
    border-radius: 1mm;
    background: #e2e8f0;
    color: #006eb6;
  }
  .pill.warn { background: #fff5d6; color: #8d6e00; }
  .pill.err  { background: #fde0e0; color: #9b1c1c; }
  .pill.muted { background: #e2e8f0; color: #64748b; }
  .pill.pending { background: #e1f5fe; color: #01579b; }

  /* ── Funnel bar ─────────────────────────────────────────────────── */
  .funnel-row {
    margin: 3mm 0;
  }
  .funnel-label {
    font-size: 10pt;
    font-weight: bold;
    color: #0f172a;
    margin-bottom: 1mm;
  }
  .funnel-count {
    float: right;
    font-size: 10pt;
    color: #0f172a;
    font-weight: bold;
  }
  .funnel-track {
    width: 100%;
    height: 3.5mm;
    background: #e2e8f0;
    border-radius: 1.5mm;
    overflow: hidden;
  }
  .funnel-fill {
    height: 100%;
    background: #006eb6;
  }
  .funnel-fill.warm { background: #f9a825; }

  .note {
    background: #fff5d6;
    border-left: 1mm solid #f9a825;
    padding: 3mm 4mm;
    font-size: 9pt;
    color: #5a4400;
    margin-top: 6mm;
    border-radius: 0 1.5mm 1.5mm 0;
  }
  .note.stop {
    background: #fde0e0;
    border-left-color: #9b1c1c;
    color: #7a1616;
  }
</style>
{{-- Pages that are not reports (the voucher sheet) add their own rules here
     rather than duplicating this whole stylesheet. --}}
@yield('styles')
</head>
<body>

<div class="pdf-header">
  <div class="brand">{{ $officeBrand['programme_line'] }}</div>
  <div class="programme">{{ $officeBrand['donor_name'] }} e-Voucher Programme</div>
  @if ($officeBrand['logo_data_uri'])
    <img class="donor" src="{{ $officeBrand['logo_data_uri'] }}" alt="{{ $officeBrand['donor_name'] }}">
  @endif
  <div class="meta">
    Generated {{ $meta['generated_at'] }}<br>
    By {{ $meta['generated_by'] }}
  </div>
</div>

<div class="pdf-footer">
  <span class="left">SAPP II e-Voucher · {{ $officeBrand['donor_name'] }} · @yield('title') · @yield('footer_note', 'confidential')</span>
  {{-- Page numbers come from CSS counters, which DomPDF supports. The
       <span class="pageNumber"> trick does not work here - that is
       wkhtmltopdf/Puppeteer syntax, and it silently printed "Page  of ". --}}
  <span class="right pager"></span>
</div>

<p class="eyebrow">@yield('eyebrow', 'Report')</p>
<h1 class="page-title">@yield('title')</h1>
<p class="page-subtitle">@yield('subtitle')</p>

@yield('body')

</body>
</html>
