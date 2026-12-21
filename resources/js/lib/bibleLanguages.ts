export type BibleLanguageItem = {
    id: string;
    name: string;
    abbreviation: string;
    language: string;
    language_code?: string | null;
};

export type BibleLanguageGroup<T extends BibleLanguageItem> = {
    language: string;
    isUserLanguage: boolean;
    versions: T[];
};

export function matchesUserLanguage(
    item: Pick<BibleLanguageItem, 'id' | 'language' | 'language_code'>,
    lang: string,
): boolean {
    const req = (lang || 'en').toLowerCase().split(/[-_]/)[0];
    const code = (item.language_code ?? '').toLowerCase().split(/[-_]/)[0];
    const name = (item.language ?? '').toLowerCase();
    const idPrefix = (item.id ?? '').toLowerCase().split(/[-_]/)[0];

    if (req === 'pt') {
        return (
            code === 'por' ||
            code === 'pt' ||
            idPrefix === 'pt' ||
            name.includes('portugu')
        );
    }

    if (req === 'en') {
        return (
            code === 'eng' ||
            code === 'en' ||
            idPrefix === 'en' ||
            name.includes('english') ||
            name.includes('ingl')
        );
    }

    if (req === 'es') {
        return (
            code === 'spa' ||
            code === 'es' ||
            idPrefix === 'es' ||
            name.includes('spanish') ||
            name.includes('espa')
        );
    }

    return code === req || idPrefix === req;
}

export function sortBibleVersionsForLocale<T extends BibleLanguageItem>(
    versions: T[],
    userLocale: string,
): T[] {
    return [...versions].sort((a, b) => {
        const aMatch = matchesUserLanguage(a, userLocale) ? 0 : 1;
        const bMatch = matchesUserLanguage(b, userLocale) ? 0 : 1;
        if (aMatch !== bMatch) {
            return aMatch - bMatch;
        }

        const langCmp = (a.language || '').localeCompare(b.language || '');
        if (langCmp !== 0) {
            return langCmp;
        }

        return (a.name || '').localeCompare(b.name || '');
    });
}

export function groupBibleVersionsByLanguage<T extends BibleLanguageItem>(
    versions: T[],
    userLocale: string,
): BibleLanguageGroup<T>[] {
    const sorted = sortBibleVersionsForLocale(versions, userLocale);
    const groups = new Map<string, BibleLanguageGroup<T>>();

    for (const item of sorted) {
        const label = (item.language || 'Other').trim();
        const existing = groups.get(label);
        if (existing) {
            existing.versions.push(item);
        } else {
            groups.set(label, {
                language: label,
                isUserLanguage: matchesUserLanguage(item, userLocale),
                versions: [item],
            });
        }
    }

    return Array.from(groups.values()).sort((a, b) => {
        if (a.isUserLanguage !== b.isUserLanguage) {
            return a.isUserLanguage ? -1 : 1;
        }

        return a.language.localeCompare(b.language);
    });
}
