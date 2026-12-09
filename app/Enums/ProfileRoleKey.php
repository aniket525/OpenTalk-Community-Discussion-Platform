<?php

namespace App\Enums;

enum ProfileRoleKey: string
{
    case Student = 'student';
    case Developer = 'developer';
    case SoftwareEngineer = 'software_engineer';
    case Designer = 'designer';
    case Entrepreneur = 'entrepreneur';
    case Researcher = 'researcher';
    case Freelancer = 'freelancer';
    case ContentCreator = 'content_creator';
    case Educator = 'educator';
    case Gamer = 'gamer';

    public function label(): string
    {
        return match ($this) {
            self::Student => 'Student',
            self::Developer => 'Developer',
            self::SoftwareEngineer => 'Software Engineer',
            self::Designer => 'Designer',
            self::Entrepreneur => 'Entrepreneur',
            self::Researcher => 'Researcher',
            self::Freelancer => 'Freelancer',
            self::ContentCreator => 'Content Creator',
            self::Educator => 'Educator',
            self::Gamer => 'Gamer',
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
