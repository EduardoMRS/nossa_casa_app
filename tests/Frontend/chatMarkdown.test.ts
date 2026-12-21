import assert from 'node:assert/strict';
import test from 'node:test';
import { renderChatMarkdown } from '../../resources/js/lib/chatMarkdown.ts';

test('renders bold text, ordered lists, and safe internal links', () => {
    const html = renderChatMarkdown(
        [
            'Para ativar a loja:',
            '',
            '1. Acesse [Loja](/dashboard/store).',
            '2. Configure **Pix** ou **cartão**.',
        ].join('\n'),
    );

    assert.match(html, /<p>Para ativar a loja:<\/p>/);
    assert.match(html, /<ol class="list-decimal/);
    assert.match(
        html,
        /<a href="\/dashboard\/store"[^>]*>Loja<\/a>/,
    );
    assert.match(html, /<strong class="font-bold">Pix<\/strong>/);
    assert.match(html, /<strong class="font-bold">cartão<\/strong>/);
});

test('escapes raw HTML and blocks unsafe javascript links', () => {
    const html = renderChatMarkdown(
        '<script>alert(1)</script> [click](javascript:alert(2)) [ext](https://example.com)',
    );

    assert.doesNotMatch(html, /<script>/);
    assert.match(html, /&lt;script&gt;alert\(1\)&lt;\/script&gt;/);
    assert.doesNotMatch(html, /href="javascript:/i);
    assert.match(
        html,
        /<a href="https:\/\/example\.com"[^>]*target="_blank" rel="noopener noreferrer">ext<\/a>/,
    );
});

test('renders phone numbers and tel links as clickable WhatsApp buttons', () => {
    const html = renderChatMarkdown(
        'Contato: +55 (11) 98888-7777 ou [Ligar](tel:+5511977776666)',
    );

    assert.match(
        html,
        /<button type="button" data-whatsapp-phone="5511988887777"[^>]*>\+55 \(11\) 98888-7777<\/button>/,
    );
    assert.match(
        html,
        /<button type="button" data-whatsapp-phone="5511977776666"[^>]*>Ligar<\/button>/,
    );
});
