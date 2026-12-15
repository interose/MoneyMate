<?php

namespace App\Lib\Depot;

final class HoldingImportStats
{
    public function __construct(
        public int $positions = 0,
        public int $newAssets = 0,
        public int $skipped = 0,
        public int $value = 0,
    ) {
    }
}
