<?php

declare(strict_types=1);

namespace App\Core;

use App\Shared\Exceptions\HttpException;

final class Validator
{
    public static function requireFields(array $data, array $fields): void
    {
        $errors = [];
        foreach ($fields as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) {
                $errors[$field] = "Field {$field} wajib diisi.";
            }
        }
        if ($errors !== []) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Validasi input gagal.', $errors);
        }
    }

    public static function positiveNumber(mixed $value, string $field): float
    {
        if (!is_numeric($value) || (float) $value <= 0) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Validasi input gagal.', [
                $field => "Field {$field} harus bernilai lebih besar dari 0.",
            ]);
        }
        return (float) $value;
    }

    public static function nonNegativeNumber(mixed $value, string $field): float
    {
        if (!is_numeric($value) || (float) $value < 0) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Validasi input gagal.', [
                $field => "Field {$field} tidak boleh negatif.",
            ]);
        }
        return (float) $value;
    }

    public static function dateYmd(mixed $value, string $field): string
    {
        $raw = is_string($value) ? trim($value) : '';
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if ($dt === false || $dt->format('Y-m-d') !== $raw) {
            throw new HttpException(422, 'VALIDATION_ERROR', 'Validasi input gagal.', [
                $field => "Field {$field} harus berformat YYYY-MM-DD yang valid.",
            ]);
        }
        return $raw;
    }
}
