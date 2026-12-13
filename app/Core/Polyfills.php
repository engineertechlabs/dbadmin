<?php

declare(strict_types=1);

/**
 * Fallback polyfills for environments where ext-mbstring is not enabled.
 */
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string
    {
        return strtolower($string);
    }
}

if (!function_exists('mb_strtoupper')) {
    function mb_strtoupper(string $string, ?string $encoding = null): string
    {
        return strtoupper($string);
    }
}

if (!function_exists('mb_strimwidth')) {
    function mb_strimwidth(string $string, int $start, int $width, string $trim_marker = '', ?string $encoding = null): string
    {
        $slice = $start > 0 ? substr($string, $start) : $string;
        if (strlen($slice) <= $width) {
            return $slice;
        }
        $markerLen = strlen($trim_marker);
        $cut = max(0, $width - $markerLen);
        return substr($slice, 0, $cut) . $trim_marker;
    }
}

if (!function_exists('mb_check_encoding')) {
    function mb_check_encoding(array|string|null $value = null, ?string $encoding = null): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!mb_check_encoding($item, $encoding)) {
                    return false;
                }
            }
            return true;
        }
        $str = (string) ($value ?? '');
        if ($encoding === null || strtoupper($encoding) === 'UTF-8') {
            return preg_match('//u', $str) === 1;
        }
        return true;
    }
}
