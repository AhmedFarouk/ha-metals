<?php
declare(strict_types=1);
namespace HM5\Market;

final class AdapterResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly array $quotes=[],
        public readonly array $fx=[],
        public readonly array $globalSeries=[],
        public readonly string $message='ok',
        public readonly int $httpCode=0,
        public readonly int $durationMs=0,
        public readonly ?int $nextDueSeconds=null,
        public readonly bool $dataFetched=true,
    ){}
}
