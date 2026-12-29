<x-layouts::guest title="Check a certificate">
    <x-ui.card>
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">Check a certificate</h1>

        @if ($certificate !== null)
            @if ($certificate->isExpired())
                <x-ui.alert tone="warning" title="This certificate has expired">Empower LMS issued it on {{ $certificate->issued_at->local()->format('F j, Y') }}. It was valid until {{ $certificate->expires_on->format('F j, Y') }}.</x-ui.alert>
            @else
                <x-ui.alert tone="success" title="This certificate is valid">Empower LMS issued it on {{ $certificate->issued_at->local()->format('F j, Y') }}.{{ $certificate->expires_on === null ? '' : ' It is valid until '.$certificate->expires_on->format('F j, Y').'.' }}</x-ui.alert>
            @endif
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                @foreach (['Name' => $certificate->learner_name, 'Course' => $certificate->course_title, 'Practice' => $certificate->company_name, 'Finished on' => $certificate->completed_at->local()->format('F j, Y'), 'Number' => $certificate->number] as $label => $value)
                    <div class="min-w-0"><dt class="text-empower-subtle">{{ $label }}</dt><dd class="font-medium break-words">{{ $value }}</dd></div>
                @endforeach
            </dl>
        @elseif ($typed !== '')
            <x-ui.alert tone="danger" title="No certificate found">There is no certificate with this number. Check that you typed it as it is printed.</x-ui.alert>
        @endif

        <form method="GET" action="{{ route('certificate.verify') }}" class="flex flex-col gap-4">
            <x-ui.field name="number" label="Certificate number" hint="For example EMP-7KQ4M-9XT2B" required><x-ui.input name="number" :value="$certificate === null ? $typed : ''" maxlength="40" autocomplete="off" /></x-ui.field>
            <div><x-ui.button type="submit">Check</x-ui.button></div>
        </form>
    </x-ui.card>
</x-layouts::guest>
