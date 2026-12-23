<?php

declare(strict_types=1);

namespace App\Core;

final class Pagination
{
    public static function resolve(?int $page, ?int $limit, int $defaultLimit = 24, int $maxLimit = 200): array
    {
        $p = max(1, $page ?? 1);
        $l = max(1, min($maxLimit, $limit ?? $defaultLimit));
        return [
            'page'   => $p,
            'limit'  => $l,
            'offset' => ($p - 1) * $l,
        ];
    }

    public static function envelope(array $items, int $total, int $page, int $limit): array
    {
        return [
            'items'      => $items,
            'pagination' => [
                'page'        => $page,
                'limit'       => $limit,
                'total'       => $total,
                'total_pages' => max(1, (int) ceil($total / $limit)),
            ],
        ];
    }
}
