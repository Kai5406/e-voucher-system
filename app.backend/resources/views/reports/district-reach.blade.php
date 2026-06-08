@extends('reports._layout')

@section('title', 'District Reach')
@section('subtitle', 'Programme footprint by district — groups, farmers, vouchers issued and redeemed.')

@section('body')
<div class="headline-block">
  <p class="headline">{{ $headline }}</p>
  @if($subhead)<p class="subhead">{{ $subhead }}</p>@endif
</div>

<table class="kpi-row">
  <tr>
    <td class="kpi-accent" width="25%">
      <p class="kpi-label">Districts</p>
      <p class="kpi-value">{{ number_format($totals['districts']) }}</p>
      <p class="kpi-hint">With at least one group</p>
    </td>
    <td width="25%">
      <p class="kpi-label">Farmers reached</p>
      <p class="kpi-value">{{ number_format($totals['farmers']) }}</p>
      <p class="kpi-hint">Registered beneficiaries</p>
    </td>
    <td width="25%">
      <p class="kpi-label">Vouchers issued</p>
      <p class="kpi-value">{{ number_format($totals['issued']) }}</p>
      <p class="kpi-hint">Allocated to farmers</p>
    </td>
    <td class="kpi-maize" width="25%">
      <p class="kpi-label">Redemption rate</p>
      <p class="kpi-value">{{ $totals['redemption_rate'] }}%</p>
      <p class="kpi-hint">{{ number_format($totals['redeemed']) }} redeemed</p>
    </td>
  </tr>
</table>

<div class="summary-card">
  <h3>Leading districts by farmer reach</h3>
  <table class="summary-table">
    <thead>
      <tr>
        <th width="50%">District</th>
        <th class="num">Farmers</th>
        <th class="num">Issued</th>
        <th class="num">Redeemed</th>
        <th class="num">Rate</th>
      </tr>
    </thead>
    <tbody>
      @foreach($leadingRows as $i => $row)
      <tr>
        <td>
          <span class="rank-pill">{{ $i + 1 }}</span>{{ $row['district'] }}
        </td>
        <td class="num">{{ number_format($row['farmers']) }}</td>
        <td class="num">{{ number_format($row['issued']) }}</td>
        <td class="num">{{ number_format($row['redeemed']) }}</td>
        <td class="num">
          <span class="pill {{ $row['redemption_rate'] >= 70 ? '' : ($row['redemption_rate'] >= 40 ? 'warn' : 'muted') }}">
            {{ $row['redemption_rate'] }}%
          </span>
        </td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>

@if(count($trailingRows) > 0)
<div class="summary-card">
  <h3>Districts needing attention</h3>
  <table class="summary-table">
    <thead>
      <tr>
        <th width="60%">District</th>
        <th class="num">Farmers</th>
        <th class="num">Rate</th>
      </tr>
    </thead>
    <tbody>
      @foreach($trailingRows as $row)
      <tr>
        <td>{{ $row['district'] }}</td>
        <td class="num">{{ number_format($row['farmers']) }}</td>
        <td class="num">
          <span class="pill {{ $row['redemption_rate'] < 25 ? 'err' : 'warn' }}">{{ $row['redemption_rate'] }}%</span>
        </td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>
@endif

<p class="note">
  PDF shows only the leading districts at a glance. For the full district-by-district
  breakdown including all columns, use the CSV export from the Reports page in the app.
</p>
@endsection
