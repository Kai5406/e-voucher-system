@extends('reports._layout')

@section('title', 'Validation Pipeline')
@section('subtitle', 'Community-validation status of registered farmers, per district.')

@section('body')
<div class="headline-block">
  <p class="headline">{{ $headline }}</p>
  @if($subhead)<p class="subhead">{{ $subhead }}</p>@endif
</div>

<table class="kpi-row">
  <tr>
    <td class="kpi-validated" width="25%">
      <p class="kpi-label">Validated</p>
      <p class="kpi-value">{{ number_format($totals['validated']) }}</p>
      <p class="kpi-hint">{{ $totals['total'] > 0 ? round(($totals['validated'] / $totals['total']) * 100) : 0 }}% of pipeline</p>
    </td>
    <td class="kpi-pending" width="25%">
      <p class="kpi-label">Pending</p>
      <p class="kpi-value">{{ number_format($totals['pending']) }}</p>
      <p class="kpi-hint">Awaiting community validation</p>
    </td>
    <td width="25%">
      <p class="kpi-label">Rejected</p>
      <p class="kpi-value" style="color: #9b1c1c;">{{ number_format($totals['rejected']) }}</p>
      <p class="kpi-hint">Failed validation</p>
    </td>
    <td width="25%">
      <p class="kpi-label">Deregistered</p>
      <p class="kpi-value" style="color: #64748b;">{{ number_format($totals['deregistered']) }}</p>
      <p class="kpi-hint">Withdrawn from programme</p>
    </td>
  </tr>
</table>

<div class="summary-card">
  <h3>Districts with the heaviest backlog</h3>
  <table class="summary-table">
    <thead>
      <tr>
        <th width="35%">District</th>
        <th class="num">Pending</th>
        <th class="num">Validated</th>
        <th class="num">Rejected</th>
        <th class="num">Total</th>
      </tr>
    </thead>
    <tbody>
      @foreach($backlogRows as $i => $row)
      <tr>
        <td>
          <span class="rank-pill">{{ $i + 1 }}</span>{{ $row['district'] }}
        </td>
        <td class="num">
          <span class="pill pending">{{ number_format($row['pending']) }}</span>
        </td>
        <td class="num" style="color: #2e7d32;">{{ number_format($row['validated']) }}</td>
        <td class="num" style="color: #9b1c1c;">{{ number_format($row['rejected']) }}</td>
        <td class="num"><strong>{{ number_format($row['total']) }}</strong></td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>

<p class="note">
  Pending counts represent farmers awaiting community-validation visits. Districts at
  the top of this list should be prioritised for the next round of field validation.
</p>
@endsection
