<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\Adment\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only the official AdSense Auto Ads snippet: a single, empty, async
 * <script> that loads adsbygoogle.js from pagead2.googlesyndication.com with a
 * client=ca-pub-{16 digits} query parameter.
 *
 * The snippet is printed unescaped on every public page, so the tag is parsed
 * against an allow-list. Any attribute that is not listed, unquoted, or repeated
 * fails, which rules out event handlers and a second src.
 */
class ValidAdsenseAutoSnippet implements ValidationRule
{
    /** One attribute: a bare name, or a name with a quoted value. */
    protected const string ATTRIBUTE_PATTERN = '\s+([a-z][a-z0-9-]*)(?:\s*=\s*(?:"([^"<>]*)"|\'([^\'<>]*)\'))?';

    protected const string SRC_PATTERN = '~^(?:https:)?//pagead2\.googlesyndication\.com(?:/[\w-]+)*/adsbygoogle\.js\?client=ca-pub-\d{16}(?:&(?:amp;)?[\w.-]+=[\w.-]*)*$~D';

    /** Validate that the value is a safe official AdSense Auto Ads snippet. */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $error = self::error($value);

        if ($error !== null) {
            $fail($error);
        }
    }

    /** Determine whether a stored or submitted snippet is safe to print unescaped. */
    public static function passes(mixed $value): bool
    {
        return self::error($value) === null;
    }

    /** Return the first validation message for the snippet, or null when it is valid. */
    protected static function error(mixed $value): ?string
    {
        if (! is_string($value)) {
            return __('The :attribute must be a string.');
        }

        $snippet = trim($value);

        if (mb_strlen($snippet) > 1000) {
            return __('The :attribute may not be longer than 1000 characters.');
        }

        if (preg_match('/^<script((?:'.self::ATTRIBUTE_PATTERN.')*)\s*>\s*<\/script>$/iD', $snippet, $matches) !== 1) {
            return __('The :attribute must be a single empty <script> tag.');
        }

        $attributes = self::parseAttributes($matches[1]);

        if ($attributes === null) {
            return __('The :attribute contains disallowed or repeated attributes.');
        }

        if (! array_key_exists('async', $attributes)) {
            return __('The :attribute must include the async attribute.');
        }

        if (strtolower($attributes['crossorigin'] ?? '') !== 'anonymous') {
            return __('The :attribute must include crossorigin="anonymous".');
        }

        if (! array_key_exists('src', $attributes)) {
            return __('The :attribute must include a src attribute.');
        }

        if (preg_match(self::SRC_PATTERN, $attributes['src']) !== 1) {
            return __('The :attribute must load adsbygoogle.js from pagead2.googlesyndication.com with a valid ca-pub client ID.');
        }

        return null;
    }

    /**
     * Parse the tag's attributes, or return null when one is repeated or not allowed.
     *
     * @return array<string, string>|null
     */
    protected static function parseAttributes(string $html): ?array
    {
        preg_match_all('/'.self::ATTRIBUTE_PATTERN.'/i', $html, $matches, PREG_SET_ORDER);

        $attributes = [];

        foreach ($matches as $match) {
            $name = strtolower($match[1]);
            $value = ($match[2] ?? '') !== '' ? $match[2] : ($match[3] ?? '');

            if (array_key_exists($name, $attributes) || ! self::isAllowedAttribute($name, $value)) {
                return null;
            }

            $attributes[$name] = $value;
        }

        return $attributes;
    }

    /** Allow the official attributes, plus data attributes whose value cannot be a URL or code. */
    protected static function isAllowedAttribute(string $name, string $value): bool
    {
        if (in_array($name, ['async', 'src', 'crossorigin'], true)) {
            return true;
        }

        return str_starts_with($name, 'data-') && preg_match('/^[\w .,-]*$/D', $value) === 1;
    }
}
