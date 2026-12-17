<?php

namespace App\Enums;

enum RoleName: string
{
    case SuperAdmin = 'super_admin';
    case Owner = 'owner';
    case Finance = 'finance';
    case Purchase = 'purchase';
    case Admin = 'admin';
    case Staff = 'staff';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Admin',
            self::Owner => 'Owner',
            self::Finance => 'Finance',
            self::Purchase => 'Purchase',
            self::Admin => 'Admin',
            self::Staff => 'Staff',
        };
    }
}
