<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $doc->document_type }} {{ $doc->tracking_number }}</title>
<style>
    @page { margin: 34px 46px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 11.5px; color: #1b1340; line-height: 1.55; }
    .center { text-align: center; }
    .small { font-size: 9.5px; color: #555; }
    h1 { font-size: 19px; letter-spacing: 1.5px; margin: 14px 0 4px; text-transform: uppercase; color: #1b1340; }
    h2 { font-size: 13px; margin: 16px 0 6px; text-transform: uppercase; letter-spacing: .8px; color: #3d2470; }
    .rule { border-top: 3px double #3d2470; margin: 8px 0 0; }
    .box { border: 1px solid #d5d3e8; background: #faf9fe; padding: 10px 14px; margin: 12px 0; }
    table.info { border-collapse: collapse; margin: 10px 0; width: 100%; }
    table.info td, table.info th { padding: 4px 7px; border-bottom: 1px solid #e5e5ef; text-align: left; vertical-align: top; }
    table.info th { background: #f3f1fb; font-size: 10px; text-transform: uppercase; color: #3d2470; }
    table.info td.k { width: 34%; color: #555; }
    .num { text-align: right !important; }
    .sign { margin-top: 38px; text-align: right; }
    .sign .line { display: inline-block; min-width: 220px; border-top: 1px solid #000; padding-top: 3px; text-align: center; font-weight: bold; }
    .foot { margin-top: 28px; border-top: 1px solid #ccc; padding-top: 8px; }
    .foot img { float: left; width: 78px; height: 78px; margin-right: 12px; }
    .page-break { page-break-before: always; }
</style>
</head>
<body>
@php
    $bizName   = $raw['business_name'] ?? '—';
    $bizAddr   = $raw['business_address'] ?? '—';
    $bizNature = $raw['business_nature'] ?? '—';
    $dtiSec    = $raw['dti_sec_no'] ?? null;
    $deptLabels = [
        'zoning'      => 'City Zoning / Planning',
        'health'      => 'City Health Office',
        'engineering' => 'City Engineering / Building',
        'bfp'         => 'Bureau of Fire Protection (BFP)',
    ];
    $fees = $doc->fee_breakdown['lines'] ?? [];
@endphp

<!-- PAGE 1: MAYOR'S BUSINESS PERMIT -->
<div class="center">
    <div class="small">Republic of the Philippines · Province of Camarines Sur</div>
    <div><strong>CITY GOVERNMENT OF NAGA</strong></div>
    <div class="small">Business Permits and Licensing Office (BPLO)</div>
    <div class="rule"></div>
    <h1>Mayor's Business Permit</h1>
    <div class="small">{{ $doc->document_type }} · Permit / Tracking No. <strong>{{ $doc->tracking_number }}</strong></div>
</div>

<div class="box">
    <strong>PERMIT GRANTED TO:</strong> <span style="font-size: 14px;">{{ mb_strtoupper($bizName) }}</span><br>
    <strong>Registered Owner:</strong> {{ $name }}<br>
    <strong>Business Address:</strong> {{ $bizAddr }} @if ($barangay), Barangay {{ $barangay }}, City of Naga @endif<br>
    <strong>Line / Nature of Business:</strong> {{ $bizNature }}
    @if ($dtiSec)
        <br><strong>DTI / SEC Reg. No.:</strong> {{ $dtiSec }}
    @endif
</div>

<p>Pursuant to the Revised Revenue Code of the City of Naga, permission is hereby granted to operate the above-named business establishment for the current licensing period, subject to existing zoning, health, building, and fire safety regulations.</p>

<h2>Departmental Clearances</h2>
<table class="info">
    <thead>
        <tr>
            <th>Endorsing Office</th>
            <th>Status</th>
            <th>Cleared By</th>
            <th>Date</th>
        </tr>
    </thead>
    <tbody>
        @foreach($endorsements as $e)
            <tr>
                <td>{{ $deptLabels[$e->department] ?? strtoupper($e->department) }}</td>
                <td><strong>{{ strtoupper($e->status) }}</strong></td>
                <td>{{ $e->reviewer?->name ?? 'Authorized Inspector' }}</td>
                <td>{{ ($e->reviewed_at ?? $doc->released_at ?? $doc->issued_at)?->format('M j, Y') ?? '—' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h2>Tax &amp; Fee Assessment</h2>
<table class="info">
    <tbody>
        @foreach($fees as $line)
            <tr>
                <td class="k">{{ $line['label'] ?? 'Fee' }}</td>
                <td class="num">PHP {{ number_format((float) ($line['amount'] ?? 0), 2) }}</td>
            </tr>
        @endforeach
        <tr>
            <td><strong>Total Paid (OR No. {{ $doc->official_receipt_no ?? 'ONLINE' }})</strong></td>
            <td class="num"><strong>PHP {{ number_format((float) ($doc->amount_paid ?? $doc->fee_total ?? 0), 2) }}</strong></td>
        </tr>
    </tbody>
</table>

<p class="small">Issued on <strong>{{ $issued }}</strong> at City Hall, City of Naga.</p>

<div class="sign">
    <span class="line">City Mayor / BPLO Head</span><br>
    <span class="small">By Authority of the City Mayor</span>
</div>

<div class="foot">
    <img src="{{ $qr }}" alt="">
    <div class="small">
        <strong>Public Inspection QR</strong> · Tracking No. <strong>{{ $doc->tracking_number }}</strong><br>
        Scan this QR code to verify permit authenticity and active status in real time.<br>
        Must be displayed conspicuously inside the business establishment.
    </div>
</div>

<!-- PAGE 2: SANITARY INSPECTION PERMIT -->
<div class="page-break"></div>
<div class="center">
    <div class="small">Republic of the Philippines · City Government of Naga</div>
    <div><strong>CITY HEALTH OFFICE</strong></div>
    <div class="rule"></div>
    <h1>Sanitary Inspection Permit</h1>
    <div class="small">Issued concurrently with Mayor's Business Permit {{ $doc->tracking_number }}</div>
</div>

<div class="box">
    <strong>Establishment:</strong> {{ mb_strtoupper($bizName) }}<br>
    <strong>Owner / Operator:</strong> {{ $name }}<br>
    <strong>Location:</strong> {{ $bizAddr }} @if ($barangay), Barangay {{ $barangay }}, City of Naga @endif<br>
    <strong>Nature of Business:</strong> {{ $bizNature }}
</div>

<p>This certifies that the above-described establishment has passed the sanitation and public health standards of the City Health Office and is cleared for operation upon payment of the required sanitary inspection fee under Official Receipt No. <strong>{{ $doc->official_receipt_no ?? 'ONLINE' }}</strong>.</p>

@php $health = $endorsements->firstWhere('department', 'health'); @endphp
<table class="info">
    <tr><td class="k">City Health Endorsement</td><td><strong>{{ strtoupper($health?->status ?? 'CLEARED') }}</strong></td></tr>
    <tr><td class="k">Inspecting Officer</td><td>{{ $health?->reviewer?->name ?? 'City Health Inspector' }}</td></tr>
    <tr><td class="k">Date Issued</td><td>{{ $issued }}</td></tr>
</table>

<div class="sign">
    <span class="line">City Health Officer</span><br>
    <span class="small">City Health Office, City of Naga</span>
</div>

<div class="foot">
    <img src="{{ $qr }}" alt="">
    <div class="small">
        <strong>Public Inspection QR</strong> · Permit No. <strong>{{ $doc->tracking_number }}</strong><br>
        Valid while the linked Mayor's Business Permit remains active and unrevoked.
    </div>
</div>
</body>
</html>
