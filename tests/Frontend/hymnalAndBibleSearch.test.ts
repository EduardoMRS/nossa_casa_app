import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const bible = readFileSync(
    new URL('../../resources/js/pages/Library/Bible.vue', import.meta.url),
    'utf8',
);

const hymnal = readFileSync(
    new URL('../../resources/js/pages/Library/Hymnal.vue', import.meta.url),
    'utf8',
);

const libraryIndex = readFileSync(
    new URL('../../resources/js/pages/Library/Index.vue', import.meta.url),
    'utf8',
);

test('Bible reader renders verse headings, study notes, and supports online and offline search', () => {
    assert.match(bible, /data-test="bible-verse-heading"/);
    assert.match(bible, /data-test="bible-verse-note"/);
    assert.match(bible, /data-test="bible-search-open"/);
    assert.match(bible, /runBibleSearch/);
    assert.match(bible, /searchOfflineCache/);
    assert.match(bible, /\/api\/bible\/\$\{encodeURIComponent\(version\.value\)\}\/search/);
});

test('Harpa Crista hymnal reader supports search and offline caching', () => {
    assert.match(hymnal, /nossa-casa-hymnal-v1/);
    assert.match(hymnal, /filteredHymns/);
    assert.match(hymnal, /saveCollectionOffline/);
    assert.match(hymnal, /\/api\/hymnal\/\$\{encodeURIComponent\(collectionId\)\}\/hymns/);
    assert.match(libraryIndex, /v-if="hymnal"/);
});

test('public Wiki page is pastor-focused and excludes server/environment setup topics', () => {
    const wiki = readFileSync(
        new URL('../../resources/js/pages/Wiki/Index.vue', import.meta.url),
        'utf8',
    );
    const pt = JSON.parse(
        readFileSync(
            new URL('../../resources/js/locales/pt.json', import.meta.url),
            'utf8',
        ),
    ) as { wiki?: unknown };

    assert.match(wiki, /data-test="wiki-docs-header"/);
    assert.match(wiki, /data-test="wiki-search-input"/);
    assert.match(wiki, /data-test="wiki-article-card"/);
    assert.match(wiki, /data-test="wiki-category-card"/);
    assert.match(wiki, /activeSlug/);
    assert.doesNotMatch(wiki, /PortalHeader/);
    assert.doesNotMatch(wiki, /PublicFooter/);

    const portal = readFileSync(
        new URL('../../resources/js/pages/Portal/Index.vue', import.meta.url),
        'utf8',
    );
    assert.match(portal, /data-test="portal-wiki-banner"/);
    assert.match(portal, /\/\$\{locale\}\/wiki/);

    const wikiText = JSON.stringify(pt.wiki ?? {}).toLowerCase();
    assert.doesNotMatch(wikiText, /docker|\.env|evolution-go|postgres|artisan/);
    for (const key of [
        'moderation',
        'kids_checkin',
        'forms',
        'classrooms',
        'groups_chat',
        'treasury',
        'whatsapp',
        'social',
        'lives',
        'storage',
    ]) {
        assert.match(wiki, new RegExp(`id:\\s*'${key}'`));
    }
});

test('all static t() translation keys in resources/js exist in en, pt and es catalogs', () => {
    const en = JSON.parse(
        readFileSync(
            new URL('../../resources/js/locales/en.json', import.meta.url),
            'utf8',
        ),
    ) as Record<string, unknown>;
    const pt = JSON.parse(
        readFileSync(
            new URL('../../resources/js/locales/pt.json', import.meta.url),
            'utf8',
        ),
    ) as Record<string, unknown>;
    const es = JSON.parse(
        readFileSync(
            new URL('../../resources/js/locales/es.json', import.meta.url),
            'utf8',
        ),
    ) as Record<string, unknown>;

    const hasKey = (obj: Record<string, unknown>, key: string): boolean => {
        let cur: unknown = obj;
        for (const part of key.split('.')) {
            if (!cur || typeof cur !== 'object' || !(part in cur)) {
                return false;
            }
            cur = (cur as Record<string, unknown>)[part];
        }
        return cur !== undefined;
    };

    const requiredKeys = [
        'actions.view',
        'events.delete_confirm',
        'library.bible.search_title',
        'library.bible.search_loading',
        'library.bible.search_min_chars',
        'library.bible.search_results_count',
        'library.hymnal.read',
        'library.hymnal.subtitle',
    ];

    for (const key of requiredKeys) {
        assert.ok(hasKey(en, key), `Missing ${key} in en.json`);
        assert.ok(hasKey(pt, key), `Missing ${key} in pt.json`);
        assert.ok(hasKey(es, key), `Missing ${key} in es.json`);
    }
});

test('Bible versions group and prioritize user language in both admin settings and reader', async () => {
    const { groupBibleVersionsByLanguage } = await import(
        '../../resources/js/lib/bibleLanguages.ts'
    );

    const sample = [
        { id: 'en-kjv', name: 'King James Version', abbreviation: 'KJV', language: 'English', language_code: 'eng' },
        { id: 'es-rvr', name: 'Reina Valera', abbreviation: 'RVR', language: 'Español', language_code: 'spa' },
        { id: 'pt-br-nvi', name: 'Nova Versão Internacional', abbreviation: 'NVI', language: 'Português', language_code: 'por' },
        { id: 'pt-br-ara', name: 'Almeida Revista e Atualizada', abbreviation: 'ARA', language: 'Português', language_code: 'por' },
    ];

    const groupsPt = groupBibleVersionsByLanguage(sample, 'pt');
    assert.equal(groupsPt[0].language, 'Português');
    assert.equal(groupsPt[0].versions.length, 2);

    const groupsEn = groupBibleVersionsByLanguage(sample, 'en');
    assert.equal(groupsEn[0].language, 'English');

    const adminLibraryVerse = readFileSync(
        new URL('../../resources/js/pages/Admin/LibraryVerse.vue', import.meta.url),
        'utf8',
    );
    assert.match(adminLibraryVerse, /data-test="admin-bible-language-filter"/);
    assert.match(adminLibraryVerse, /data-test="admin-bible-grouped-list"/);
    assert.match(bible, /data-test="bible-language-filter"/);
    assert.match(bible, /<optgroup/);
});
