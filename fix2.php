<?php
$blade = '/app/resources/views/onboarding-models.blade.php';
$content = file_get_contents($blade);
$old = <<<'OLD'
<x-input-label for="model_name_custom" :value="__('Or type a model name by hand') }}" />
OLD;
$new = <<<'NEW'
<x-input-label for="model_name_custom" :value="__('Or type a model name by hand')" />
NEW;
$content = str_replace($old, $new, $content, $c1);
$old2 = <<<'OLD2'
<x-input-label for="agent_name" :value="__('Name of your first AI agent') }}" />
OLD2;
$new2 = <<<'NEW2'
<x-input-label for="agent_name" :value="__('Name of your first AI agent')" />
NEW2;
$content = str_replace($old2, $new2, $content, $c2);
file_put_contents($blade, $content);
echo 'label1=' . $c1 . ' label2=' . $c2 . PHP_EOL;

$request = '/app/app/Http/Requests/OnboardingConnectionRequest.php';
$r = file_get_contents($request);
$r = str_replace(
    "Rule::requiredIf($this->string('provider') === AiProvider::Custom->value),",
    "Rule::requiredIf($this->input('provider') === AiProvider::Custom->value),",
    $r, $c3
);
file_put_contents($request, $r);
echo 'requiredIf=' . $c3 . PHP_EOL;
