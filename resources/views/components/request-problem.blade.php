{{-- Filled by resources/js/request-problems.js when a request fails. --}}
<div id="request-problem" popover="manual" role="alert" wire:ignore class="fixed inset-x-4 top-auto bottom-4 m-0 mx-auto w-auto max-w-xl rounded-xl border border-danger bg-white p-0 text-sm text-empower-text shadow-xl">
    <div class="flex items-start gap-3 px-4 py-3">
        <svg class="mt-0.5 size-4 shrink-0 text-danger" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v5M12 16.500v.01M12 3l9.500 17h-19z" /></svg>
        <p data-text class="grow"></p>
        <button type="button" popovertarget="request-problem" popovertargetaction="hide" class="-my-1 rounded-lg px-2 py-1 font-medium text-accent-dark hover:bg-neutral-soft">Close</button>
    </div>
</div>
