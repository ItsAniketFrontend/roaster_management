<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Roles a user can hold within one company (PRD.md, "Who uses it").
 *
 * Roles are shared by all companies; giving one to a user records the company
 * it applies in. Platform admins (our own team) are not a role: they belong to
 * no company and are marked on the user instead (DATABASE.md, users).
 */
enum Role: string
{
    case CompanyAdmin = 'company_admin';
    case BranchManager = 'branch_manager';
    case Employee = 'employee';

    /** Name shown in the UI. */
    public function label(): string
    {
        return match ($this) {
            self::CompanyAdmin => 'Super admin',
            self::BranchManager => 'Branch manager',
            self::Employee => 'Employee',
        };
    }

    /** @return array{value: string, label: string} */
    public function toArray(): array
    {
        return ['value' => $this->value, 'label' => $this->label()];
    }
}
