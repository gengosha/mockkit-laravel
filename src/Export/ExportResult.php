<?php

namespace MockKit\Laravel\Export;

class ExportResult
{
    /** @var array<int, array{path: string, file: string|null, status: int|null}> */
    private $pages = [];

    /** @var array<int, array{path: string|null, message: string}> */
    private $warnings = [];

    /** @var array<int, array{path: string|null, message: string}> */
    private $errors = [];

    /** @var int */
    private $copiedFiles = 0;

    /** @var string|null */
    private $outputDir;

    public function addPage(string $path, ?string $file, ?int $status)
    {
        $this->pages[] = ['path' => $path, 'file' => $file, 'status' => $status];
    }

    public function addWarning(?string $path, string $message)
    {
        $this->warnings[] = ['path' => $path, 'message' => $message];
    }

    public function addError(?string $path, string $message)
    {
        $this->errors[] = ['path' => $path, 'message' => $message];
    }

    public function setCopiedFiles(int $count)
    {
        $this->copiedFiles = $count;
    }

    public function setOutputDir(string $outputDir)
    {
        $this->outputDir = $outputDir;
    }

    /**
     * Treats every warning as an error (the --strict option).
     */
    public function promoteWarnings()
    {
        foreach ($this->warnings as $warning) {
            $this->errors[] = $warning;
        }
        $this->warnings = [];
    }

    public function pages(): array
    {
        return $this->pages;
    }

    public function warnings(): array
    {
        return $this->warnings;
    }

    public function errors(): array
    {
        return $this->errors;
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function copiedFiles(): int
    {
        return $this->copiedFiles;
    }

    public function outputDir(): ?string
    {
        return $this->outputDir;
    }
}
