@extends('reports._layout')

@section('title', 'Dealer Scorecard')
@section('subtitle', 'Ranked redemption volume per accredited agro-dealer.')

@section('body')
<div class="headline-block">
  <p class="headline">{{ $headline }}</p>
  @if($subhead)<p class="subhead">{{ $subhead }}</p>@endif
</div>

<table class="kpi-row">
  <tr>
    <td class="kpi-accent" width="33%">
      <p class="kpi-label">Total redemptions</p>
      <p class="kpi-value">{{ number_format($totals['redemptions']) }}</p>
      <p class="kpi-hint">Across all dealers</p>
    </td>
    <td width="33%">
      <p class="kpi-label">Active dealers</p>
      <p class="kpi-value">{{ number_format($activeDealers) }}</p>
      <p class="kpi-hint">Of {{ number_format($totals['dealers']) }} accredited</p>
    </td>
    <td class="kpi-maize" width="34%">
      <p class="kpi-label">Avg / dealer</p>
      <p class="kpi-value">{{ $activeDealers > 0 ? number_format($totals['redemptions'] / $activeDealers, 1) : '—' }}</p>
      <p class="kpi-hint">Among active dealers</p>
    </td>
  </tr>
</table>

<div class="summary-card">
  <h3>Top 8 dealers by redemptions</h3>
  <table class="summary-table">
    <thead>
      <tr>
        <th width="50%">Dealer</th>
        <th>District</th>
        <th class="num">Redemptions</th>
        <th class="num">Last redemption</th>
      </tr>
    </thead>
    <tbody>
      @foreach($topRows as $i => $row)
      <tr>
        <td>
          <span class="rank-pill">{{ $i + 1 }}</span><strong>{{ $row['shop_name'] }}</strong>
          <div style="font-size: 8pt; color: #64748b; margin-top: 0.5mm; margin-left: 7.5mm;">
            {{ $row['shop_code'] }}
          </div>
        </td>
        <td>{{ $row['district'] }}</td>
        <td class="num"><strong>{{ number_format($row['redemptions']) }}</strong></td>
        <td class="num" style="font-size: 9pt; color: #64748b;">
          {{ $row['last_redemption'] ? \Carbon\Carbon::parse($row['last_redemption'])->format('d M Y') : '—' }}
        </td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>

@if(count($inactiveDealers) > 0)
<div class="summary-card">
  <h3>Inactive accredited dealers ({{ count($inactiveDealers) }})</h3>
  <table class="summary-table">
    <thead>
      <tr>
        <th width="60%">Dealer</th>
        <th>District</th>
        <th>Status</th>
      </tr>
    </thead>
    <tbody>
      @foreach($inactiveDealers as $row)
      <tr>
        <td>{{ $row['shop_name'] }} <span style="color:#64748b; font-size: 8.5pt;">· {{ $row['shop_code'] }}</span></td>
        <td>{{ $row['district'] }}</td>
        <td><span class="pill muted">No redemptions</span></td>
      </tr>
      @endforeach
    </tbody>
  </table>
</div>
@endif

<p class="note">
  Concentration risk: top 3 dealers account for
  {{ $totals['redemptions'] > 0 ? round((collect($topRows)->take(3)->sum('redemptions') / $totals['redemptions']) * 100) : 0 }}%
  of all redemptions. Consider follow-up with inactive accredited dealers.
</p>
@endsection
