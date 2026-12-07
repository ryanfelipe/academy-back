<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\HomeResource;
use App\Service\Home\PartnerService;

/** A página inicial (`/api/home`), além dos cursos (que vêm de `/api/courses`). */
final class HomeController extends Controller
{
    public function __construct(
        private readonly PartnerService $partners,
    ) {}

    /** O vídeo do topo e os parceiros. */
    public function show(): HomeResource
    {
        return new HomeResource($this->partners->listActive());
    }
}
