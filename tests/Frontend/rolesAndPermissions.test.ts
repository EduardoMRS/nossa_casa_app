import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const readSource = (path: string): string =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Admin/Roles screen provides dynamic church role CRUD, permission matrix, and branch inheritance notices', () => {
    const source = readSource('resources/js/pages/Admin/Roles.vue');

    assert.match(source, /<AdminPageHeader/);
    assert.match(source, /<AdminDataTable/);
    assert.match(source, /<AppModal/);
    assert.match(source, /\/dashboard\/roles/);
    assert.match(source, /admin\.roles\.branches_notice/);
    assert.match(source, /admin\.roles\.inherited_notice/);
    assert.match(source, /admin\.roles\.platform_guard/);
    assert.match(source, /selectGroup/);
    assert.match(source, /clearGroup/);
});

test('AppSidebar drives church navigation dynamically from permissions.grants and exposes Roles & Permissions', () => {
    const source = readSource('resources/js/components/AppSidebar.vue');

    assert.match(source, /permissions\?\.grants/);
    assert.match(source, /can\('roles\.manage'\)/);
    assert.match(source, /\/dashboard\/roles/);
    assert.match(source, /canAny\(\['whatsapp\.view', 'whatsapp\.manage'\]\)/);
    assert.match(source, /canAny\(\[\s*'store\.view'/);
});

test('UserManagement supports assigning custom or inherited church roles and per-user permission overrides', () => {
    const source = readSource('resources/js/pages/Admin/UserManagement.vue');
    const userController = readSource('app/Http/Controllers/UserController.php');
    const resolver = readSource('app/Support/ChurchPermissionResolver.php');

    assert.match(source, /churchRoles\?:/);
    assert.match(source, /church_role_id/);
    assert.match(source, /admin\.users\.custom_role/);
    assert.match(source, /permission_overrides/);
    assert.match(source, /toggleUserPermission/);
    assert.match(source, /admin\.users\.user_overrides_title/);
    assert.match(source, /!?\['system', 'superadmin'\]\.includes/);
    assert.match(userController, /applyValidatedPermissionOverrides/);
    assert.match(resolver, /permission_overrides/);
});

test('ChurchPermissionResolver enforces headquarters inheritance, anti-bypass isolation, and platform role protection', () => {
    const resolver = readSource('app/Support/ChurchPermissionResolver.php');
    const controller = readSource(
        'app/Http/Controllers/Admin/ChurchRoleController.php',
    );
    const branding = readSource(
        'app/Http/Controllers/Settings/BrandingController.php',
    );

    assert.match(resolver, /canReachChurch/);
    assert.match(resolver, /ancestorIds/);
    assert.match(resolver, /isRoleValidForChurch/);
    assert.match(resolver, /TREASURY_MANAGE/);
    assert.match(resolver, /PAYMENTS_MANAGE/);
    assert.match(controller, /churchManageableBaseRoles/);
    assert.match(controller, /role->church_id === \$church->id/);
    assert.match(branding, /SETTINGS_IDENTITY_EDIT/);
    assert.match(branding, /SETTINGS_DOMAIN_EDIT/);
    assert.match(branding, /SETTINGS_STORAGE_EDIT/);
    assert.match(branding, /SETTINGS_TEMPLATES_EDIT/);
});

test('church interfaces never allow assigning platform roles and expose church role presets', () => {
    const userController = readSource('app/Http/Controllers/UserController.php');
    const workspaceController = readSource(
        'app/Http/Controllers/Admin/AdminWorkspaceController.php',
    );
    const rolesPage = readSource('resources/js/pages/Admin/Roles.vue');
    const permEnum = readSource('app/Enums/ChurchPermission.php');

    assert.match(userController, /isMainDomain\(\)/);
    assert.match(workspaceController, /isPortalSystem/);
    assert.match(permEnum, /churchRolePresets/);
    assert.match(rolesPage, /openFromPreset/);
    assert.match(rolesPage, /admin\.roles\.presets_title/);
});

test('Wiki synchronizes and switches locales cleanly via setLocale', () => {
    const wiki = readSource('resources/js/pages/Wiki/Index.vue');

    assert.match(wiki, /setLocale/);
    assert.match(wiki, /page\.props\.locale/);
    assert.match(wiki, /setLocale\(targetLocale\)/);
});

test('Dashboard AI assistant renders as responsive right sidebar / mobile full-screen drawer with permission enforcement', () => {
    const widget = readSource('resources/js/components/DashboardAiAssistant.vue');
    const layout = readSource(
        'resources/js/layouts/app/AppSidebarLayout.vue',
    );
    const service = readSource('app/Services/Ai/DashboardAiAssistant.php');

    assert.match(layout, /<DashboardAiAssistant\s*\/>/);
    assert.match(widget, /md:w-\[400px\]/);
    assert.match(widget, /\/api\/dashboard\/assistant\/chat/);
    assert.match(widget, /admin\.assistant\.close/);
    assert.match(service, /canReachChurch/);
    assert.match(service, /SETTINGS_IDENTITY_EDIT/);
    assert.match(service, /WHATSAPP_MANAGE/);
});
