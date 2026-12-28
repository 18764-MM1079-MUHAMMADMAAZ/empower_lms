@props(['model', 'label'])

{{-- A small editor: the browser does the formatting, and the server cleans the result when it is
     saved. Livewire leaves the editing area alone; its content goes back through x-model. --}}
<div wire:ignore x-data="{
        value: $wire.entangle(@js($model)),
        run(command, argument = null) { this.$refs.area.focus(); document.execCommand(command, false, argument); this.value = this.$refs.area.innerHTML },
        link() {
            const url = prompt('Address of the page (https://...)');
            if (url) { this.run('createLink', /^(https?:|mailto:)/i.test(url) ? url : 'https://' + url) }
        },
        paste(event) { document.execCommand('insertText', false, event.clipboardData.getData('text/plain')) },
    }" x-init="$refs.area.innerHTML = value ?? ''; document.execCommand('defaultParagraphSeparator', false, 'p')" class="overflow-hidden rounded-lg border border-empower-field bg-white">
    <div class="flex flex-wrap gap-1 border-b border-empower-border bg-page p-1" role="toolbar" aria-label="Formatting">
        @foreach ([['Bold', "run('bold')"], ['Italic', "run('italic')"], ['Heading', "run('formatBlock', 'h2')"], ['Subheading', "run('formatBlock', 'h3')"], ['Normal text', "run('formatBlock', 'p')"], ['List', "run('insertUnorderedList')"], ['Numbered list', "run('insertOrderedList')"], ['Link', 'link()'], ['Remove link', "run('unlink')"]] as [$name, $action])
            <button type="button" x-on:mousedown.prevent x-on:click="{{ $action }}" class="rounded-md px-2.5 py-1.5 text-xs font-semibold text-navy hover:bg-neutral-soft">{{ $name }}</button>
        @endforeach
    </div>
    <div x-ref="area" contenteditable="true" role="textbox" aria-multiline="true" aria-label="{{ $label }}" x-on:input="value = $el.innerHTML" x-on:paste.prevent="paste($event)" class="lesson-text min-h-48 px-3 py-2"></div>
</div>
