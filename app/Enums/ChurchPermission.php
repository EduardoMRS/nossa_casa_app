<?php

namespace App\Enums;

enum ChurchPermission: string
{
    // Dashboard
    case DASHBOARD_ACCESS = 'dashboard.access';

    // Posts & Content
    case POSTS_VIEW = 'posts.view';
    case POSTS_CREATE = 'posts.create';
    case POSTS_EDIT = 'posts.edit';
    case POSTS_DELETE = 'posts.delete';
    case HIGHLIGHTS_MANAGE = 'highlights.manage';
    case CATEGORIES_MANAGE = 'categories.manage';
    case WALL_MODERATE = 'wall.moderate';
    case LIBRARY_MANAGE = 'library.manage';

    // Media, Gallery, Live Streams & Social
    case MEDIA_VIEW = 'media.view';
    case MEDIA_CREATE = 'media.create';
    case MEDIA_EDIT = 'media.edit';
    case MEDIA_DELETE = 'media.delete';
    case LIVE_STREAMS_MANAGE = 'live_streams.manage';
    case SOCIAL_MANAGE = 'social.manage';

    // Events, Forms & Groups
    case EVENTS_VIEW = 'events.view';
    case EVENTS_CREATE = 'events.create';
    case EVENTS_EDIT = 'events.edit';
    case EVENTS_DELETE = 'events.delete';
    case FORMS_MANAGE = 'forms.manage';
    case GROUPS_MANAGE = 'groups.manage';

    // Classrooms & Kids
    case CLASSROOMS_VIEW = 'classrooms.view';
    case CLASSROOMS_CREATE = 'classrooms.create';
    case CLASSROOMS_EDIT = 'classrooms.edit';
    case CLASSROOMS_DELETE = 'classrooms.delete';
    case KIDS_CHECKIN_MANAGE = 'kids_checkin.manage';

    // WhatsApp Inbox
    case WHATSAPP_VIEW = 'whatsapp.view';
    case WHATSAPP_MANAGE = 'whatsapp.manage';

    // Store & Coupons
    case STORE_VIEW = 'store.view';
    case STORE_CREATE = 'store.create';
    case STORE_EDIT = 'store.edit';
    case STORE_DELETE = 'store.delete';
    case STORE_ORDERS_MANAGE = 'store.orders.manage';
    case COUPONS_MANAGE = 'coupons.manage';

    // Treasury & Payments
    case TREASURY_VIEW = 'treasury.view';
    case TREASURY_MANAGE = 'treasury.manage';
    case PAYMENTS_MANAGE = 'payments.manage';

    // Church Settings (granular by section)
    case SETTINGS_VIEW = 'settings.view';
    case SETTINGS_IDENTITY_EDIT = 'settings.identity.edit';
    case SETTINGS_DOMAIN_EDIT = 'settings.domain.edit';
    case SETTINGS_STORAGE_EDIT = 'settings.storage.edit';
    case SETTINGS_TEMPLATES_EDIT = 'settings.templates.edit';
    case NETWORK_MANAGE = 'network.manage';

    // Users & Roles
    case USERS_VIEW = 'users.view';
    case USERS_MANAGE = 'users.manage';
    case ROLES_MANAGE = 'roles.manage';

    /** @return list<string> */
    public static function allValues(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }

    /**
     * Grouped permission catalog for UI matrices.
     *
     * @return array<string, list<string>>
     */
    public static function catalog(): array
    {
        return [
            'dashboard' => [
                self::DASHBOARD_ACCESS->value,
            ],
            'posts' => [
                self::POSTS_VIEW->value,
                self::POSTS_CREATE->value,
                self::POSTS_EDIT->value,
                self::POSTS_DELETE->value,
                self::HIGHLIGHTS_MANAGE->value,
                self::CATEGORIES_MANAGE->value,
                self::WALL_MODERATE->value,
                self::LIBRARY_MANAGE->value,
            ],
            'media' => [
                self::MEDIA_VIEW->value,
                self::MEDIA_CREATE->value,
                self::MEDIA_EDIT->value,
                self::MEDIA_DELETE->value,
                self::LIVE_STREAMS_MANAGE->value,
                self::SOCIAL_MANAGE->value,
            ],
            'events' => [
                self::EVENTS_VIEW->value,
                self::EVENTS_CREATE->value,
                self::EVENTS_EDIT->value,
                self::EVENTS_DELETE->value,
                self::FORMS_MANAGE->value,
                self::GROUPS_MANAGE->value,
            ],
            'classrooms' => [
                self::CLASSROOMS_VIEW->value,
                self::CLASSROOMS_CREATE->value,
                self::CLASSROOMS_EDIT->value,
                self::CLASSROOMS_DELETE->value,
                self::KIDS_CHECKIN_MANAGE->value,
            ],
            'whatsapp' => [
                self::WHATSAPP_VIEW->value,
                self::WHATSAPP_MANAGE->value,
            ],
            'store' => [
                self::STORE_VIEW->value,
                self::STORE_CREATE->value,
                self::STORE_EDIT->value,
                self::STORE_DELETE->value,
                self::STORE_ORDERS_MANAGE->value,
                self::COUPONS_MANAGE->value,
            ],
            'treasury' => [
                self::TREASURY_VIEW->value,
                self::TREASURY_MANAGE->value,
                self::PAYMENTS_MANAGE->value,
            ],
            'settings' => [
                self::SETTINGS_VIEW->value,
                self::SETTINGS_IDENTITY_EDIT->value,
                self::SETTINGS_DOMAIN_EDIT->value,
                self::SETTINGS_STORAGE_EDIT->value,
                self::SETTINGS_TEMPLATES_EDIT->value,
                self::NETWORK_MANAGE->value,
            ],
            'users' => [
                self::USERS_VIEW->value,
                self::USERS_MANAGE->value,
                self::ROLES_MANAGE->value,
            ],
        ];
    }

    /**
     * Default permissions matching the legacy static UserRole matrix.
     *
     * @return list<string>
     */
    public static function defaultsForRole(UserRole $role): array
    {
        return match ($role) {
            UserRole::CHURCH_LEADER => self::allValues(),
            UserRole::LEADER => [
                self::DASHBOARD_ACCESS->value,
                self::POSTS_VIEW->value,
                self::POSTS_CREATE->value,
                self::POSTS_EDIT->value,
                self::POSTS_DELETE->value,
                self::EVENTS_VIEW->value,
                self::EVENTS_CREATE->value,
                self::EVENTS_EDIT->value,
                self::EVENTS_DELETE->value,
                self::FORMS_MANAGE->value,
                self::GROUPS_MANAGE->value,
                self::CLASSROOMS_VIEW->value,
                self::CLASSROOMS_CREATE->value,
                self::CLASSROOMS_EDIT->value,
                self::CLASSROOMS_DELETE->value,
                self::KIDS_CHECKIN_MANAGE->value,
                self::WHATSAPP_VIEW->value,
                self::STORE_VIEW->value,
                self::STORE_CREATE->value,
                self::STORE_EDIT->value,
                self::STORE_DELETE->value,
                self::STORE_ORDERS_MANAGE->value,
                self::COUPONS_MANAGE->value,
            ],
            UserRole::MEDIA => [
                self::DASHBOARD_ACCESS->value,
                self::POSTS_VIEW->value,
                self::POSTS_CREATE->value,
                self::POSTS_EDIT->value,
                self::MEDIA_VIEW->value,
                self::MEDIA_CREATE->value,
                self::MEDIA_EDIT->value,
                self::MEDIA_DELETE->value,
                self::LIVE_STREAMS_MANAGE->value,
                self::SOCIAL_MANAGE->value,
                self::GROUPS_MANAGE->value,
                self::KIDS_CHECKIN_MANAGE->value,
                self::WHATSAPP_VIEW->value,
                self::STORE_VIEW->value,
                self::STORE_CREATE->value,
                self::STORE_EDIT->value,
                self::STORE_ORDERS_MANAGE->value,
            ],
            UserRole::TREASURER => [
                self::DASHBOARD_ACCESS->value,
                self::WHATSAPP_VIEW->value,
                self::STORE_VIEW->value,
                self::STORE_CREATE->value,
                self::STORE_EDIT->value,
                self::STORE_DELETE->value,
                self::STORE_ORDERS_MANAGE->value,
                self::COUPONS_MANAGE->value,
                self::TREASURY_VIEW->value,
                self::TREASURY_MANAGE->value,
                self::PAYMENTS_MANAGE->value,
            ],
            UserRole::SYSTEM => array_values(array_diff(self::allValues(), [
                self::TREASURY_MANAGE->value,
                self::PAYMENTS_MANAGE->value,
            ])),
            UserRole::SUPERADMIN => [
                self::DASHBOARD_ACCESS->value,
                self::TREASURY_VIEW->value,
                self::STORE_VIEW->value,
                self::STORE_CREATE->value,
                self::STORE_EDIT->value,
                self::STORE_DELETE->value,
                self::STORE_ORDERS_MANAGE->value,
                self::COUPONS_MANAGE->value,
            ],
            UserRole::MEMBER, UserRole::GUEST => [],
        };
    }

    /**
     * Roles that churches are allowed to customize or use as base roles.
     * Platform roles (SUPERADMIN, SYSTEM) are strictly excluded.
     *
     * @return list<UserRole>
     */
    public static function churchManageableBaseRoles(): array
    {
        return [
            UserRole::CHURCH_LEADER,
            UserRole::LEADER,
            UserRole::MEDIA,
            UserRole::TREASURER,
            UserRole::MEMBER,
        ];
    }

    /**
     * Ready-to-use church role templates tailored to real church ministries.
     *
     * @return list<array{key: string, base_role: string, permissions: list<string>}>
     */
    public static function churchRolePresets(): array
    {
        return [
            [
                'key' => 'secretary',
                'base_role' => UserRole::LEADER->value,
                'permissions' => [
                    self::DASHBOARD_ACCESS->value,
                    self::POSTS_VIEW->value,
                    self::POSTS_CREATE->value,
                    self::POSTS_EDIT->value,
                    self::EVENTS_VIEW->value,
                    self::EVENTS_CREATE->value,
                    self::EVENTS_EDIT->value,
                    self::FORMS_MANAGE->value,
                    self::GROUPS_MANAGE->value,
                    self::WHATSAPP_VIEW->value,
                    self::USERS_VIEW->value,
                    self::SETTINGS_VIEW->value,
                ],
            ],
            [
                'key' => 'associate_pastor',
                'base_role' => UserRole::LEADER->value,
                'permissions' => [
                    self::DASHBOARD_ACCESS->value,
                    self::POSTS_VIEW->value,
                    self::POSTS_CREATE->value,
                    self::POSTS_EDIT->value,
                    self::POSTS_DELETE->value,
                    self::HIGHLIGHTS_MANAGE->value,
                    self::CATEGORIES_MANAGE->value,
                    self::WALL_MODERATE->value,
                    self::LIBRARY_MANAGE->value,
                    self::MEDIA_VIEW->value,
                    self::MEDIA_CREATE->value,
                    self::MEDIA_EDIT->value,
                    self::EVENTS_VIEW->value,
                    self::EVENTS_CREATE->value,
                    self::EVENTS_EDIT->value,
                    self::EVENTS_DELETE->value,
                    self::FORMS_MANAGE->value,
                    self::GROUPS_MANAGE->value,
                    self::CLASSROOMS_VIEW->value,
                    self::CLASSROOMS_CREATE->value,
                    self::CLASSROOMS_EDIT->value,
                    self::KIDS_CHECKIN_MANAGE->value,
                    self::WHATSAPP_VIEW->value,
                    self::WHATSAPP_MANAGE->value,
                    self::USERS_VIEW->value,
                    self::USERS_MANAGE->value,
                    self::SETTINGS_VIEW->value,
                    self::SETTINGS_IDENTITY_EDIT->value,
                ],
            ],
            [
                'key' => 'kids_ministry',
                'base_role' => UserRole::LEADER->value,
                'permissions' => [
                    self::DASHBOARD_ACCESS->value,
                    self::CLASSROOMS_VIEW->value,
                    self::CLASSROOMS_CREATE->value,
                    self::CLASSROOMS_EDIT->value,
                    self::KIDS_CHECKIN_MANAGE->value,
                    self::EVENTS_VIEW->value,
                    self::FORMS_MANAGE->value,
                ],
            ],
            [
                'key' => 'teacher',
                'base_role' => UserRole::LEADER->value,
                'permissions' => [
                    self::DASHBOARD_ACCESS->value,
                    self::CLASSROOMS_VIEW->value,
                    self::CLASSROOMS_CREATE->value,
                    self::CLASSROOMS_EDIT->value,
                    self::FORMS_MANAGE->value,
                    self::LIBRARY_MANAGE->value,
                ],
            ],
            [
                'key' => 'store_team',
                'base_role' => UserRole::MEMBER->value,
                'permissions' => [
                    self::DASHBOARD_ACCESS->value,
                    self::STORE_VIEW->value,
                    self::STORE_CREATE->value,
                    self::STORE_EDIT->value,
                    self::STORE_ORDERS_MANAGE->value,
                    self::COUPONS_MANAGE->value,
                ],
            ],
            [
                'key' => 'reception',
                'base_role' => UserRole::MEMBER->value,
                'permissions' => [
                    self::DASHBOARD_ACCESS->value,
                    self::WHATSAPP_VIEW->value,
                    self::WALL_MODERATE->value,
                    self::EVENTS_VIEW->value,
                    self::GROUPS_MANAGE->value,
                ],
            ],
            [
                'key' => 'deacon',
                'base_role' => UserRole::LEADER->value,
                'permissions' => [
                    self::DASHBOARD_ACCESS->value,
                    self::EVENTS_VIEW->value,
                    self::GROUPS_MANAGE->value,
                    self::WALL_MODERATE->value,
                    self::WHATSAPP_VIEW->value,
                    self::KIDS_CHECKIN_MANAGE->value,
                ],
            ],
        ];
    }
}
