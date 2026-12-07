<?php

namespace App\Support;

enum AdminCapability: string
{
    case ManageUsers = 'manage_users';
    case ManageSharedCatalogs = 'manage_shared_catalogs';
}
