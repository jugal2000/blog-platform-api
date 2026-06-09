<?php

namespace App\Services;

/**
 * Centralised input sanitisation (Section C1).
 *
 * - Comment bodies: ALL HTML stripped.
 * - Post bodies: only a small whitelist of tags survive; everything else is
 *   removed, along with event-handler attributes and javascript: URLs.
 */
class HtmlSanitizer
{
    /** Tags allowed inside a post body. */
    public const ALLOWED_POST_TAGS = [
        'p', 'br', 'strong', 'em', 'a', 'ul', 'ol', 'li', 'blockquote', 'code', 'pre',
    ];

    /** Strip every HTML tag — used for comment bodies. */
    public function stripAll(string $value): string
    {
        // strip_tags() keeps the TEXT inside <script>/<style>, so remove those
        // blocks (opening tag, contents and closing tag) before stripping the rest.
        $value = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', '', $value);

        return trim(strip_tags($value));
    }

    /** Keep only whitelisted tags and remove dangerous attributes — used for post bodies. */
    public function allowBasic(string $value): string
    {
        $allowed = '<'.implode('><', self::ALLOWED_POST_TAGS).'>';
        $clean = strip_tags($value, $allowed);

        // Remove inline event handlers (onclick=, onerror=, ...).
        $clean = preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);

        // Neutralise javascript: / vbscript: / data: URLs inside href/src.
        $clean = preg_replace_callback(
            '/\s(href|src)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i',
            function (array $m) {
                $url = trim($m[2], '"\'');
                if (preg_match('/^\s*(javascript|vbscript|data):/i', $url)) {
                    return '';
                }

                return $m[0];
            },
            $clean
        );

        return trim($clean);
    }
}
