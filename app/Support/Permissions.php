<?php

namespace App\Support;

/**
 * Every permission the application checks. Add one here only when code enforces it.
 */
final class Permissions
{
    public const USERS_VIEW = 'users.view';

    public const USERS_MANAGE = 'users.manage';

    public const ROLES_MANAGE = 'roles.manage';

    public const AUDIT_VIEW = 'audit.view';

    public const ORGANISATION_VIEW = 'organisation.view';

    /** Lifts the department/branch limit on whose records a user may see. */
    public const PEOPLE_VIEW_ALL = 'people.view-all';

    public const ORGANISATION_MANAGE = 'organisation.manage';

    public const PEOPLE_VIEW = 'people.view';

    /** Create, edit, transfer and close records, within the user's scope. */
    public const PEOPLE_MANAGE = 'people.manage';

    public const PEOPLE_ARCHIVE = 'people.archive';

    /** Previous service and confidential notes of teachers and staff. */
    public const EMPLOYMENT_PRIVATE = 'employment.private';

    public const ADMINISTRATION = 'administration';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::USERS_VIEW,
            self::USERS_MANAGE,
            self::ROLES_MANAGE,
            self::AUDIT_VIEW,
            self::ORGANISATION_VIEW,
            self::ORGANISATION_MANAGE,
            self::PEOPLE_VIEW,
            self::PEOPLE_MANAGE,
            self::PEOPLE_ARCHIVE,
            self::PEOPLE_VIEW_ALL,
            self::EMPLOYMENT_PRIVATE,
        ];
    }

    /** @return array<string, list<string>> starting permissions for the non-administrator roles */
    public static function presets(): array
    {
        return [
            'department_user' => [self::ORGANISATION_VIEW, self::PEOPLE_VIEW, self::PEOPLE_MANAGE],
            'media_team' => [],
        ];
    }
}
