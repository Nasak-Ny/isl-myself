<?php

namespace App\Support;

enum AdminCapability: string
{
    case ManageUsers = 'manage_users';
    case ManageSharedCatalogs = 'manage_shared_catalogs';

    public function label(): string
    {
        return match ($this) {
            self::ManageUsers => __('Manage users'),
            self::ManageSharedCatalogs => __('Manage shared catalogs'),
        };
    }
}
