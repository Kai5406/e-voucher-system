{{--
  The per-FO voucher sheet.

  This is the only document in the programme that carries live voucher numbers
  out of the building, so it is built to be read by somebody who was in none of
  the conversations that produced it:

   - the watermark and the print reference are on every page, because a sheet
     found where it should not be has to name its own print record;
   - the line about what a number does NOT do is above the table, not in a
     footnote, because that is the sentence that stops a number being treated
     as a password at a counter;
   - beneficiaries with no number yet get their own section at the end instead
     of being filtered out, so nobody goes missing quietly.

  Extends the shared report layout for the header strip, page furniture and
  type scale. The sheet-specific rules live in the `styles` section.
--}}
@extends('reports._layout')

@section('eyebrow', 'Voucher sheet')
@section('title', 'Voucher numbers · FO ' . $sheet['fo_code'])
@section('subtitle', $subtitle)
@section('footer_note', 'confidential · ' . $print->reference())

@section('styles')
<style>
  /* Diagonal watermark, repeated down the page. `position: fixed` puts it on
     every page in DomPDF, which is the whole point — a single watermark on
     page one is no control at all once the staple comes out. */
  .watermark {
    position: fixed;
    top: 0; left: 0; right: 0; bottom: 0;
    z-index: -1;
  }
  .watermark div {
    position: absolute;
    left: -10mm;
    width: 200mm;
    text-align: center;
    transform: rotate(-32deg);
    font-size: 30pt;
    font-weight: bold;
    color: #e6eef5;
    letter-spacing: 3pt;
  }

  .sheet-ref {
    border: 0.5pt solid #cbd5e1;
    border-left: 1.2mm solid #006eb6;
    border-radius: 0 1.5mm 1.5mm 0;
    padding: 3.5mm 5mm;
    margin: 0 0 6mm 0;
    font-size: 9pt;
    color: #0f172a;
  }
  .sheet-ref .ref {
    font-size: 13pt;
    font-weight: bold;
    letter-spacing: 1pt;
    color: #006eb6;
  }
  .sheet-ref .who { color: #64748b; }

  .sheet-table {
    width: 100%;
    border-collapse: collapse;
    font-size: 9.5pt;
  }
  .sheet-table th {
    font-size: 7.5pt;
    letter-spacing: 0.8pt;
    text-transform: uppercase;
    color: #64748b;
    font-weight: bold;
    text-align: left;
    padding: 2mm 1.5mm;
    border-bottom: 0.6pt solid #006eb6;
  }
  .sheet-table td {
    padding: 2.2mm 1.5mm;
    border-bottom: 0.4pt solid #e2e8f0;
    vertical-align: top;
  }
  /* Repeat the header on every page. A column of numbers with no heading on
     page four is a column somebody guesses at. */
  .sheet-table thead { display: table-header-group; }
  .sheet-table tr { page-break-inside: avoid; }

  .c-serial { width: 10mm; color: #64748b; font-weight: bold; }
  .c-code {
    width: 32mm;
    font-family: 'Courier New', Courier, monospace;
    font-weight: bold;
    font-size: 10.5pt;
    letter-spacing: 0.3pt;
  }
  .c-nid { width: 24mm; font-family: 'Courier New', Courier, monospace; font-size: 9pt; }
  .c-sex { width: 8mm; color: #64748b; }
  .c-sign { width: 42mm; border-bottom: 0.4pt solid #94a3b8; }
  .tick { color: #006eb6; font-weight: bold; }
  .dash { color: #cbd5e1; }

  .section-head {
    font-size: 9pt;
    letter-spacing: 1.4pt;
    text-transform: uppercase;
    color: #64748b;
    font-weight: bold;
    margin: 8mm 0 3mm 0;
    page-break-after: avoid;
  }
</style>
@endsection

@section('body')

<div class="watermark">
  @foreach (range(0, 6) as $band)
    <div style="top: {{ 18 + $band * 40 }}mm;">{{ $watermark }}</div>
  @endforeach
</div>

{{-- Who printed this, when, and which print it is. The first thing an
     investigator looks for and the first thing on the page. --}}
<div class="sheet-ref">
  <span class="ref">{{ $print->reference() }}</span>
  &nbsp;·&nbsp; Print {{ $print->reprint_number }} of this sheet
  <br>
  <span class="who">
    Printed by {{ $print->printedBy?->name ?? 'system' }}
    on {{ $printedAt->format('d M Y') }} at {{ $printedAt->format('H:i') }}.
    @if ($print->note)
      Reason: {{ $print->note }}
    @endif
  </span>
</div>

<table class="kpi-row">
  <tr>
    <td class="kpi-accent">
      <p class="kpi-label">Voucher numbers</p>
      <p class="kpi-value">{{ number_format($sheet['totals']['lines_numbered']) }}</p>
      <p class="kpi-hint">on this sheet</p>
    </td>
    <td>
      <p class="kpi-label">Beneficiaries</p>
      <p class="kpi-value">{{ number_format($sheet['totals']['lines_total']) }}</p>
      <p class="kpi-hint">on PMU's list for this FO</p>
    </td>
    <td>
      <p class="kpi-label">Already enrolled</p>
      <p class="kpi-value">{{ number_format($sheet['totals']['lines_enrolled']) }}</p>
      <p class="kpi-hint">matched to a registered farmer</p>
    </td>
    <td class="kpi-maize">
      <p class="kpi-label">No number yet</p>
      <p class="kpi-value">{{ number_format($sheet['totals']['lines_unnumbered']) }}</p>
      <p class="kpi-hint">listed at the end of this sheet</p>
    </td>
  </tr>
</table>

{{-- The sentence this whole phase depends on. Above the table, not below it. --}}
<div class="note stop">
  <strong>A voucher number is not a password.</strong>
  It proves the entitlement exists. It does not prove who is collecting it.
  Before anything is handed over, the counter must check {{ $policyLine }}
  and record which it was. Do not read a number out to anybody who cannot
  prove they are the person named beside it.
</div>

<p class="section-head">Voucher numbers</p>

<table class="sheet-table">
  <thead>
    <tr>
      <th class="c-serial">#</th>
      <th>Beneficiary</th>
      <th class="c-sex">Sex</th>
      <th class="c-nid">National ID</th>
      <th class="c-code">Voucher number</th>
      <th class="c-sign">Signature &amp; date collected</th>
    </tr>
  </thead>
  <tbody>
    @foreach ($sheet['rows'] as $row)
      <tr>
        <td class="c-serial">{{ $row['serial'] ?? '—' }}</td>
        <td>
          {{ $row['name'] ?? 'Unnamed' }}
          @if ($row['enrolled'])
            <span class="tick">&#10003;</span>
          @endif
          @if ($row['section'])
            <br><span style="font-size: 8pt; color: #64748b;">{{ $row['section'] }}</span>
          @endif
        </td>
        <td class="c-sex">{{ $row['gender'] ? substr($row['gender'], 0, 1) : '—' }}</td>
        <td class="c-nid">{{ $row['national_id'] ?? '—' }}</td>
        <td class="c-code">{{ $row['voucher_code'] }}</td>
        <td class="c-sign"></td>
      </tr>
    @endforeach
  </tbody>
</table>

<p style="font-size: 8pt; color: #64748b; margin-top: 3mm;">
  &#10003; means this beneficiary is already registered in the system. A tick is
  not an entitlement — a registered beneficiary still has to be validated before
  a voucher is issued.
</p>

@if (count($sheet['unnumbered_rows']) > 0)
  <p class="section-head">On PMU's list, no voucher number yet</p>

  <div class="note">
    @php($missing = count($sheet['unnumbered_rows']))
    {{ $missing === 1 ? 'This beneficiary is' : "These $missing beneficiaries are" }}
    on the official list for this FO but carry no number, so there is nothing to
    hand them. They are printed here rather than left off, so that nobody is
    missed. Generate numbers for this FO and reprint the sheet.
  </div>

  <table class="sheet-table">
    <thead>
      <tr>
        <th class="c-serial">#</th>
        <th>Beneficiary</th>
        <th class="c-sex">Sex</th>
        <th class="c-nid">National ID</th>
        <th class="c-code">Voucher number</th>
      </tr>
    </thead>
    <tbody>
      @foreach ($sheet['unnumbered_rows'] as $row)
        <tr>
          <td class="c-serial">{{ $row['serial'] ?? '—' }}</td>
          <td>{{ $row['name'] ?? 'Unnamed' }}</td>
          <td class="c-sex">{{ $row['gender'] ? substr($row['gender'], 0, 1) : '—' }}</td>
          <td class="c-nid">{{ $row['national_id'] ?? '—' }}</td>
          <td class="c-code dash">not issued</td>
        </tr>
      @endforeach
    </tbody>
  </table>
@endif

@endsection
