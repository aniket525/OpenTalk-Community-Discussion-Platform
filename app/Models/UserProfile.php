<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class UserProfile extends Model
{
    protected $fillable = [
        'user_id',
        'avatar_path',
        'cover_path',
        'location',
        'website',
        'education',
        'profession',
        'birth_date',
    ];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function normalizePublicPath(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $normalized = ltrim(str_replace('\\', '/', trim($path)), '/');
        if (str_starts_with($normalized, 'public/')) {
            $normalized = substr($normalized, 7);
        }
        if (str_starts_with($normalized, 'storage/')) {
            $normalized = substr($normalized, 8);
        }

        return $normalized !== '' ? $normalized : null;
    }

    public function avatarUrl(): ?string
    {
        $path = self::normalizePublicPath($this->avatar_path);

        return $path ? Storage::disk('public')->url($path) : null;
    }

    public function coverUrl(): ?string
    {
        $path = self::normalizePublicPath($this->cover_path);

        return $path ? Storage::disk('public')->url($path) : null;
    }
}
