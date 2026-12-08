<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\AccountResource;
use App\Http\Resources\DeletedResource;
use App\Rules\BrazilianTaxId;
use App\Service\Account\AccountService;
use Illuminate\Http\Request;

/** Minha Conta do aluno (`/api/account`). */
final class AccountController extends Controller
{
    public function __construct(private readonly AccountService $account) {}

    public function show(Request $request): AccountResource
    {
        return new AccountResource($request->user());
    }

    /**
     * Grava nome, CPF e celular, com as regras da loja: o CPF é conferido pelos
     * dígitos quando vem; CPF e celular são opcionais (o aluno de fora do
     * Brasil não tem CPF). O e-mail não muda daqui.
     */
    public function update(Request $request): AccountResource
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'cpf' => ['nullable', 'string', 'max:20', new BrazilianTaxId(isCorporate: false)],
            'phone' => ['nullable', 'string', 'max:50'],
        ]);

        return new AccountResource($this->account->update($request->user(), $data));
    }

    /** Foto da conta: JPEG, PNG ou WebP de até 5 MB, como na loja (o recorte do front sai em 512 px). */
    public function updateAvatar(Request $request): AccountResource
    {
        $data = $request->validate([
            'avatar' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:5120'],
        ]);

        return new AccountResource($this->account->updateAvatar($request->user(), $data['avatar']));
    }

    public function removeAvatar(Request $request): DeletedResource
    {
        $this->account->removeAvatar($request->user());

        return new DeletedResource;
    }
}
