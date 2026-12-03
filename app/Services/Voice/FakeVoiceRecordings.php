<?php

declare(strict_types=1);

namespace App\Services\Voice;

use RuntimeException;

/**
 * Le fournisseur de voix des tests : des fichiers en mémoire, et la trace de
 * ce qu'on a effacé.
 */
final class FakeVoiceRecordings implements VoiceRecordings
{
    /** @var array<string, string> */
    private array $files = [];

    /** @var list<string> */
    private array $deleted = [];

    /** @var list<string> */
    private array $downloaded = [];

    public function add(string $recordingSid, string $contents): void
    {
        $this->files[$recordingSid] = $contents;
    }

    public function download(string $recordingSid, string $path): void
    {
        $contents = $this->files[$recordingSid]
            ?? throw new RuntimeException("Enregistrement [{$recordingSid}] introuvable.");

        $this->downloaded[] = $recordingSid;
        file_put_contents($path, $contents);
    }

    public function delete(string $recordingSid): void
    {
        unset($this->files[$recordingSid]);
        $this->deleted[] = $recordingSid;
    }

    /** @return list<string> */
    public function deleted(): array
    {
        return $this->deleted;
    }

    /** @return list<string> */
    public function downloaded(): array
    {
        return $this->downloaded;
    }

    public function holds(string $recordingSid): bool
    {
        return isset($this->files[$recordingSid]);
    }
}
