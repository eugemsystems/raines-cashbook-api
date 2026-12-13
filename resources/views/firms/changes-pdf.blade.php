<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<style>
  body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #111827; }
  h1 { font-size: 16px; margin: 0 0 2px; }
  .muted { color: #6b7280; }
  table { width: 100%; border-collapse: collapse; margin-top: 12px; }
  th { text-align: left; background: #f3f4f6; padding: 5px 6px; font-size: 9px; border-bottom: 1px solid #d1d5db; }
  td { padding: 5px 6px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
  .ch { margin: 0; padding: 0; list-style: none; }
  .old { color: #b91c1c; text-decoration: line-through; }
  .new { color: #047857; }
  .undone { color: #6b7280; font-style: italic; }
</style>
</head>
<body>
  <h1>Changes made by your accounting firm</h1>
  <div class="muted">{{ $business->name }} · made {{ $made->format('j M Y, H:i') }} ({{ $tz }}) · {{ $rows->count() }} {{ $rows->count() === 1 ? 'change' : 'changes' }}@if(!empty($filters['from'])) · from {{ $filters['from'] }}@endif @if(!empty($filters['to'])) · to {{ $filters['to'] }}@endif</div>
  <div class="muted">Taken from Cashbook's tamper-evident history: every change is chained to the one before it and cannot be edited or deleted.</div>
  <table>
    <thead><tr><th style="width:13%">When</th><th style="width:15%">Who</th><th style="width:8%">What</th><th style="width:14%">Cashbook / entry</th><th>Before → after</th></tr></thead>
    <tbody>
    @forelse($rows as $r)
      <tr>
        <td>{{ \Illuminate\Support\Carbon::parse($r['at'])->setTimezone($tz)->format('j M Y, H:i') }}</td>
        <td>{{ $r['who']['name'] }}<br><span class="muted">{{ $r['firm'] }}</span></td>
        <td>{{ $r['action_label'] }}@if($r['undone'])<br><span class="undone">undone by owner</span>@endif</td>
        <td>{{ $r['book'] }}@if($r['summary'] !== '')<br><span class="muted">"{{ $r['summary'] }}"</span>@endif</td>
        <td>
          <ul class="ch">
          @foreach($r['changes'] as $c)
            <li><b>{{ $c['label'] }}:</b>
              @if($c['before'] !== null)<span class="old">{{ $c['before'] }}</span>@endif
              @if($c['before'] !== null && $c['after'] !== null) → @endif
              @if($c['after'] !== null)<span class="new">{{ $c['after'] }}</span>@endif
            </li>
          @endforeach
          </ul>
        </td>
      </tr>
    @empty
      <tr><td colspan="5" class="muted">No changes by an accounting firm.</td></tr>
    @endforelse
    </tbody>
  </table>
</body>
</html>
