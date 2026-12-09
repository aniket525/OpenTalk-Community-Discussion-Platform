<?php

namespace App\Enums;

enum GroupRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Moderator = 'moderator';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Group Owner',
            self::Admin => 'Group Admin',
            self::Moderator => 'Group Moderator',
            self::Member => 'Group Member',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Member => 1,
            self::Moderator => 2,
            self::Admin => 3,
            self::Owner => 4,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
