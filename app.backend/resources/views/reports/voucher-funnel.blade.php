@extends('reports._layout')

@section('title', 'Voucher Funnel')
@section('subtitle', 'Registration → Validation → Issuance → Redemption pipeline.')

@section('body')
<div class="headline-block">
  <p class="headline">{{ $headline }}</p>
  @if($subhead)<p class="subhead">{{ $subhead }}</p>@endif
</div>

@if($filters['season_name'] || $filters['package_type'])
<table class="kpi-row">
  <tr>
    @if($filters['season_name'])
    <td>
      <p class="kpi-label">Season filter</p>
      <p class="kpi-value" style="font-size: 14pt;">{{ $filters['season_name'] }}</p>
    </td>
    @endif
    @if($filters['package_type'])
    <td>
      <p class="kpi-label">Package type</p>
      <p class="kpi-value" style="font-size: 14pt;">{{ $filters['package_type'] }}</p>
    </td>
    @endif
  </tr>
</table>
@endif

<div class="summary-card">
  <h3>Pipeline stages</h3>
  @php
    $counts = array_column($stages, 'count');
    $maxCount = ! empty($counts) ? max(max($counts), 1) : 1;
  @endphp
  @foreach($stages as $i => $stage)
    @php $pct = $maxCount > 0 ? round(($stage['count'] / $maxCount) * 100) : 0; @endphp
    <div class="funnel-row">
      <span class="funnel-count">{{ number_format($stage['count']) }}</span>
      <div class="funnel-label">{{ $stage['label'] }}</div>
      <div class="funnel-track">
        <div class="funnel-fill {{ $i >= 2 ? 'warm' : '' }}" style="width: {{ max(2, $pct) }}%;"></div>
      </div>
    </div>
  @endforeach
</div>

@if(count($byType) > 0)
<div class="summary-card">
  <h3>Per package type</h3>
  <table class="summary-table">
    <thead>
      <tr>
        <th width="40%">Type</th>
        <th class="num">Issued</th>
        <th class="num">Redeemed</th>
        <th class="num">Rate</th>
      </tr>
    </thead>
    <tbody>
      @foreach($byType as $row)
      <tr>
        <td><strong>{{ ucfirst(strtolower($row['package_type'])) }}</strong></td>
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
@endif

<p class="note">
  Funnel uses point-in-time counts. Drop-off between stages indicates where to focus
  field effort — large gaps between "Validated" and "Issued" usually mean allocation
  hasn't caught up.
</p>
@endsection
