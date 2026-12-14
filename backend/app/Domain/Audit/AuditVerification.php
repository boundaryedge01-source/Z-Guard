<?php

namespace App\Domain\Audit;

/**
 * Hasil pemeriksaan rantai log audit.
 */
final readonly class AuditVerification
{
    public function __construct(
        public bool $valid,
        public int $checked,
        public ?int $brokenId = null,
        public ?string $problem = null,
    ) {}

    public function message(): string
    {
        return $this->valid
            ? "Rantai utuh ({$this->checked} catatan diperiksa)."
            : "Rantai RUSAK: {$this->problem}".($this->brokenId !== null ? " (catatan #{$this->brokenId})" : '').'.';
    }
}
