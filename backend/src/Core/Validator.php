<?php

declare(strict_types=1);

namespace App\Core;

final class Validator
{
    public static function email(mixed $value): string
    {
        $email = strtolower(trim((string) $value));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw HttpException::unprocessable('Please enter a valid email address.', 'INVALID_EMAIL', ['field' => 'email']);
        }
        return $email;
    }

    public static function password(mixed $value, int $minLength = 8): string
    {
        $password = (string) $value;
        if (strlen($password) < $minLength) {
            throw HttpException::unprocessable("Password must be at least {$minLength} characters.", 'INVALID_PASSWORD', ['field' => 'password']);
        }
        return $password;
    }

    public static function string(mixed $value, string $field, int $minLength = 1, int $maxLength = 255): string
    {
        $str = trim((string) $value);
        $len = mb_strlen($str);
        if ($len < $minLength || $len > $maxLength) {
            throw HttpException::unprocessable("{$field} must be between {$minLength} and {$maxLength} characters.", 'INVALID_FIELD', ['field' => $field]);
        }
        return $str;
    }

    public static function intRange(mixed $value, string $field, int $min, int $max): int
    {
        if (!is_numeric($value)) {
            throw HttpException::unprocessable("{$field} must be a valid integer.", 'INVALID_FIELD', ['field' => $field]);
        }
        $num = (int) $value;
        if ($num < $min || $num > $max) {
            throw HttpException::unprocessable("{$field} must be between {$min} and {$max}.", 'INVALID_FIELD', ['field' => $field]);
        }
        return $num;
    }
}
