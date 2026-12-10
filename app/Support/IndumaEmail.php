<?php

namespace App\Support;

class IndumaEmail
{
    public const DOMAIN = '@induma.com.co';

    /**
     * @return list<string>
     */
    public static function rules(bool $required = true): array
    {
        return [
            $required ? 'required' : 'nullable',
            'email',
            'max:50',
            'ends_with:'.self::DOMAIN,
        ];
    }

    public static function message(): string
    {
        return 'El correo debe ser del dominio @induma.com.co.';
    }

    public static function isValid(?string $email): bool
    {
        if ($email === null || trim($email) === '') {
            return false;
        }

        return str_ends_with(strtolower(trim($email)), self::DOMAIN);
    }
}
