<?php

use App\Modules\Integrations\Moodle\Actions\ManageExportFile;
use App\Modules\Integrations\Moodle\Actions\RunImport;
use App\Modules\Integrations\Moodle\Actions\StartImport;
use App\Modules\Integrations\Moodle\Enums\ImportSource;
use App\Modules\Integrations\Moodle\Models\MoodleExportFile;
use App\Modules\Integrations\Moodle\Models\MoodleImport;
use App\Modules\Integrations\Moodle\Services\ImportProgress;
use App\Modules\Integrations\Moodle\Services\MoodleCheck;
use App\Modules\Roles\Enums\PlatformPermission;
use App\Modules\Roles\Services\PlatformAccess;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

new #[Layout('layouts::portal'), Title('Data import')] class extends Component
{
    use WithFileUploads, WithPagination;

    public string $source = 'connection';

    /** @var TemporaryUploadedFile|null */
    public $exportFile = null;

    public bool $hasBackup = false;

    /** @var array{problem: ?string, facts: array<string, int>}|null */
    #[Locked]
    public ?array $checked = null;

    #[Url(as: 'run')]
    public ?int $runId = null;

    public function mount(MoodleCheck $check): void
    {
        // Whoever has not set up the connection most likely comes with a file.
        if ($check->missing() !== [] || MoodleExportFile::query()->exists()) {
            $this->source = 'file';
        }
    }

    public function updatedExportFile(ManageExportFile $files): void
    {
        $this->authorizeAdmin();
        $this->validate(['exportFile' => ['required', 'file', 'extensions:zip']], ['exportFile.extensions' => 'Choose the ZIP file that the export tool made.']);
        $files->store($this->exportFile, auth()->user());
        $this->exportFile = null;
        $this->hasBackup = false;
    }

    public function deleteFile(ManageExportFile $files): void
    {
        $this->authorizeAdmin();
        $file = MoodleExportFile::query()->latest('id')->first();

        if ($file !== null) {
            $files->delete($file, auth()->user());
        }
    }

    public function check(MoodleCheck $check): void
    {
        $this->authorizeAdmin();
        $this->checked = $check->run();
    }

    public function start(bool $isTrial, StartImport $start): void
    {
        $this->authorizeAdmin();
        $this->resetErrorBag();
        $this->dispatch('close-modal', name: 'import');
        $file = null;

        if ($this->source === ImportSource::File->value) {
            $file = MoodleExportFile::query()->latest('id')->firstOrFail();
        }

        $this->runId = $start->handle(auth()->user(), $file, $isTrial, $this->hasBackup)->id;
        $this->hasBackup = false;
        $this->resetPage();
    }

    public function show(int $id): void
    {
        $this->runId = $id;
    }

    private function authorizeAdmin(): void
    {
        abort_unless(app(PlatformAccess::class)->allows(auth()->user(), PlatformPermission::Import), 404);
    }

    public function render(RunImport $runner, StartImport $start, MoodleCheck $check, ImportProgress $progress): View
    {
        $this->authorizeAdmin();
        $runner->closeBrokenOff();

        $file = MoodleExportFile::query()->latest('id')->first();
        $isFile = $this->source === ImportSource::File->value;
        $active = MoodleImport::query()->active()->with('starter:id,name')->latest('id')->first();
        $runs = MoodleImport::query()->with('starter:id,name')->latest('id')->paginate(10);

        return $this->view([
            'file' => $file,
            'missing' => $check->missing(),
            'active' => $active,
            'now' => $active === null ? null : $progress->of($active->id),
            'canTry' => $active === null && ($isFile ? $file !== null : $check->missing() === []),
            'canImport' => $active === null && ($isFile ? $file !== null && $start->hasTrial($file) : $start->hasTrial(null)),
            'runs' => $runs,
            'run' => $this->runId === null ? $runs->first() : MoodleImport::query()->with('starter:id,name')->find($this->runId),
            'maxMb' => (int) config('courses.max_video_mb', 500),
            'days' => MoodleExportFile::DAYS,
        ]);
    }
};
?>

<div class="flex flex-col gap-6" @if ($active !== null) wire:poll.3s @endif>
    <x-ui.page-header title="Data import" description="Bring practices, people, courses, training and certificates over from Moodle." />

    <div class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(20rem,26rem)]">
        <div class="flex min-w-0 flex-col gap-6">
            @if ($active !== null)
                <x-ui.card :title="$active->title().' in progress'">
                    <x-slot:actions><x-ui.badge tone="info">{{ $active->status->label() }}</x-ui.badge></x-slot:actions>
                    <p class="flex items-center gap-3 text-sm font-medium" role="status"><x-ui.spinner />{{ $now['step'] ?? 'Starting' }}…</p>
                    @if (($now['counts'] ?? []) !== [])
                        <dl class="grid gap-x-8 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-3">
                            @foreach ($now['counts'] as $name => $number)<div class="flex justify-between gap-3" wire:key="now-{{ $loop->index }}"><dt class="text-empower-subtle">{{ $name }}</dt><dd class="font-semibold tabular-nums">{{ number_format($number) }}</dd></div>@endforeach
                        </dl>
                    @endif
                    <p class="text-sm text-empower-subtle">Started by {{ $active->starter->name }} {{ $active->created_at->diffForHumans() }}. You can leave this page; the bell tells you when it is done.</p>
                </x-ui.card>
            @endif

            <x-ui.card title="1. Where the data comes from" data-tour="sources">
                <fieldset class="grid gap-3 md:grid-cols-2">
                    <legend class="sr-only">Where the data comes from</legend>
                    @foreach (['connection' => ['Live connection', 'The LMS reads the live Moodle directly. It needs access to its database and data folder.'], 'file' => ['Export file', 'Make an export on the Moodle server and upload it here. No open connection is needed.']] as $value => [$label, $text])
                        <label wire:key="source-{{ $value }}" class="flex gap-3 rounded-xl border border-empower-field p-4 has-checked:border-navy has-checked:bg-info-soft has-checked:ring-1 has-checked:ring-navy">
                            <input type="radio" name="source" value="{{ $value }}" wire:model.live="source" class="mt-1 size-4 accent-navy">
                            <span class="flex flex-col gap-1 text-sm"><span class="font-semibold text-navy">{{ $label }}</span><span class="text-empower-subtle">{{ $text }}</span></span>
                        </label>
                    @endforeach
                </fieldset>

                @if ($source === 'file')
                    <div class="flex flex-col gap-4" wire:key="file">
                        <ol class="flex list-decimal flex-col gap-2 pl-5 text-sm">
                            <li><a href="{{ route('platform.import.tool') }}" class="font-semibold text-accent-dark underline">Download the export tool</a> and copy it to the Moodle server, outside the website.</li>
                            <li>Run it there. It only reads, and Moodle stays online:
                                <code class="mt-1 block overflow-x-auto rounded-lg bg-page px-3 py-2 text-xs whitespace-nowrap" tabindex="0">php empower-moodle-export.php /path/to/moodle/config.php /path/to/export.zip</code></li>
                            <li>Upload the ZIP file it made.</li>
                        </ol>

                        @if ($file !== null)
                            <div class="flex flex-col gap-3 rounded-xl border border-empower-border bg-page p-4">
                                <div class="flex flex-wrap items-start justify-between gap-3 text-sm">
                                    <div class="min-w-0"><p class="font-semibold break-all text-navy">{{ $file->name }}</p>
                                        <p class="text-empower-subtle">{{ Number::fileSize($file->size) }} · from {{ $file->manifest['site'] ?: 'Moodle' }} · exported {{ rescue(fn () => \Carbon\CarbonImmutable::parse($file->manifest['created_at'])->local()->format('M j, Y H:i T'), 'at an unknown time', false) }}</p></div>
                                    @if ($active === null)<x-ui.button variant="secondary" wire:click="deleteFile" wire:confirm.danger="Delete this export file from the LMS?">Delete file</x-ui.button>@endif
                                </div>
                                <x-import-facts :facts="$file->manifest['facts']" />
                                <p class="text-xs text-empower-subtle">It holds personal data, so it is deleted after {{ $days }} days.</p>
                            </div>
                        @endif

                        @if ($active === null)
                            <div x-data="{ progress: null }" x-on:livewire-upload-start="progress = 0" x-on:livewire-upload-progress="progress = $event.detail.progress" x-on:livewire-upload-finish="progress = null" x-on:livewire-upload-error="progress = null" x-on:livewire-upload-cancel="progress = null">
                                <x-ui.field name="exportFile" :label="$file === null ? 'Export file (.zip)' : 'Upload another file instead'" hint="Up to {{ $maxMb }} MB. For a larger one, see the help.">
                                    <x-ui.input name="exportFile" type="file" accept=".zip" wire:model="exportFile" :data-max-mb="$maxMb" />
                                </x-ui.field>
                                <div x-cloak x-show="progress !== null" class="flex items-center gap-3 pt-2 text-sm" role="status">
                                    <div class="h-2 w-full max-w-sm overflow-hidden rounded-full bg-neutral-soft" aria-hidden="true"><div class="h-full bg-navy" x-bind:style="`width: ${progress ?? 0}%`"></div></div>
                                    <span x-text="progress < 100 ? progress + '%' : 'Checking the file'"></span>
                                </div>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="flex flex-col gap-4" wire:key="connection">
                        @if ($missing !== [])
                            <x-ui.alert tone="warning" title="The live connection is not set up">Whoever runs the server has to add these settings: {{ implode(', ', $missing) }}. The help explains them. Or use an export file.</x-ui.alert>
                        @else
                            <div class="flex flex-wrap items-center gap-3">
                                <x-ui.button variant="secondary" wire:click="check">Check the connection</x-ui.button>
                                <p class="text-sm text-empower-subtle">Database {{ config('database.connections.moodle.database') }} on {{ config('database.connections.moodle.host') }}. The LMS only reads it.</p>
                            </div>
                            @if ($checked !== null)
                                <div role="status" class="flex flex-col gap-3">
                                    @if ($checked['problem'] === null)<x-ui.alert tone="success">Moodle can be read, both its database and its files.</x-ui.alert>@else<x-ui.alert tone="danger">{{ $checked['problem'] }}</x-ui.alert>@endif
                                    <x-import-facts :facts="$checked['facts']" />
                                </div>
                            @endif
                        @endif
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card title="2. Try, then import" data-tour="run">
                @error('import')<x-ui.alert tone="danger">{{ $message }}</x-ui.alert>@enderror
                <p class="text-sm">The trial run goes through everything and shows the result, but changes nothing. After it, you can import. A run takes a few minutes.</p>
                <div class="flex flex-wrap items-center gap-3">
                    <x-ui.button :variant="$canImport ? 'secondary' : 'primary'" wire:click="start(true)" :disabled="! $canTry">Start trial run</x-ui.button>
                    <x-ui.button :variant="$canImport ? 'primary' : 'secondary'" x-on:click="$dispatch('open-modal', { name: 'import' })" :disabled="! $canImport">Import now</x-ui.button>
                    @if ($active === null && ! $canImport)<p class="text-sm text-empower-subtle">{{ $canTry ? 'You can import after a successful trial run of this source.' : 'First choose where the data comes from.' }}</p>@endif
                </div>

                <x-ui.modal name="import" title="Import into the LMS?">
                    <div class="flex flex-col gap-4">
                        <p>Practices, people, courses and training records are added to the LMS. If anything fails, nothing is kept. A finished import can only be undone by restoring a backup.</p>
                        <label class="flex items-start gap-3"><input type="checkbox" wire:model.live="hasBackup" class="mt-0.5 size-4 accent-navy"><span>There is a new backup of the LMS database and its course files.</span></label>
                    </div>
                    <x-slot:actions>
                        <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', { name: 'import' })">Cancel</x-ui.button>
                        <x-ui.button wire:click="start(false)" :disabled="! $hasBackup">Import now</x-ui.button>
                    </x-slot:actions>
                </x-ui.modal>
            </x-ui.card>

            @if ($run !== null && ! $run->status->isActive())
                <x-ui.card :title="$run->title().' of '.$run->created_at->local()->format('M j, Y H:i')" wire:key="run-{{ $run->id }}">
                    <x-slot:actions><x-ui.badge :tone="$run->status->tone()">{{ $run->status->label() }}</x-ui.badge></x-slot:actions>
                    @if ($run->problem !== null)
                        <x-ui.alert tone="danger" title="Nothing was imported">{{ $run->problem }}</x-ui.alert>
                    @else
                        @if ($run->is_trial)<p class="text-sm text-empower-subtle">This was a trial. Nothing was changed.</p>@endif
                        @if ($run->counts === [])
                            <p class="text-sm">Nothing new was found in Moodle.</p>
                        @else
                            <div class="flex flex-col gap-2">
                                <h3 class="text-sm font-semibold text-navy">{{ $run->is_trial ? 'Would be imported' : 'Imported' }}</h3>
                                <dl class="grid gap-x-8 border-t border-empower-border text-sm sm:grid-cols-2">
                                    @foreach ($run->counts as $name => $number)<div class="flex justify-between gap-3 border-b border-empower-border py-1.5" wire:key="count-{{ $loop->index }}"><dt class="min-w-0 break-words">{{ $name }}</dt><dd class="font-medium tabular-nums">{{ number_format($number) }}</dd></div>@endforeach
                                </dl>
                            </div>
                        @endif
                        @if ($run->notes !== [])
                            <x-ui.alert tone="warning" title="Look at this"><ul class="flex list-disc flex-col gap-1 pl-4">@foreach ($run->notes as $note)<li wire:key="note-{{ $loop->index }}">{{ $note }}</li>@endforeach</ul></x-ui.alert>
                        @endif
                    @endif
                </x-ui.card>
            @endif

            <section class="flex flex-col gap-3" data-tour="history">
                <h2 class="text-base font-semibold text-navy">Earlier runs</h2>
                @if ($runs->isEmpty())
                    <x-ui.empty-state title="No runs yet">Trial runs and imports appear here.</x-ui.empty-state>
                @else
                    <x-ui.table caption="Earlier runs">
                        <x-slot:head><th scope="col">Started</th><th scope="col">What</th><th scope="col">Source</th><th scope="col">By</th><th scope="col">Time taken</th><th scope="col">Result</th><th scope="col"><span class="sr-only">Action</span></th></x-slot:head>
                        @foreach ($runs as $row)
                            <tr wire:key="row-{{ $row->id }}">
                                <td class="whitespace-nowrap">{{ $row->created_at->local()->format('M j, Y H:i') }}</td>
                                <td class="whitespace-nowrap">{{ $row->title() }}</td>
                                <td class="break-all">{{ $row->file_name ?? $row->source->label() }}</td>
                                <td>{{ $row->starter->name }}</td>
                                <td class="whitespace-nowrap">{{ $row->started_at !== null && $row->finished_at !== null ? $row->started_at->diffForHumans($row->finished_at, ['syntax' => \Carbon\CarbonInterface::DIFF_ABSOLUTE, 'parts' => 2, 'short' => true]) : '–' }}</td>
                                <td><x-ui.badge :tone="$row->status->tone()">{{ $row->status->label() }}</x-ui.badge></td>
                                <td><x-ui.button variant="secondary" wire:click="show({{ $row->id }})">Details<span class="sr-only"> of {{ $row->created_at->local()->format('M j, H:i') }}</span></x-ui.button></td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                    {{ $runs->links() }}
                @endif
            </section>
        </div>

        <x-ui.card title="Help" data-tour="help" class="xl:sticky xl:top-24 xl:max-h-[calc(100vh-8rem)] xl:overflow-y-auto">
            <div class="flex flex-col divide-y divide-empower-border">
                <x-ui.disclosure title="What comes over, and what does not">
                    <p>These come over: practices and departments, people and their memberships, courses with videos, documents, slides and quizzes, enrollments, finished trainings, quiz attempts, certificates and their designs.</p>
                    <p>These do not:</p>
                    <ul>
                        <li><strong>Passwords.</strong> People sign in with their Empower Marketplace account.</li>
                        <li><strong>Manager rights.</strong> Everybody starts as a learner. The first admin of a practice comes from the Marketplace.</li>
                        <li><strong>Course rules.</strong> Set them under Global course rules.</li>
                        <li><strong>Emails.</strong> Nobody gets a message because of the import.</li>
                    </ul>
                </x-ui.disclosure>
                <x-ui.disclosure title="Before you import">
                    <ul>
                        <li>The Marketplace should have written its codes on the companies in Moodle (such as TEHR-123) and its IDs on the users. A practice without a code is imported, but nobody can sign in to it until a later import finds the code.</li>
                        <li>Have the LMS database and its course files backed up.</li>
                        <li>For the last import, close Moodle to learners first, so that nothing is added there afterwards.</li>
                    </ul>
                </x-ui.disclosure>
                <x-ui.disclosure title="Making an export on the Moodle server">
                    <ol>
                        <li>Copy the export tool to the server, for example to the home folder. Never put it or the export inside the website folder.</li>
                        <li>Run it as a user who may read Moodle's config.php and data folder, often the web server's user: <code>sudo -u www-data php empower-moodle-export.php /var/www/moodle/config.php /tmp/export.zip</code></li>
                        <li>It takes the database access from config.php and reads everything at one moment. It never writes to Moodle. It works with MySQL and MariaDB.</li>
                        <li>Copy the ZIP file to your computer, upload it here, and delete the other copies. It has names, email addresses and training records, but no passwords.</li>
                    </ol>
                </x-ui.disclosure>
                <x-ui.disclosure title="The export file is too large to upload">
                    <p>Copy it to the LMS server and run the import there:</p>
                    <ul>
                        <li><code>php artisan lms:import-moodle --file=/path/to/export.zip --dry-run</code> is the trial run.</li>
                        <li><code>php artisan lms:import-moodle --file=/path/to/export.zip</code> imports.</li>
                    </ul>
                    <p>Runs that are started there do not appear under "Earlier runs".</p>
                </x-ui.disclosure>
                <x-ui.disclosure title="Importing only the courses">
                    <p>To look at the courses before people come over, run this on the LMS server: <code>php artisan lms:import-moodle --only-courses</code>. It brings courses, lessons, quizzes and certificate designs. A later import adds practices, people and training to the same courses.</p>
                </x-ui.disclosure>
                <x-ui.disclosure title="Setting up the live connection">
                    <p>Whoever runs the LMS server adds these settings to its .env file. They are never shown or entered on this page.</p>
                    <ul>
                        <li><code>MOODLE_DB_HOST</code>, <code>MOODLE_DB_PORT</code>, <code>MOODLE_DB_DATABASE</code>, <code>MOODLE_DB_USERNAME</code>, <code>MOODLE_DB_PASSWORD</code>: a database account that can only read (SELECT). The firewall must let the LMS server through.</li>
                        <li><code>MOODLE_DB_PREFIX</code>: how Moodle's tables begin, normally mdl_.</li>
                        <li><code>MOODLE_DATA_PATH</code>: Moodle's data folder ("dataroot"), shared with the LMS server or copied to it.</li>
                    </ul>
                    <p>Then run <code>php artisan config:cache</code>. Remove the settings when Moodle is switched off.</p>
                </x-ui.disclosure>
                <x-ui.disclosure title="Importing again">
                    <p>You can import as often as you like. The LMS remembers what came from where, so nothing is added twice. Later runs add new people and training, and link practices that have got their Marketplace code. What was changed in the LMS stays as it is.</p>
                </x-ui.disclosure>
                <x-ui.disclosure title="Something failed">
                    <p>An import takes over everything or nothing, so there is nothing to clean up. The reason is shown with the run.</p>
                    <ul>
                        <li><strong>A file is missing or damaged:</strong> the copy of the data folder is incomplete. Copy it again or make a new export.</li>
                        <li><strong>A kind of question is not known:</strong> the import knows multiple choice and true/false. Change that question in Moodle.</li>
                        <li><strong>It could not be started:</strong> run <code>php artisan lms:import-moodle</code> on the server.</li>
                    </ul>
                </x-ui.disclosure>
            </div>
        </x-ui.card>
    </div>
</div>
