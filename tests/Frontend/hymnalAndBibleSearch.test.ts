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

    assert.match(wiki, /data-test="wiki-search-input"/);
    assert.match(wiki, /data-test="wiki-article-card"/);
    assert.match(wiki, /PortalHeader/);

    const wikiText = JSON.stringify(pt.wiki ?? {}).toLowerCase();
    assert.doesNotMatch(wikiText, /docker|\.env|evolution-go|postgres|artisan/);
});
