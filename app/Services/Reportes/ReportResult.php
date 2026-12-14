<?php

namespace App\Services\Reportes;

class ReportResult
{
    /**
     * @param  list<string>  $headers
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array<string, int|string>  $summary
     * @param  array<string, string>  $appliedFilters
     * @param  list<array{titulo: string, filas: list<array{0: string, 1: string|int}}}>  $sections
     */
    public function __construct(
        public readonly string $key,
        public readonly string $titulo,
        public readonly array $headers,
        public readonly array $rows,
        public readonly array $summary,
        public readonly array $appliedFilters,
        public readonly string $paper,
        public readonly bool $truncated,
        public readonly int $totalMatched,
        public readonly int $rowLimit,
        public readonly array $sections = [],
    ) {}
}
