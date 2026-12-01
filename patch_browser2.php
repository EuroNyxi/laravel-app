<?php
$path = '/app/app/Livewire/Skills/SkillsBrowser.php';
$content = file_get_contents($path);

// startArchiveImport / startDirectoryImport must not null the fresh upload.
$content = str_replace(
    "    public function startArchiveImport(): void\n    {\n        $this->discardImport();",
    "    public function startArchiveImport(): void\n    {\n        $this->clearPendingImport();",
    $content, $c1
);
$content = str_replace(
    "    public function startDirectoryImport(): void\n    {\n        $this->discardImport();",
    "    public function startDirectoryImport(): void\n    {\n        $this->clearPendingImport();",
    $content, $c2
);

$old = <<<'OLD'
    protected function discardImport(): void
    {
        if (($this->pendingImport['kind'] ?? null) === 'archive' && isset($this->pendingImport['path'])) {
            @unlink($this->pendingImport['path']);
        }

        $this->reset(['pendingImport', 'pendingImportSecrets', 'secretValues', 'error', 'status']);
        $this->archive = null;
    }
OLD;
$new = <<<'NEW'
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
NEW;
$content = str_replace($old, $new, $content, $c3);

file_put_contents($path, $content);
echo 'archive=' . $c1 . ' directory=' . $c2 . ' discard=' . $c3 . PHP_EOL;
