<?php

namespace App\Support;

/**
 * How many rows a list shows per page, chosen by the user from the pager (10, 25, 50, 100) and kept
 * in the address. Each list on a page has its own: "page" uses ?per_page=, "roles_page" uses
 * ?roles_per_page=, and so on. Without a choice the list keeps its own default.
 */
final class PerPage
{
    public const OPTIONS = [10, 25, 50, 100];

    /** The query parameter holding the size for the list paged by $pageName. */
    public static function param(string $pageName): string
    {
        return $pageName === 'page' ? 'per_page' : preg_replace('/_page$/', '', $pageName).'_per_page';
    }

    /** The size the user chose for this list, if it is one of the options; otherwise the list's default. */
    public static function resolve(string $pageName, int $default): int
    {
        $chosen = (int) request()->query(self::param($pageName));

        return in_array($chosen, self::OPTIONS, true) ? $chosen : $default;
    }
}
