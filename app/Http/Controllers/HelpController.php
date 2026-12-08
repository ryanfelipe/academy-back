<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\DoneResource;
use App\Http\Resources\SupportRequestResource;
use App\Service\Help\ContactService;
use App\Service\Help\SupportService;
use Illuminate\Http\Request;

/** Os pedidos de ajuda do aluno: o Pedir Suporte da aula e o Fale Conosco. */
final class HelpController extends Controller
{
    public function __construct(
        private readonly SupportService $support,
        private readonly ContactService $contact,
    ) {}

    /**
     * Pede suporte na aula: a mensagem e, se quiser, uma imagem (JPG, PNG ou
     * GIF, como o academy de hoje pede na tela) de até 20 MB.
     */
    public function requestSupport(Request $request, string $slug, int $lessonId): SupportRequestResource
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:10000'],
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,gif', 'max:20480'],
        ]);

        /** @status 201 */
        return new SupportRequestResource($this->support->request($request->user(), $slug, $lessonId, $data['message'], $request->file('attachment')));
    }

    /** Fale Conosco: a mensagem do aluno (nome e e-mail são os da conta). */
    public function contact(Request $request): DoneResource
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:10000'],
        ]);

        $this->contact->send($request->user(), $data['message']);

        return new DoneResource;
    }
}
