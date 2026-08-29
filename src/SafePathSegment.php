<?php

namespace TranslationsClient;

use RuntimeException;

/**
 * Guards a single path segment that came from outside.
 *
 * Locale codes and group names arrive in the API response and are used to build the
 * path of a file the pull writes, so a group named `../../config/app` would land
 * outside the lang directory the caller chose.
 */
class SafePathSegment
{
    /**
     * Return the segment unchanged, or throw when it cannot be one safely.
     *
     * @param  string  $kind  what the segment is, used in the error message
     *
     * @throws RuntimeException
     */
    public static function guard(string $segment, string $kind): string
    {
        if ($segment === '' || $segment === '.' || $segment === '..') {
            throw new RuntimeException("{$kind} \"{$segment}\" is not a safe path segment");
        }

        if (strpbrk($segment, "/\\\0") !== false) {
            throw new RuntimeException("{$kind} \"{$segment}\" is not a safe path segment");
        }

        return $segment;
    }
}
