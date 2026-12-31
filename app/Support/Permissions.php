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

    /** Upload and check a file, within the user's scope. Nothing is saved to people until it is approved. */
    public const IMPORTS_CREATE = 'imports.create';

    public const IMPORTS_APPROVE = 'imports.approve';

    public const PEOPLE_MERGE = 'people.merge';

    public const PEOPLE_EXPORT = 'people.export';

    public const EVENTS_VIEW = 'events.view';

    /** Create events and record participants and attendance, within the user's scope. */
    public const EVENTS_MANAGE = 'events.manage';

    /** Write templates, choose approved audiences, prepare campaigns and see their results. Shows no names or numbers. */
    public const CAMPAIGNS_MANAGE = 'campaigns.manage';

    /** Approve audiences and campaigns, manage opt-outs and the connection to WhatsApp and email. */
    public const CAMPAIGNS_APPROVE = 'campaigns.approve';

    /** Figures about people in the user's scope, on screen, on paper and as Excel. Contains no names. */
    public const REPORTS_VIEW = 'reports.view';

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
            self::IMPORTS_CREATE,
            self::IMPORTS_APPROVE,
            self::PEOPLE_MERGE,
            self::PEOPLE_EXPORT,
            self::EVENTS_VIEW,
            self::EVENTS_MANAGE,
            self::CAMPAIGNS_MANAGE,
            self::CAMPAIGNS_APPROVE,
            self::REPORTS_VIEW,
        ];
    }

    /** @return array<string, list<string>> starting permissions for the non-administrator roles */
    public static function presets(): array
    {
        return [
            'department_user' => [self::ORGANISATION_VIEW, self::PEOPLE_VIEW, self::PEOPLE_MANAGE, self::EVENTS_VIEW, self::REPORTS_VIEW],
            'media_team' => [self::CAMPAIGNS_MANAGE],
        ];
    }
}
