import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const readSource = (path: string): string =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('AdminDataTable renders responsive mobile vertical cards alongside desktop table', () => {
    const source = readSource('resources/js/components/AdminDataTable.vue');

    assert.match(source, /class="divide-y divide-border md:hidden"/);
    assert.match(source, /class="hidden overflow-x-auto md:block"/);
    assert.match(source, /<slot name="pagination"/);
    assert.match(source, /primary\?: boolean/);
});

test('saved images support rotate and crop across MediaModeration, Posts/Form, and Branding', () => {
    const mediaModeration = readSource(
        'resources/js/pages/Admin/MediaModeration.vue',
    );
    const postForm = readSource('resources/js/pages/Posts/Form.vue');
    const branding = readSource('resources/js/pages/Admin/Branding.vue');
    const cropModal = readSource('resources/js/components/ImageCropModal.vue');

    assert.match(mediaModeration, /<ImageCropModal/);
    assert.match(mediaModeration, /\/api\/media\/\$\{target\.id\}\/source/);
    assert.match(mediaModeration, /\/api\/media\/\$\{target\.id\}\/image/);
    assert.match(mediaModeration, /<ImageCropRotateEditor/);

    assert.match(postForm, /<ImageCropModal/);
    assert.match(postForm, /\/api\/media\/\$\{target\.id\}\/image/);
    assert.match(postForm, /media_editor\.saved_images/);

    assert.match(branding, /<ImageCropModal/);
    assert.match(branding, /applyCroppedLogo/);

    assert.match(cropModal, /ctx\.clearRect/);
    assert.match(cropModal, /touch-none/);
});

test('core dashboard list pages standardize on AdminPageHeader and AdminDataTable', () => {
    const tablePages = [
        'resources/js/pages/Posts/Index.vue',
        'resources/js/pages/Admin/Events.vue',
        'resources/js/pages/Admin/Forms.vue',
        'resources/js/pages/Admin/Categories.vue',
        'resources/js/pages/Admin/Groups.vue',
        'resources/js/pages/Admin/UserManagement.vue',
    ];

    for (const pagePath of tablePages) {
        const source = readSource(pagePath);
        assert.match(source, /<AdminPageHeader/, `${pagePath} should use AdminPageHeader`);
        assert.match(source, /<AdminDataTable/, `${pagePath} should use AdminDataTable`);
    }
});

test('WhatsApp inbox provides dedicated mobile pane switching for small vertical screens', () => {
    const source = readSource('resources/js/pages/Admin/WhatsappInbox.vue');

    assert.match(source, /mobileChatOpen/);
    assert.match(source, /mobileChatOpen = false/);
    assert.match(source, /<AdminPageHeader/);
});

test('WhatsApp inbox supports multi-sector instances, rich media/buttons, contact avatars, and 15-message scroll pagination', () => {
    const source = readSource('resources/js/pages/Admin/WhatsappInbox.vue');

    assert.match(source, /limit=15/);
    assert.match(source, /before_id=/);
    assert.match(source, /loadOlderMessages/);
    assert.match(source, /@scroll="onMessagesScroll"/);
    assert.match(source, /contact_avatar_url/);
    assert.match(source, /last_message_preview/);
    assert.match(source, /media_type === 'image'/);
    assert.match(source, /media_type === 'video'/);
    assert.match(source, /media_type === 'audio'/);
    assert.match(source, /splitMessageLinks/);
    assert.match(source, /new FormData\(\)/);
    assert.match(source, /admin\.whatsapp\.new_instance/);
    assert.match(source, /allowed_user_ids/);
    assert.doesNotMatch(source, /v-html/);
});

test('all navigation headers share the unified UserAccountButton component', () => {
    const consumers = [
        'resources/js/components/NavUser.vue',
        'resources/js/components/PublicHeader.vue',
        'resources/js/components/PortalHeader.vue',
        'resources/js/components/AppHeader.vue',
    ];

    for (const file of consumers) {
        const source = readSource(file);
        assert.match(source, /<UserAccountButton/, `${file} should use UserAccountButton`);
    }
});

test('MarkdownWysiwyg supports editor media uploads, video link embeds, and custom HTML blocks', () => {
    const source = readSource('resources/js/components/MarkdownWysiwyg.vue');

    assert.match(source, /\/api\/editor\/media/);
    assert.match(source, /addImageBlobHook/);
    assert.match(source, /\[\[video:/);
    assert.match(source, /activeType === 'html'/);
    assert.match(source, /<ImageCropModal/);
});
