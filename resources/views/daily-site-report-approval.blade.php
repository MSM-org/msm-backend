<h1 style="color:#182f43;font-size:23pt">Daily Site Report</h1>
<p style="color:#526579">Report #{{ $report->id }} &nbsp; | &nbsp; Approved</p>
<h2 style="color:#184c68;border-bottom:0.4mm solid #bad0db">Approval</h2>
<p><b>Approved by</b> &nbsp; {{ $report->approver->name }}</p>
<p><b>Approved at</b> &nbsp; {{ $report->approved_at->copy()->utc()->format('Y-m-d H:i').' UTC' }}</p>
