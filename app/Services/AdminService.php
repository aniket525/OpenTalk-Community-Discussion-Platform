<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Community;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminService
{
    /**
     * @param  array{name: string, slug?: string|null, description?: string|null, color: string, sort_order: int, is_active?: bool}  $data
     * @param  list<int>  $moderatorIds
     */
    public function createCategory(array $data, User $assignedBy, array $moderatorIds = []): Category
    {
        return DB::transaction(function () use ($data, $assignedBy, $moderatorIds): Category {
            $slug = ! empty($data['slug'])
                ? Str::slug($data['slug'])
                : Str::slug($data['name']);

            $category = Category::create([
                'name' => trim($data['name']),
                'slug' => $this->ensureUniqueCategorySlug($slug),
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'color' => $data['color'],
                'sort_order' => (int) $data['sort_order'],
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);

            $this->syncCategoryModerators($category, $moderatorIds, $assignedBy);

            Community::updateOrCreate(
                ['category_id' => $category->id],
                [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'description' => $category->description,
                    'icon_color' => $category->color ?: '#0a99ff',
                    'is_active' => $category->is_active,
                    'created_by' => $assignedBy->id,
                ]
            );

            return $category;
        });
    }

    /**
     * @param  array{name: string, slug?: string|null, description?: string|null, color: string, sort_order: int, is_active?: bool}  $data
     * @param  list<int>|null  $moderatorIds
     */
    public function updateCategory(Category $category, array $data, User $assignedBy, ?array $moderatorIds = null): Category
    {
        return DB::transaction(function () use ($category, $data, $assignedBy, $moderatorIds): Category {
            $slug = ! empty($data['slug'])
                ? Str::slug($data['slug'])
                : Str::slug($data['name']);

            $category->update([
                'name' => trim($data['name']),
                'slug' => $this->ensureUniqueCategorySlug($slug, $category->id),
                'description' => isset($data['description']) ? trim((string) $data['description']) : null,
                'color' => $data['color'],
                'sort_order' => (int) $data['sort_order'],
                'is_active' => (bool) ($data['is_active'] ?? false),
            ]);

            if ($moderatorIds !== null) {
                $this->syncCategoryModerators($category, $moderatorIds, $assignedBy);
            }

            Community::updateOrCreate(
                ['category_id' => $category->id],
                [
                    'name' => $category->name,
                    'slug' => $category->slug,
                    'description' => $category->description,
                    'icon_color' => $category->color ?: '#0a99ff',
                    'is_active' => $category->is_active,
                ]
            );

            return $category;
        });
    }

    /**
     * @param  list<int>  $moderatorIds
     */
    public function syncCategoryModerators(Category $category, array $moderatorIds, User $assignedBy): void
    {
        $validModeratorIds = User::query()
            ->whereIn('id', $moderatorIds)
            ->whereIn('role', [UserRole::Moderator->value, UserRole::Admin->value, UserRole::SuperAdmin->value])
            ->pluck('id')
            ->all();

        $syncPayload = [];
        foreach ($validModeratorIds as $userId) {
            $syncPayload[$userId] = ['assigned_by' => $assignedBy->id];
        }

        $category->moderators()->sync($syncPayload);
    }

    public function updateUserRole(User $admin, User $target, UserRole $nextRole): User
    {
        return DB::transaction(function () use ($admin, $target, $nextRole): User {
            $lockedTarget = User::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();

            if (! $admin->isSuperAdmin() && ($lockedTarget->isSuperAdmin() || $nextRole === UserRole::SuperAdmin)) {
                throw ValidationException::withMessages([
                    'role' => 'Only a Super Admin can assign or modify Super Admin privileges.',
                ]);
            }

            $isNextAdminTier = in_array($nextRole, [UserRole::Admin, UserRole::SuperAdmin], true);

            if ($lockedTarget->isAdmin() && ! $isNextAdminTier) {
                $adminCount = User::query()
                    ->whereIn('role', [UserRole::Admin->value, UserRole::SuperAdmin->value])
                    ->lockForUpdate()
                    ->get()
                    ->count();

                if ($adminCount <= 1) {
                    throw ValidationException::withMessages([
                        'role' => 'Cannot remove the last administrator.',
                    ]);
                }
            }

            $lockedTarget->role = $nextRole;
            $lockedTarget->save();

            if ($nextRole === UserRole::Member) {
                $lockedTarget->moderatedCategories()->detach();
            }

            return $lockedTarget;
        });
    }

    private function ensureUniqueCategorySlug(string $baseSlug, ?int $ignoreId = null): string
    {
        $base = $baseSlug !== '' ? Str::limit($baseSlug, 140, '') : 'category';
        $slug = $base;
        $suffix = 2;

        while (
            Category::query()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($q) => $q->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
