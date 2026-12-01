<?php

namespace App\Livewire\Skills;

use App\Enums\SkillSource;
use App\Models\AgentConfiguration;
use App\Models\InstalledSkill;
use App\Skills\Marketplace\MarketplaceUnavailableException;
use App\Skills\Marketplace\SkillMarketplace;
use App\Skills\SkillImporter;
use App\Skills\SkillInstaller;
use App\Skills\SkillLoader;
use App\Skills\SkillValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class SkillsBrowser extends Component
{
    use WithFileUploads;

    public string $tab = 'installed';

    public $archive = null;

    public ?string $importPath = null;

    /**
     * @var array{kind: string, path: string, id: string, name: string}|null
     */
    #[Locked]
    public ?array $pendingImport = null;

    /**
     * @var array<int, array{name: string, label: string, description: string, required: bool}>
     */
    #[Locked]
    public array $pendingImportSecrets = [];

    public ?string $installingSkillId = null;

    /** @var array<string, string> */
    public array $secretValues = [];

    public ?string $error = null;

    public ?string $status = null;

    #[Locked]
    public ?AgentConfiguration $agent = null;

    public function mount(): ?RedirectResponse
    {
        $this->agent = Auth::user()->agentConfigurations()->first();

        if ($this->agent === null) {
            return redirect()->route('onboarding.index');
        }

        return null;
    }

    /*
    |----------------------------------------------------------------------
    | Marketplace install
    |----------------------------------------------------------------------
    */

    public function startInstall(string $skillId): void
    {
        $this->reset(['error', 'status', 'installingSkillId', 'secretValues']);
        $this->resetErrorBag();

        try {
            $entry = $this->marketplace()->entry($skillId);
        } catch (MarketplaceUnavailableException $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        if ($entry->secrets === []) {
            $this->install($skillId, []);

            return;
        }

        $this->installingSkillId = $skillId;
    }

    public function confirmInstall(): void
    {
        if ($this->installingSkillId === null) {
            return;
        }

        try {
            $entry = $this->marketplace()->entry($this->installingSkillId);
        } catch (MarketplaceUnavailableException $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        $rules = [];
        $attributes = [];

        foreach ($entry->secrets as $secret) {
            $rules[$secret->name] = $secret->required
                ? ['required', 'string', 'max:1000']
                : ['nullable', 'string', 'max:1000'];
            $attributes[$secret->name] = $secret->label;
        }

        // Livewire keeps errors from a previous round trip in the component
        // error bag when the rules are built dynamically, so every attempt
        // starts with a clean bag.
        $this->resetErrorBag();

        $validator = Validator::make($this->secretValues, $rules, [], $attributes);

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $name => $messages) {
                foreach ($messages as $message) {
                    $this->addError('secretValues.'.$name, $message);
                }
            }

            return;
        }

        $this->install($this->installingSkillId, $this->secretValues);

        if ($this->error === null) {
            $this->reset(['installingSkillId', 'secretValues']);
        }
    }

    public function cancelInstall(): void
    {
        $this->reset(['installingSkillId', 'secretValues', 'error']);
        $this->resetErrorBag();
    }

    /*
    |----------------------------------------------------------------------
    | Local import (sideload)
    |----------------------------------------------------------------------
    */

    public function startArchiveImport(): void
    {
        $this->clearPendingImport();
        $this->resetErrorBag();

        $validator = Validator::make(
            ['archive' => $this->archive],
            ['archive' => ['required', 'file', 'mimes:zip', 'max:2048']],
            [],
            ['archive' => __('archive')],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('archive', $message);
                }
            }

            return;
        }

        $this->beginImport('archive', $this->archive->getRealPath());
    }

    public function startDirectoryImport(): void
    {
        $this->clearPendingImport();
        $this->resetErrorBag();

        $validator = Validator::make(
            ['importPath' => $this->importPath],
            ['importPath' => ['required', 'string', 'max:4096']],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('importPath', $message);
                }
            }

            return;
        }

        $this->beginImport('directory', (string) $this->importPath);
    }

    public function confirmImport(): void
    {
        if ($this->pendingImport === null) {
            return;
        }

        $this->resetErrorBag();

        $rules = [];
        $attributes = [];

        foreach ($this->pendingImportSecrets as $secret) {
            $rules[$secret['name']] = $secret['required']
                ? ['required', 'string', 'max:1000']
                : ['nullable', 'string', 'max:1000'];
            $attributes[$secret['name']] = $secret['label'];
        }

        $validator = Validator::make($this->secretValues, $rules, [], $attributes);

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $name => $messages) {
                foreach ($messages as $message) {
                    $this->addError('secretValues.'.$name, $message);
                }
            }

            return;
        }

        $this->runImport($this->secretValues);
    }

    public function cancelImport(): void
    {
        $this->discardImport();
        $this->resetErrorBag();
    }

    protected function beginImport(string $kind, string $source): void
    {
        $importer = app(SkillImporter::class);
        $stored = null;

        try {
            if ($kind === 'archive') {
                $stored = $this->persistArchive($source);
                $manifest = $importer->inspectArchive($stored);
                $path = $stored;
            } else {
                $manifest = $importer->inspectDirectory($source);
                $path = $source;
            }
        } catch (SkillValidationException $exception) {
            if ($stored !== null) {
                @unlink($stored);
            }

            $this->error = $exception->getMessage();

            return;
        }

        $this->pendingImport = [
            'kind' => $kind,
            'path' => $path,
            'id' => $manifest->id,
            'name' => $manifest->name,
        ];

        $this->pendingImportSecrets = array_map(
            static fn ($secret): array => [
                'name' => $secret->name,
                'label' => $secret->label,
                'description' => $secret->description,
                'required' => $secret->required,
            ],
            $manifest->secrets,
        );

        if ($this->pendingImportSecrets === []) {
            $this->runImport([]);
        }
    }

    protected function runImport(array $secrets): void
    {
        $pending = $this->pendingImport;
        $importer = app(SkillImporter::class);

        try {
            $skill = $pending['kind'] === 'archive'
                ? $importer->importArchive($pending['path'], $secrets)
                : $importer->importDirectory($pending['path'], $secrets);

            $this->status = sprintf(
                'Skill "%s" (v%s) was imported successfully.',
                $skill->manifest->name,
                $skill->manifest->version
            );
        } catch (SkillValidationException $exception) {
            $this->error = $exception->getMessage();
        } finally {
            if ($pending !== null && $pending['kind'] === 'archive') {
                @unlink($pending['path']);
            }
        }

        $this->reset(['pendingImport', 'pendingImportSecrets', 'secretValues']);
        $this->archive = null;
    }

    /**
     * Copy the uploaded archive to a private directory so the import
     * survives the Livewire round trip for the secrets step.
     */
    protected function persistArchive(string $tempPath): string
    {
        $target = storage_path('app/skill-imports/import-'.uniqid('', true).'.zip');
        File::ensureDirectoryExists(dirname($target));
        File::copy($tempPath, $target);

        return $target;
    }

    /**
     * Drop a pending import without touching a freshly uploaded archive.
     */
    protected function clearPendingImport(): void
    {
        if (($this->pendingImport['kind'] ?? null) === 'archive' && isset($this->pendingImport['path'])) {
            @unlink($this->pendingImport['path']);
        }

        $this->reset(['pendingImport', 'pendingImportSecrets', 'secretValues', 'error', 'status']);
    }

    protected function discardImport(): void
    {
        $this->clearPendingImport();
        $this->archive = null;
    }

    /*
    |----------------------------------------------------------------------
    | Installed skills
    |----------------------------------------------------------------------
    */

    public function updateSkill(string $skillId): void
    {
        $this->reset(['error', 'status']);

        $stored = InstalledSkill::query()->where('skill_id', $skillId)->first();

        if ($stored !== null && $stored->source === SkillSource::Local) {
            $this->error = __('Local skills are not updated from the marketplace.');

            return;
        }

        $this->install($skillId, $stored?->secrets ?? []);
    }

    public function uninstallSkill(string $skillId): void
    {
        $this->reset(['error', 'status']);

        app(SkillInstaller::class)->uninstall($skillId);

        $this->status = sprintf('Skill "%s" was uninstalled.', $skillId);
    }

    public function toggleEnabled(string $skillId): void
    {
        $this->reset(['error', 'status']);

        if ($this->agent->hasSkillEnabled($skillId)) {
            $this->agent->disableSkill($skillId);
        } else {
            $this->agent->enableSkill($skillId);
        }
    }

    protected function install(string $skillId, array $secrets): void
    {
        try {
            $skill = $this->marketplace()->install($skillId, $secrets);

            $this->status = sprintf(
                'Skill "%s" (v%s) was installed successfully.',
                $skill->manifest->name,
                $skill->manifest->version
            );
        } catch (MarketplaceUnavailableException|SkillValidationException $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function render()
    {
        $loader = app(SkillLoader::class);

        $records = InstalledSkill::query()->get()->keyBy('skill_id');

        $installed = [];

        foreach ($loader->discover() as $skillId => $skill) {
            $installed[] = [
                'id' => $skillId,
                'name' => $skill->manifest->name,
                'version' => $skill->manifest->version,
                'description' => $skill->manifest->description,
                'source' => $records->get($skillId)?->source,
                'enabled' => $this->agent !== null && $this->agent->hasSkillEnabled($skillId),
            ];
        }

        $catalogue = null;
        $marketplaceError = null;

        try {
            $catalogue = $this->marketplace()->catalogue();
        } catch (MarketplaceUnavailableException $exception) {
            $marketplaceError = $exception->getMessage();
        }

        $marketplaceRows = [];

        foreach ($catalogue ?? [] as $entry) {
            $record = $records->get($entry->id);

            $marketplaceRows[] = [
                'entry' => $entry,
                'installed' => $record !== null,
                'installedVersion' => $record?->version,
                'local' => $record !== null && $record->source === SkillSource::Local,
                'updateAvailable' => $record !== null
                    && $record->source !== SkillSource::Local
                    && version_compare($entry->version, $record->version, '>'),
            ];
        }

        return view('livewire.skills.skills-browser', [
            'installed' => $installed,
            'marketplaceRows' => $marketplaceRows,
            'marketplaceError' => $marketplaceError,
            'pendingImport' => $this->pendingImport,
            'installingEntry' => $this->installingSkillId !== null && $catalogue !== null
                ? ($catalogue[$this->installingSkillId] ?? null)
                : null,
        ]);
    }

    protected function marketplace(): SkillMarketplace
    {
        return app(SkillMarketplace::class);
    }
}
