{{-- Every shared component on one page, for developers. Local only: see routes/web.php. --}}
<x-layouts::app title="Interface components">
    <x-slot:navigation>
        <x-ui.nav-link :href="route('dev.ui')" active>Components</x-ui.nav-link>
        <x-ui.nav-link :href="route('home')">Start page</x-ui.nav-link>
    </x-slot:navigation>

    <x-ui.page-header title="Interface components" description="Sample content. Use these instead of writing new markup.">
        <x-slot:actions>
            <x-ui.button variant="secondary">Secondary</x-ui.button>
            <x-ui.button>Primary</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <x-ui.card title="Buttons, badges and alerts">
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button>Primary</x-ui.button>
            <x-ui.button variant="secondary">Secondary</x-ui.button>
            <x-ui.button variant="ghost">Ghost</x-ui.button>
            <x-ui.button variant="danger" x-data x-on:click="$dispatch('open-modal', { name: 'sample' })">Open dialog</x-ui.button>
            <x-ui.button data-loading>Saving</x-ui.button>
            <x-ui.button disabled>Disabled</x-ui.button>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.badge tone="success">Active</x-ui.badge>
            <x-ui.badge tone="warning">Pending</x-ui.badge>
            <x-ui.badge tone="danger">Suspended</x-ui.badge>
            <x-ui.badge tone="info">Global</x-ui.badge>
            <x-ui.badge>Draft</x-ui.badge>
        </div>
        <x-ui.alert title="Information">Neutral information for the user.</x-ui.alert>
        <x-ui.alert tone="danger" title="Something went wrong">What happened and what to do next.</x-ui.alert>
    </x-ui.card>

    <x-ui.card title="Form">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field name="full_name" label="Full name" required><x-ui.input name="full_name" placeholder="Jane Doe" /></x-ui.field>
            <x-ui.field name="email" label="Email" hint="We send the invitation here."><x-ui.input name="email" type="email" /></x-ui.field>
            <x-ui.field name="role" label="Role"><x-ui.select name="role"><option>Provider</option><option>Office Manager</option></x-ui.select></x-ui.field>
            <x-ui.field name="reason" label="Reason"><x-ui.textarea name="reason" rows="2" /></x-ui.field>
        </div>
    </x-ui.card>

    <x-ui.table caption="Sample people">
        <x-slot:head><th scope="col">Name</th><th scope="col">Role</th><th scope="col">Status</th></x-slot:head>
        <tr><td>Jane Doe</td><td>Provider</td><td><x-ui.badge tone="success">Active</x-ui.badge></td></tr>
        <tr><td>John Roe</td><td>Office Manager</td><td><x-ui.badge tone="warning">Pending</x-ui.badge></td></tr>
    </x-ui.table>

    <x-ui.empty-state title="No courses yet">Courses appear here once they are assigned.</x-ui.empty-state>

    <x-ui.modal name="sample" title="Suspend this member?">
        They lose access to training. Their records are kept.
        <x-slot:actions><x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'sample' })">Cancel</x-ui.button></x-slot:actions>
    </x-ui.modal>
</x-layouts::app>
