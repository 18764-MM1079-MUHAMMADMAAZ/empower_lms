{{-- Instead of the browser's own confirm() and prompt(). Filled and opened by resources/js/ask.js. --}}
<x-ui.modal name="ask" title="" wire:ignore>
    <p data-text class="empty:hidden"></p>
    <form id="ask-form" method="dialog" novalidate data-answer hidden>
        <x-ui.field name="ask-answer" label="Answer" required><x-ui.input name="ask-answer" maxlength="2000" autocomplete="off" /></x-ui.field>
    </form>
    <x-slot:actions>
        <x-ui.button variant="secondary" data-dismiss>Cancel</x-ui.button>
        <x-ui.button data-go-on>Go on</x-ui.button>
        <x-ui.button variant="danger" data-go-on-danger>Go on</x-ui.button>
    </x-slot:actions>
</x-ui.modal>
