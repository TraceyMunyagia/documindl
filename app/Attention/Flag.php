<?php

declare(strict_types=1);

namespace App\Attention;

final readonly class Flag
{
    /** @param string $tone "danger", "warning" or "info" */
    public function __construct(
        public string $key,
        public string $label,
        public int $count,
        public string $tone,
        public string $url,
        public string $hint,
    ) {}
}
