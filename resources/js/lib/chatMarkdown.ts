/**
 * Escape HTML special characters before applying any Markdown transformation
 * so untrusted assistant output can never inject raw HTML or scripts.
 */
const escapeHtml = (input: string): string =>
    input
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');

/**
 * Only allow relative internal paths or http(s) URLs.
 */
const sanitizeHref = (rawHref: string): string | null => {
    const trimmed = rawHref.trim();
    if (trimmed === '') {
        return null;
    }

    if (trimmed.startsWith('/') && !trimmed.startsWith('//')) {
        return trimmed;
    }

    if (/^https?:\/\//i.test(trimmed)) {
        return trimmed;
    }

    return null;
};

const renderLink = (label: string, rawHref: string): string => {
    if (/^tel:/i.test(rawHref.trim())) {
        const digits = rawHref.replace(/\D+/g, '');
        if (digits.length >= 8 && digits.length <= 15) {
            return `<button type="button" data-whatsapp-phone="${digits}" class="cursor-pointer font-semibold text-primary underline underline-offset-2 hover:opacity-80">${label}</button>`;
        }
        return label;
    }

    const safeHref = sanitizeHref(rawHref);
    if (!safeHref) {
        return label;
    }

    const isExternal = /^https?:\/\//i.test(safeHref);
    const attrs = isExternal
        ? ' target="_blank" rel="noopener noreferrer"'
        : '';

    return `<a href="${escapeHtml(safeHref)}" class="font-semibold text-primary underline underline-offset-2 hover:opacity-80"${attrs}>${label}</a>`;
};

const formatInline = (escapedText: string): string => {
    // Extract inline code spans first so formatting rules do not mutate them.
    const codeTokens: string[] = [];
    let output = escapedText.replace(/`([^`\n]+)`/g, (_match, code: string) => {
        const token = `\u0000CODE${codeTokens.length}\u0000`;
        codeTokens.push(
            `<code class="rounded bg-background/80 px-1 py-0.5 font-mono text-[0.9em] text-foreground">${code}</code>`,
        );
        return token;
    });

    // Extract Markdown links [label](url) before bold/italic/auto-link passes.
    const linkTokens: string[] = [];
    output = output.replace(
        /\[([^\]]+)\]\(([^)\s]+)\)/g,
        (_match, label: string, rawUrl: string) => {
            const unescapedUrl = rawUrl
                .replace(/&amp;/g, '&')
                .replace(/&quot;/g, '"')
                .replace(/&#39;/g, "'");
            const token = `\u0000LINK${linkTokens.length}\u0000`;
            linkTokens.push(renderLink(label, unescapedUrl));
            return token;
        },
    );

    // Auto-link bare http(s) URLs.
    output = output.replace(/(^|\s)(https?:\/\/[^\s<)]+)/g, (_m, pre: string, url: string) => {
        const unescapedUrl = url.replace(/&amp;/g, '&');
        return `${pre}${renderLink(url, unescapedUrl)}`;
    });

    // Auto-link phone/WhatsApp numbers (e.g. +55 (11) 99999-9999, (11) 98888-7777, 5511999999999).
    output = output.replace(
        /(^|[\s:(])(\+?\d{1,3}[\s.-]?\(?\d{2,3}\)?[\s.-]?\d{4,5}[\s.-]?\d{4})(?=$|[\s.,;!?)])/g,
        (match, pre: string, rawPhone: string) => {
            const digits = rawPhone.replace(/\D+/g, '');
            if (digits.length < 10 || digits.length > 15) {
                return match;
            }
            const token = `\u0000LINK${linkTokens.length}\u0000`;
            linkTokens.push(
                `<button type="button" data-whatsapp-phone="${digits}" class="cursor-pointer font-semibold text-primary underline underline-offset-2 hover:opacity-80">${rawPhone}</button>`,
            );
            return `${pre}${token}`;
        },
    );

    // Bold (**text** or __text__)
    output = output.replace(/\*\*([^*\n]+)\*\*/g, '<strong class="font-bold">$1</strong>');
    output = output.replace(/__([^_\n]+)__/g, '<strong class="font-bold">$1</strong>');

    // Italic (*text* or _text_)
    output = output.replace(/(?<!\*)\*([^*\n]+)\*(?!\*)/g, '<em class="italic">$1</em>');
    output = output.replace(/(?<!\w)_([^_\n]+)_(?!\w)/g, '<em class="italic">$1</em>');

    // Restore link and code tokens.
    output = output.replace(
        /\u0000LINK(\d+)\u0000/g,
        (_m, idx: string) => linkTokens[Number(idx)] ?? '',
    );
    output = output.replace(
        /\u0000CODE(\d+)\u0000/g,
        (_m, idx: string) => codeTokens[Number(idx)] ?? '',
    );

    return output;
};

/**
 * Convert a safe subset of Markdown produced by the dashboard AI assistant
 * into HTML suitable for rendering inside the chat bubble.
 */
export const renderChatMarkdown = (raw: string): string => {
    const normalized = raw.replace(/\r\n/g, '\n').trim();
    if (normalized === '') {
        return '';
    }

    const blocks: string[] = [];
    const lines = normalized.split('\n');
    let i = 0;

    while (i < lines.length) {
        const line = lines[i];

        // Fenced code block ```...```
        if (line.trimStart().startsWith('```')) {
            const codeLines: string[] = [];
            i++;
            while (i < lines.length && !lines[i].trimStart().startsWith('```')) {
                codeLines.push(escapeHtml(lines[i]));
                i++;
            }
            if (i < lines.length) {
                i++;
            }
            blocks.push(
                `<pre class="overflow-x-auto rounded-lg bg-background/80 p-2 font-mono text-[11px] leading-relaxed"><code>${codeLines.join('\n')}</code></pre>`,
            );
            continue;
        }

        // Skip blank lines
        if (line.trim() === '') {
            i++;
            continue;
        }

        // Heading (# .. ###)
        const headingMatch = line.match(/^(#{1,3})\s+(.+)$/);
        if (headingMatch) {
            const level = headingMatch[1].length;
            const sizeClass = level === 1 ? 'text-sm' : 'text-xs sm:text-sm';
            blocks.push(
                `<p class="${sizeClass} font-black tracking-tight">${formatInline(escapeHtml(headingMatch[2]))}</p>`,
            );
            i++;
            continue;
        }

        // Ordered list (1. item)
        if (/^\s*\d+[.)]\s+/.test(line)) {
            const items: string[] = [];
            while (i < lines.length && /^\s*\d+[.)]\s+/.test(lines[i])) {
                const itemText = lines[i].replace(/^\s*\d+[.)]\s+/, '');
                items.push(`<li>${formatInline(escapeHtml(itemText))}</li>`);
                i++;
            }
            blocks.push(
                `<ol class="list-decimal space-y-1 pl-5 marker:font-semibold">${items.join('')}</ol>`,
            );
            continue;
        }

        // Unordered list (- item / * item)
        if (/^\s*[-*•]\s+/.test(line)) {
            const items: string[] = [];
            while (i < lines.length && /^\s*[-*•]\s+/.test(lines[i])) {
                const itemText = lines[i].replace(/^\s*[-*•]\s+/, '');
                items.push(`<li>${formatInline(escapeHtml(itemText))}</li>`);
                i++;
            }
            blocks.push(
                `<ul class="list-disc space-y-1 pl-5">${items.join('')}</ul>`,
            );
            continue;
        }

        // Paragraph (group consecutive plain lines)
        const paragraphLines: string[] = [];
        while (
            i < lines.length &&
            lines[i].trim() !== '' &&
            !lines[i].trimStart().startsWith('```') &&
            !/^#{1,3}\s+/.test(lines[i]) &&
            !/^\s*\d+[.)]\s+/.test(lines[i]) &&
            !/^\s*[-*•]\s+/.test(lines[i])
        ) {
            paragraphLines.push(formatInline(escapeHtml(lines[i])));
            i++;
        }
        blocks.push(`<p>${paragraphLines.join('<br />')}</p>`);
    }

    return blocks.join('');
};
