<?php

namespace App\Services;

use League\CommonMark\GithubFlavoredMarkdownConverter;

class MarkdownService
{
    private GithubFlavoredMarkdownConverter $converter;

    public function __construct()
    {
        $this->converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 25,
        ]);
    }

    /**
     * Convert untrusted Markdown into sanitized HTML safe for rendering.
     */
    public function toHtml(string $markdown): string
    {
        $html = (string) $this->converter->convert($markdown);

        // Enforce safe link attributes and reject any residual unsafe schemes.
        $html = preg_replace(
            '/<a\s+href="(?:javascript|data|vbscript):[^"]*"[^>]*>(.*?)<\/a>/is',
            '$1',
            $html
        ) ?? $html;

        return preg_replace(
            '/<a\s+href="([^"]+)"/i',
            '<a href="$1" rel="noopener noreferrer nofollow"',
            $html
        ) ?? $html;
    }
}
