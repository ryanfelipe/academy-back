<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * CPF (pessoa física) ou CNPJ (empresa) com os dígitos verificadores certos.
 * Aceita com ou sem máscara. Sequência repetida (111.111.111-11) é inválida.
 *
 * Cópia da regra da loja (`store-back/app/Rules/BrazilianTaxId.php`): a conta é
 * a mesma, e o CPF que o aluno grava em Minha Conta passa pela mesma conferência.
 * Mudou lá, muda aqui.
 */
final class BrazilianTaxId implements ValidationRule
{
    public function __construct(
        private readonly bool $isCorporate,
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value) ?? '';

        $isValid = $this->isCorporate ? self::isValidCnpj($digits) : self::isValidCpf($digits);

        if (! $isValid) {
            $fail($this->isCorporate ? 'The :attribute is not a valid CNPJ.' : 'The :attribute is not a valid CPF.');
        }
    }

    private static function isValidCpf(string $digits): bool
    {
        if (strlen($digits) !== 11 || preg_match('/^(\d)\1{10}$/', $digits) === 1) {
            return false;
        }

        foreach ([9, 10] as $checkPosition) {
            $sum = 0;
            for ($position = 0; $position < $checkPosition; $position++) {
                $sum += (int) $digits[$position] * ($checkPosition + 1 - $position);
            }

            if ((int) $digits[$checkPosition] !== (10 * $sum) % 11 % 10) {
                return false;
            }
        }

        return true;
    }

    private static function isValidCnpj(string $digits): bool
    {
        if (strlen($digits) !== 14 || preg_match('/^(\d)\1{13}$/', $digits) === 1) {
            return false;
        }

        foreach ([12, 13] as $checkPosition) {
            $sum = 0;
            $weight = $checkPosition - 7;
            for ($position = 0; $position < $checkPosition; $position++) {
                $sum += (int) $digits[$position] * $weight;
                $weight = $weight === 2 ? 9 : $weight - 1;
            }

            $remainder = $sum % 11;
            $checkDigit = $remainder < 2 ? 0 : 11 - $remainder;

            if ((int) $digits[$checkPosition] !== $checkDigit) {
                return false;
            }
        }

        return true;
    }
}
