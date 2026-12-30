<?php

declare(strict_types=1);

namespace LocalAiHarness\Web;

/** Keeps the text that a person would read, without menus, scripts or hidden parts. */
final readonly class HtmlToText
{
    private const array SKIPPED = [
        ...['script', 'style', 'noscript', 'template', 'svg', 'iframe', 'head'],
        ...['nav', 'footer', 'aside', 'button', 'select', 'dialog'],
    ];
    private const array BLOCKS = [
        ...[
            'p',
            'div',
            'section',
            'article',
            'main',
            'header',
            'ul',
            'ol',
            'li',
            'dl',
            'dt',
            'dd',
            'pre',
            'blockquote',
        ],
        ...['table', 'tr', 'figure', 'figcaption', 'hr', 'form', 'details'],
    ];

    /** Stands for a space that must be kept, inside code. */
    private const string FIXED_SPACE = "\u{E000}";

    /** @return array{string, string} the title and the text */
    public static function convert(string $html, ?string $encoding = null): array
    {
        $page = \Dom\HTMLDocument::createFromString($html, LIBXML_NOERROR, $encoding);
        $main = $page->querySelector('main, [role=main], article');
        $text = $main === null ? '' : self::clean(self::read($main, code: false));

        return [
            trim((string) preg_replace('/\s+/u', ' ', $page->title)),
            $text === '' && $page->body !== null ? self::clean(self::read($page->body, code: false)) : $text,
        ];
    }

    private static function read(\Dom\Node $node, bool $code): string
    {
        if ($node instanceof \Dom\Text) {
            $text = str_replace(self::FIXED_SPACE, ' ', $node->data);

            return (
                $code
                    ? str_replace([' ', "\t"], [self::FIXED_SPACE, str_repeat(self::FIXED_SPACE, 4)], $text)
                    : (string) preg_replace('/\s+/u', ' ', $text)
            );
        }
        if (!$node instanceof \Dom\Element) {
            return '';
        }

        $name = strtolower($node->localName);
        if (
            in_array($name, self::SKIPPED, strict: true)
            || $node->hasAttribute('hidden')
            || $node->getAttribute('aria-hidden') === 'true'
        ) {
            return '';
        }
        if ($name === 'br') {
            return "\n";
        }

        $text = '';
        foreach ($node->childNodes as $child) {
            $text .= self::read($child, $code || $name === 'pre');
        }

        // Some sites show line numbers in a column of their own.
        if ($name === 'pre' && preg_match('/^\s*1(\s+\d+)+\s*$/', str_replace(self::FIXED_SPACE, ' ', $text)) === 1) {
            return '';
        }

        return match (true) {
            preg_match('/^h[1-6]$/', $name) === 1 => "\n\n"
                . str_repeat('#', max(1, (int) $name[1]))
                . ' '
                . trim($text)
                . "\n\n",
            $name === 'li' => "\n\n- " . ltrim($text) . "\n\n",
            $name === 'td' || $name === 'th' => "{$text} ",
            in_array($name, self::BLOCKS, strict: true) => "\n\n{$text}\n\n",
            default => $text,
        };
    }

    private static function clean(string $text): string
    {
        $text = (string) preg_replace(['/ *\n */', '/\n{3,}/', '/ {2,}/'], ["\n", "\n\n", ' '], $text);

        return trim(str_replace(self::FIXED_SPACE, ' ', trim($text)));
    }
}
