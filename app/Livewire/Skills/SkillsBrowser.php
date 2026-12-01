<?php

namespace App\Livewire\Skills;

use App\Enums\SkillSource;
use App\Models\AgentConfiguration;
use App\Models\InstalledSkill;
use App\Skills\Marketplace\MarketplaceUnavailableException;
use App\Skills\Marketplace\SkillMarketplace;
use App\Skills\SkillInstaller;
use App\Skills\SkillLoader;
use App\Skills\SkillValidationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Component;

class SkillsBrowser extends Component
{
    public string $tab = 'installed';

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
