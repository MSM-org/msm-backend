<style>
    body { color: #182f43; font: 10pt dejavusans; }
    h1 { font-size: 23pt; margin: 0 0 2mm; }
    h2 { font-size: 13pt; color: #184c68; border-bottom: 0.4mm solid #bad0db; padding-bottom: 1.5mm; margin: 6mm 0 3mm; }
    p { margin: 1.4mm 0; }
    .meta { color: #526579; font-size: 9pt; }
    .gallery { width: 100%; border-collapse: collapse; }
    .gallery td { width: 50%; padding: 3mm 1mm; text-align: center; vertical-align: middle; }
</style>
<h1>Daily Site Report</h1>
<p class="meta">Report #{{ $report->id }} &nbsp; | &nbsp; {{ ucfirst($report->status) }}</p>
@if ($editor)
<p>Revised by {{ $editor->name }} on {{ now()->utc()->format('Y-m-d H:i') }} UTC. The signature and declaration below are from the original submission.</p>
@if ($report->approved_at)
<p>Originally approved by {{ $report->approver?->name }} on {{ $report->approved_at->copy()->utc()->format('Y-m-d H:i') }} UTC.</p>
@endif
@endif
<h2>Technician</h2>
<p><b>Name</b> &nbsp; {{ $report->technician?->name }}</p>
<p><b>Employee ID</b> &nbsp; {{ $report->technician_id }}</p>
<p><b>Report date and time</b> &nbsp; {{ $report->created_at->copy()->utc()->format('Y-m-d H:i').' UTC' }}</p>
<h2>Project</h2>
<p><b>Project name</b> &nbsp; {{ $report->project?->name }}</p>
<p><b>Location</b> &nbsp; {{ $report->project?->location }}</p>
<p><b>Main contractor</b> &nbsp; {{ $report->project?->main_contractor_name }}</p>
<h2>Site representative</h2>
<p><b>Name</b> &nbsp; {{ $report->representative_name }}</p>
<p><b>Position</b> &nbsp; {{ $report->representative_position }}</p>
@if ($report->representative_phone !== null)
<p><b>Phone</b> &nbsp; {{ $report->representative_phone }}</p>
@endif
<p><b>Foreman / site engineer signature</b></p>
<img src="var:{{ $signature['key'] }}" style="width:{{ $signature['width'] }}mm;height:{{ $signature['height'] }}mm">
<h2>Technician declaration</h2>
<p>{{ $report::DECLARATION }}</p>
<p class="meta">Submitted {{ $report->submitted_at->copy()->utc()->format('Y-m-d H:i').' UTC' }}</p>
@if ($photos)
<pagebreak />
<h2>Finished-work photos</h2>
<table class="gallery">
@foreach (array_chunk($photos, 2) as $pair)
    <tr>
    @foreach ($pair as $photo)
        <td><img src="var:{{ $photo['key'] }}" style="width:{{ $photo['width'] }}mm;height:{{ $photo['height'] }}mm"></td>
    @endforeach
    @if (count($pair) === 1)<td></td>@endif
    </tr>
@endforeach
</table>
@endif
