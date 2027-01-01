{{-- The design standards with every shared component, for developers. Local only: see routes/web.php. --}}
@php
    $colors = [
        'Ink and brand' => ['bg-navy' => ['navy', 'Headings, primary button, open menu entry'], 'bg-accent-dark' => ['accent-dark', 'Links, focus, progress'], 'bg-accent' => ['accent', 'Decoration only, too light for text']],
        'Text and lines' => ['bg-empower-text' => ['empower-text', 'Text'], 'bg-empower-subtle' => ['empower-subtle', 'Secondary text, hints'], 'bg-empower-field' => ['empower-field', 'Outline of fields'], 'bg-empower-border' => ['empower-border', 'Lines'], 'bg-page' => ['page', 'Menu, filter bar, dialog footer']],
        'Status, always with a word' => ['bg-success' => ['success', 'Done, active'], 'bg-warning-mark' => ['warning-mark', 'Waiting, needs a look'], 'bg-danger' => ['danger', 'Failed, suspended, required']],
    ];
    $pages = new \Illuminate\Pagination\LengthAwarePaginator(range(1, 25), 1384, 25, 2);
@endphp

<x-layouts::app title="Interface components">
    <x-slot:navigation>
        <x-nav-group heading="Components" :links="['dev.ui' => 'Design standards', 'home' => 'Start page']" current="dev.ui" />
    </x-slot:navigation>

    <x-ui.page-header title="Interface components" :back="route('home')" back-label="Start page" description="Title, one sentence, and at most one primary button. Use these components instead of writing new markup. All content is made up.">
        <x-slot:actions>
            <x-ui.button variant="secondary">Secondary</x-ui.button>
            <x-ui.button x-data x-on:click="$dispatch('open-modal', { name: 'sample-form' })">New person</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Principles</h2>
        <ul class="flex max-w-prose list-disc flex-col gap-1.5 pl-5 text-sm">
            <li><strong class="font-semibold">Records first.</strong> A list page opens with its list. Creating is a button at the top right that opens a dialog.</li>
            <li><strong class="font-semibold">Work before numbers.</strong> Overviews begin with what needs a decision.</li>
            <li><strong class="font-semibold">Lines, not cards.</strong> A panel means one form or one set of facts. Never a panel in a panel.</li>
            <li><strong class="font-semibold">The register line.</strong> A strong navy line begins every list, and nothing else.</li>
        </ul>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Colours</h2>
        <div class="grid gap-6 lg:grid-cols-3">
            @foreach ($colors as $group => $tokens)
                <div class="flex flex-col gap-3">
                    <h3 class="text-xs font-semibold text-empower-subtle">{{ $group }}</h3>
                    @foreach ($tokens as $class => [$name, $use])
                        <div class="flex items-center gap-3 text-sm"><span aria-hidden="true" class="{{ $class }} size-9 shrink-0 rounded-lg border border-empower-border"></span><span><code class="font-medium">{{ $name }}</code><span class="block text-xs text-empower-subtle">{{ $use }}</span></span></div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Text</h2>
        <dl class="grid items-baseline gap-x-8 gap-y-3 text-sm sm:grid-cols-[14rem_1fr]">
            <dt class="text-empower-subtle">Page title, 22px semibold</dt><dd class="text-[1.375rem] leading-tight font-semibold tracking-tight text-navy">Practice overview</dd>
            <dt class="text-empower-subtle">Section and panel, 16px semibold</dt><dd class="text-base font-semibold text-navy">Waiting for an answer</dd>
            <dt class="text-empower-subtle">Text and tables, 14px</dt><dd>Everyone in this practice who has to finish the course.</dd>
            <dt class="text-empower-subtle">Name of a record, 14px medium</dt><dd class="font-medium">HIPAA Privacy Training</dd>
            <dt class="text-empower-subtle">Hints and table heads, 12px</dt><dd class="text-xs text-empower-subtle">It starts as a draft that only admins see.</dd>
        </dl>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Buttons</h2>
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button>Primary</x-ui.button>
            <x-ui.button variant="secondary">Secondary</x-ui.button>
            <x-ui.button variant="ghost">In a table row</x-ui.button>
            <x-ui.button variant="secondary" is-small><x-format-icon :format="App\Modules\Reports\Enums\ExportFormat::Excel" class="text-empower-subtle" />Small, for table tools</x-ui.button>
            <x-ui.button variant="danger" x-data x-on:click="$dispatch('open-modal', { name: 'sample' })">Suspend</x-ui.button>
            <x-ui.button data-loading>Saving</x-ui.button>
            <x-ui.button disabled>Disabled</x-ui.button>
            <span class="flex"><x-ui.icon-button icon="up" label="Move up" disabled /><x-ui.icon-button icon="down" label="Move down" /><x-ui.icon-button icon="edit" label="Edit" /><x-ui.icon-button icon="remove" label="Remove" /><x-ui.icon-button icon="turn-left" label="Turn left" /><x-ui.icon-button icon="turn-right" label="Turn right" /><x-ui.icon-button icon="mirror" label="Mirror" /></span>
        </div>
        <p class="text-sm text-empower-subtle">One primary per view. The label says what happens: "Create course", not "Submit".</p>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Status</h2>
        <div class="flex flex-wrap gap-x-6 gap-y-2">
            <x-ui.badge tone="success">Active</x-ui.badge>
            <x-ui.badge tone="warning">Pending</x-ui.badge>
            <x-ui.badge tone="danger">Suspended</x-ui.badge>
            <x-ui.badge tone="info">In progress</x-ui.badge>
            <x-ui.badge>Draft</x-ui.badge>
            <span class="flex items-center gap-1.5 text-sm"><x-permission-mark :is-allowed="true" /> Allowed</span>
            <span class="flex items-center gap-1.5 text-sm"><x-permission-mark :is-allowed="false" /> Not allowed</span>
            <span class="text-sm"><x-platform-link :href="route('dev.ui')">Page they may open</x-platform-link>, <x-platform-link>page they may not</x-platform-link></span>
        </div>
        <x-ui.progress :progress="new \App\Modules\Learning\Data\Progress(7, 12)" label="Sample progress" class="max-w-xs" />
        <x-ui.progress :progress="new \App\Modules\Learning\Data\Progress(12, 12)" label="Finished sample" class="max-w-xs" />
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Messages</h2>
        <div class="grid gap-3 lg:grid-cols-2">
            <x-ui.alert title="Information">Something to know before going on.</x-ui.alert>
            <x-ui.alert tone="success">The invitation to jane@example.test is on its way.</x-ui.alert>
            <x-ui.alert tone="warning" title="Training is not available right now">What it means and who can help.</x-ui.alert>
            <x-ui.alert tone="danger" title="The file could not be read">What happened and what to do next.</x-ui.alert>
        </div>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Numbers in one line</h2>
        <x-ui.figures>
            <x-ui.stat label="Active people" :value="1384" />
            <x-ui.stat label="Unfinished courses" :value="96" />
            <x-ui.stat label="Finished in the last 30 days" :value="212" />
            <x-ui.stat label="Finished of all courses" value="82%" />
        </x-ui.figures>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Overview of the platform: tiles and charts</h2>
        <p class="max-w-prose text-sm text-empower-subtle">Only for overviews with many records. Blue is enrolled, green is finished, amber is paused, everywhere. Every chart has a legend and its numbers as text. Two different measures never share an axis.</p>
        <div class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-empower-border bg-empower-border lg:grid-cols-4">
            <x-ui.tile label="Active practices" :value="26" icon="companies" />
            <x-ui.tile label="Active people" :value="1384" icon="people" href="#content" />
            <x-ui.tile label="Unfinished courses" :value="96" icon="courses" note="4 paused" />
            <x-ui.tile label="Certificates" :value="4696" icon="certificates" />
        </div>
        <div class="grid gap-6 xl:grid-cols-3">
            <x-ui.card title="Over time" class="xl:col-span-2">
                <x-slot:actions><x-ui.segments label="Show the last" property="sample" :options="['a' => '30 days', 'b' => '12 months']" chosen="b" /></x-slot:actions>
                <x-chart.trend caption="Sample trend" :steps="array_map(fn (string $month): array => ['short' => $month, 'long' => $month.' 2026'], ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug'])" :series="[
                    'Enrolled' => ['values' => [42, 58, 51, 77, 90, 84, 96, 112], 'text' => 'text-accent', 'background' => 'bg-accent'],
                    'Finished' => ['values' => [20, 41, 48, 52, 71, 80, 78, 95], 'text' => 'text-success', 'background' => 'bg-success'],
                ]" />
            </x-ui.card>
            <x-ui.card title="One whole in parts">
                <x-chart.split :parts="[['name' => 'Finished', 'value' => 640, 'background' => 'bg-success'], ['name' => 'Enrolled, not finished', 'value' => 310, 'background' => 'bg-accent', 'ink' => 'text-navy-dark'], ['name' => 'Paused', 'value' => 24, 'background' => 'bg-warning-mark', 'ink' => 'text-navy-dark']]" />
            </x-ui.card>
            <x-ui.card title="Ranked">
                <x-chart.bars :rows="collect([['name' => 'HIPAA Privacy', 'progress' => new \App\Modules\Learning\Data\Progress(210, 320)], ['name' => 'Infection Control', 'progress' => new \App\Modules\Learning\Data\Progress(88, 140)], ['name' => 'OSHA Essentials', 'progress' => new \App\Modules\Learning\Data\Progress(0, 35)]])" done="Finished" open="Not finished" />
            </x-ui.card>
            <x-ui.card title="By state" class="xl:col-span-2">
                <x-chart.states :states="['TX' => ['practices' => 8, 'people' => 212], 'FL' => ['practices' => 5, 'people' => 90], 'NJ' => ['practices' => 3, 'people' => 41], 'CA' => ['practices' => 1, 'people' => 9]]" />
            </x-ui.card>
        </div>
    </section>

    <section class="flex flex-col gap-6">
        <h2 class="text-base font-semibold text-navy">List with filters, sorting and paging</h2>
        <x-ui.toolbar>
            <x-ui.field name="find" label="Search by name or email"><x-ui.input name="find" type="search" /></x-ui.field>
            <x-ui.field name="show" label="Status"><x-ui.select name="show"><option>All</option><option>Active</option><option>Suspended</option></x-ui.select></x-ui.field>
        </x-ui.toolbar>
        <x-ui.table caption="Sample people">
            <x-slot:head><x-ui.th sort="name" :sorting="['name', 'asc']">Name</x-ui.th><x-ui.th sort="role" :sorting="['name', 'asc']">Training role</x-ui.th><x-ui.th>Joined</x-ui.th><x-ui.th class="num">Open courses</x-ui.th><x-ui.th>Status</x-ui.th><x-ui.th><span class="sr-only">Action</span></x-ui.th></x-slot:head>
            @foreach ([['Jane Doe', 'Provider', 'Dec 3, 2026', 2, 'success', 'Active'], ['John Roe', 'Office Manager', 'Nov 18, 2026', 0, 'success', 'Active'], ['Maximiliana Featherstonehaugh-Montgomery', 'NP', 'Oct 7, 2026', 12, 'danger', 'Suspended']] as [$name, $role, $joined, $open, $tone, $status])
                <tr>
                    <td><a href="#content" class="font-medium text-accent-dark hover:underline">{{ $name }}</a><span class="block text-xs text-empower-subtle">{{ Str::slug($name, '.') }}@example.test</span></td>
                    <td>{{ $role }}</td>
                    <td class="whitespace-nowrap">{{ $joined }}</td>
                    <td class="num">{{ $open }}</td>
                    <td><x-ui.badge :$tone>{{ $status }}</x-ui.badge></td>
                    <td class="text-right"><x-ui.button variant="ghost">Edit<span class="sr-only"> {{ $name }}</span></x-ui.button></td>
                </tr>
            @endforeach
        </x-ui.table>
        {{ $pages->links('livewire::tailwind') }}
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Empty list</h2>
        <x-ui.empty-state title="No courses yet">
            A new course starts as a draft. Practices see it once it is published.
            <x-slot:actions><x-ui.button variant="secondary">New course</x-ui.button></x-slot:actions>
        </x-ui.empty-state>
    </section>

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <x-ui.card title="Panel with a form">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field name="full_name" label="Full name" required><x-ui.input name="full_name" placeholder="Jane Doe" /></x-ui.field>
                <x-ui.field name="email" label="Email" hint="We send the invitation here."><x-ui.input name="email" type="email" /></x-ui.field>
                <x-ui.field name="role" label="Role"><x-ui.select name="role"><option>Provider</option><option>Office Manager</option></x-ui.select></x-ui.field>
                <x-ui.field name="locked" label="Practice"><x-ui.input name="locked" value="Riverside Clinic" disabled /></x-ui.field>
                <x-ui.field name="reason" label="Reason" class="sm:col-span-2"><x-ui.textarea name="reason" rows="2" /></x-ui.field>
            </div>
            <x-ui.choice title="People get a certificate when they finish" text="A choice with an explanation." checked />
            <x-rating name="sample_rating" label="Was it easy to understand?" lowest="Hard" highest="Very easy" />
            <div><x-ui.button>Save changes</x-ui.button></div>
        </x-ui.card>

        <x-ui.card title="Panel with facts">
            <x-slot:actions><x-ui.badge tone="success">Active</x-ui.badge></x-slot:actions>
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-empower-subtle">Practice ID</dt><dd class="font-medium">1000001</dd></div>
                <div><dt class="text-empower-subtle">State</dt><dd class="font-medium">Texas</dd></div>
            </dl>
            <div class="divide-y divide-empower-border border-t border-empower-border">
                <x-ui.disclosure title="Where does this come from?"><p>Longer help stays closed until somebody asks for it.</p></x-ui.disclosure>
                <x-ui.disclosure title="Who can change it?"><p>Whoever manages the practice in Empower Marketplace.</p></x-ui.disclosure>
            </div>
        </x-ui.card>
    </div>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">What is wrong with a field</h2>
        <p class="max-w-prose text-sm text-empower-subtle">The message stands under its field and goes away while the person corrects it. The browser checks first (resources/js/form-checks.js); the server checks everything again and writes in the same place. Try it: leave the form empty, or give a last day before the first.</p>
        <x-ui.card title="Assign a course">
            <form class="flex flex-col gap-4" onsubmit="event.preventDefault()">
                <div class="grid items-start gap-4 sm:grid-cols-2">
                    <x-ui.field name="check_name" label="Name" required><x-ui.input name="check_name" maxlength="100" /></x-ui.field>
                    <x-ui.field name="check_email" label="Email" required><x-ui.input name="check_email" type="email" placeholder="name@example.com" /></x-ui.field>
                    <x-ui.field name="check_from" label="First day" hint="Empty: at once"><x-ui.input name="check_from" type="date" /></x-ui.field>
                    <x-ui.field name="check_until" label="Last day" hint="Empty: no end"><x-ui.input name="check_until" type="date" data-not-before="check_from" /></x-ui.field>
                    <x-ui.field name="check_percent" label="Needed to pass (%)"><x-ui.input name="check_percent" type="number" min="1" max="100" /></x-ui.field>
                    <x-ui.field name="check_file" label="File" hint="PDF, up to 2 MB"><x-ui.input name="check_file" type="file" accept=".pdf" data-max-mb="2" /></x-ui.field>
                </div>
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit">Check</x-ui.button>
                    <x-ui.button variant="secondary" onclick="(notice => { notice.querySelector('[data-text]').textContent = 'The LMS cannot be reached. Please check your connection and try again. What you typed is still here.'; notice.showPopover() })(document.getElementById('request-problem'))">Show the notice for a lost connection</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Course picture</h2>
        <div class="flex items-end gap-4"><x-course-picture :course="(new App\Modules\Courses\Models\Course)->forceFill(['title' => 'HIPAA Privacy'])" class="w-64" /><x-course-picture :course="(new App\Modules\Courses\Models\Course)->forceFill(['title' => 'Cybersecurity'])" class="w-32" /><x-course-picture :course="(new App\Modules\Courses\Models\Course)->forceFill(['title' => 'Fire Safety'])" class="w-16" /></div>
        <p class="text-sm text-empower-subtle">Always 16 by 9. Without a picture, a drawing that fits the title takes its place. Pictures are cut in the editor on the page of a course.</p>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Course cards</h2>
        <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(17rem,100%),1fr))] gap-5">
            @foreach ([['HIPAA Privacy', 'active', null], ['Cybersecurity', 'active', 'Finish HIPAA Privacy first.'], ['Fire Safety', 'completed', null]] as $index => [$title, $status, $reason])
                <x-course-card :enrollment="(new App\Modules\Enrollments\Models\Enrollment)->forceFill(['id' => $index + 1, 'status' => $status, 'enrolled_at' => now(), 'completed_at' => $status === 'completed' ? now() : null])->setRelation('course', (new App\Modules\Courses\Models\Course)->forceFill(['title' => $title]))" :progress="new App\Modules\Learning\Data\Progress(1, 3)" :$reason />
            @endforeach
        </ul>
        <p class="text-sm text-empower-subtle">One course of a learner. A click anywhere on the card opens it. A course that is not open yet says why instead.</p>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Certificate cards</h2>
        <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(17rem,100%),1fr))] gap-5">
            @foreach ([['HIPAA Privacy', null], ['Cybersecurity', now()->addYear()], ['Fire Safety', now()->subMonth()]] as $index => [$title, $expiresOn])
                <x-certificate-card :certificate="(new App\Modules\Certificates\Models\Certificate)->forceFill(['id' => $index + 1, 'course_title' => $title, 'company_name' => 'Sample practice', 'number' => 'SAMPLE-'.($index + 1), 'completed_at' => now()->subYear(), 'expires_on' => $expiresOn])" />
            @endforeach
        </ul>
        <p class="text-sm text-empower-subtle">One certificate of a learner. The drawing turns grey when the certificate has ended.</p>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Badge cards</h2>
        <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(17rem,100%),1fr))] gap-5">
            @foreach (App\Modules\Badges\Enums\Badge::cases() as $badge)
                <x-badge-card :$badge :earned-at="$loop->last ? null : now()" />
            @endforeach
        </ul>
        <p class="text-sm text-empower-subtle">In colour with its date once it is earned, grey with what to do for it until then.</p>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Level stars</h2>
        <div class="flex items-end gap-4"><x-level-star number="2" look="reached" class="size-14" /><x-level-star number="3" class="size-14" /><x-level-star number="12" look="ahead" class="size-14" /><x-level-star number="3" class="size-7" /></div>
        <p class="text-sm text-empower-subtle">Reached, now and ahead. The small gold one stands in the header.</p>
    </section>

    <section class="flex flex-col gap-3">
        <h2 class="text-base font-semibold text-navy">Dialogs</h2>
        <div class="flex flex-wrap gap-2">
            <x-ui.button variant="secondary" x-data x-on:click="$dispatch('open-modal', { name: 'sample-form' })">Creating something</x-ui.button>
            <x-ui.button variant="secondary" x-data x-on:click="$dispatch('open-modal', { name: 'sample' })">Asking before an action</x-ui.button>
            <x-ui.button variant="secondary" x-data x-on:click="lmsAsk({ title: 'Archive this course?', text: 'It can no longer be assigned. Training records are kept.', goOn: 'Archive' })">wire:confirm</x-ui.button>
            <x-ui.button variant="secondary" x-data x-on:click="lmsAsk({ title: 'Delete the category Safety?', goOn: 'Delete', isDanger: true })">wire:confirm.danger</x-ui.button>
            <x-ui.button variant="secondary" x-data x-on:click="lmsAsk({ title: 'Add a link', field: 'Address of the page', goOn: 'Add link' })">Asking for a text</x-ui.button>
        </div>
    </section>

    <x-ui.modal name="sample-form" title="New person">
        <x-ui.field name="new_name" label="Name" required><x-ui.input name="new_name" /></x-ui.field>
        <x-ui.field name="new_email" label="Email" hint="They get a personal link." required><x-ui.input name="new_email" type="email" /></x-ui.field>
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'sample-form' })">Cancel</x-ui.button>
            <x-ui.button x-on:click="$dispatch('close-modal', { name: 'sample-form' })">Send invitation</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>

    <x-ui.modal name="sample" title="Suspend this member?">
        They lose access to training. Their records are kept.
        <x-slot:actions>
            <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'sample' })">Cancel</x-ui.button>
            <x-ui.button variant="danger" x-on:click="$dispatch('close-modal', { name: 'sample' })">Suspend</x-ui.button>
        </x-slot:actions>
    </x-ui.modal>
</x-layouts::app>
