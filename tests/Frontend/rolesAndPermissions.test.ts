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
