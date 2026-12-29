{{-- Design v1. Certificates already issued with it must always look the same: make a v2 instead of changing it.
     The line about the end was added later: no certificate from before has an end. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Certificate {{ $certificate->number }}</title>
    <style>
        @page { margin: 0; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #173a59; text-align: center; }
        .frame { position: absolute; top: 28px; right: 28px; bottom: 28px; left: 28px; border: 3px solid #0e3a61; }
        .inner { position: absolute; top: 39px; right: 39px; bottom: 39px; left: 39px; border: 1px solid #0b9ed0; }
        .text { position: absolute; top: 95px; right: 100px; left: 100px; }
        .brand { font-size: 20px; font-weight: bold; letter-spacing: 6px; color: #0b9ed0; }
        h1 { margin: 26px 0 0; font-size: 38px; color: #0e3a61; }
        p { margin: 0; font-size: 15px; }
        .lead { margin-top: 30px; }
        .name { margin: 12px auto 0; padding-bottom: 8px; width: 560px; border-bottom: 1px solid #7b93a6; font-size: 30px; font-weight: bold; }
        .course { margin-top: 12px; font-size: 23px; font-weight: bold; color: #0e3a61; }
        .foot { position: absolute; right: 80px; bottom: 70px; left: 80px; font-size: 11px; color: #4d667a; }
        .foot table { width: 100%; }
        .foot td { width: 50%; vertical-align: bottom; }
    </style>
</head>
<body>
    <div class="frame"></div>
    <div class="inner"></div>
    <div class="text">
        <p class="brand">EMPOWER</p>
        <h1>Certificate of Completion</h1>
        <p class="lead">This certifies that</p>
        <p class="name">{{ Str::limit($certificate->learner_name, 70) }}</p>
        <p class="lead">has completed the course</p>
        <p class="course">{{ Str::limit($certificate->course_title, 130) }}</p>
        <p class="lead">for {{ Str::limit($certificate->company_name, 90) }}<br>on {{ $certificate->completed_at->local()->format('F j, Y') }}@if ($certificate->expires_on !== null)<br>Valid until {{ $certificate->expires_on->format('F j, Y') }}@endif</p>
    </div>
    <div class="foot"><table><tr>
        <td style="text-align: left">Certificate number<br><strong style="font-size: 13px">{{ $certificate->number }}</strong></td>
        <td style="text-align: right">Check this certificate at<br>{{ route('certificate.verify', $certificate->number) }}</td>
    </tr></table></div>
</body>
</html>
