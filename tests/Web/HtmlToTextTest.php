<?php

declare(strict_types=1);

use LocalAiHarness\Web\HtmlToText;

it('keeps what a person reads', function (): void {
    [$title, $text] = HtmlToText::convert(<<<'HTML'
        <html><head><title> My &amp; page </title><style>p{}</style></head><body>
        <nav>Home Menu</nav><script>steal()</script>
        <main><h1>Title</h1><p>First <b>bold</b>
           text.</p><ul><li>One</li><li>Two</li></ul><pre>if (a) {
            b();
        }</pre><p hidden>secret order</p><p>Caf&eacute;</p></main>
        <footer>Legal</footer></body></html>
        HTML);

    expect($title)->toBe('My & page');
    expect($text)->toBe("# Title\n\nFirst bold text.\n\n- One\n\n- Two\n\nif (a) {\n    b();\n}\n\nCafé");
});

it('reads the whole page when nothing marks the main part', function (): void {
    expect(HtmlToText::convert('<p>Hello</p><p>World')[1])->toBe("Hello\n\nWorld");
});

it('drops the line numbers next to an example', function (): void {
    $html = '<p>Look:</p><table><tr><td><pre>1
2
3</pre></td><td><pre>a();
b();</pre></td></tr></table><p>42</p>';

    expect(HtmlToText::convert($html)[1])->toBe("Look:\n\na();\nb();\n\n42");
});
