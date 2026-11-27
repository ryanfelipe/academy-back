<?php

declare(strict_types=1);

namespace App\Enums;

use Illuminate\Support\Str;

/**
 * Código estável de regra de validação — o `rule` de cada item de `errors` na
 * resposta 422. É o contrato com o front, que traduz por ele; a `message` ao
 * lado é só fallback.
 */
enum ValidationErrorCode: string
{
    case Required = 'required';
    case InvalidFormat = 'invalid_format';
    case Digits = 'digits';
    case DigitsBetween = 'digits_between';
    case Between = 'between';
    case Min = 'min';
    case Max = 'max';
    case Email = 'email';
    case Unique = 'unique';
    case Invalid = 'invalid';

    /** `$validator->failed()` traz o nome da regra em StudlyCase (`DigitsBetween`). */
    public static function fromRule(string $rule): self
    {
        return match (Str::snake($rule)) {
            // "Obrigatório quando…" também é `required`: pro front, o campo faltou.
            // O `present` também: o campo tem que vir, mesmo vazio.
            'required',
            'present',
            'required_if',
            'required_if_accepted',
            'required_if_declined',
            'required_unless',
            'required_with',
            'required_with_all',
            'required_without',
            'required_without_all' => self::Required,
            'regex', 'date_format' => self::InvalidFormat,
            'digits' => self::Digits,
            'digits_between' => self::DigitsBetween,
            'between' => self::Between,
            'min' => self::Min,
            'max' => self::Max,
            'email' => self::Email,
            'unique' => self::Unique,
            default => self::Invalid,
        };
    }
}
