<?php

declare(strict_types=1);

namespace App\Service\Home;

use App\Models\Partner;
use Illuminate\Database\Eloquent\Collection;

/** Os parceiros da página inicial: só os ativos, na ordem do admin. */
final class PartnerService
{
    /** @return Collection<int, Partner> */
    public function listActive(): Collection
    {
        return Partner::query()
            ->where('is_active', true)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }
}
