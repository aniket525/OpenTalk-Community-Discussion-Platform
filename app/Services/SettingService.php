<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SettingService
{
    /**
     * @return array<string, string>
     */
    public function defaults(): array
    {
        return [
            'site_name' => (string) config('app.name', 'OpenTalk'),
            'site_tagline' => 'Share. Discuss. Connect.',
            'registration_enabled' => '1',
            'threads_per_page' => '15',
            'posting_guidelines' => 'Keep discussions constructive, cite sources when making technical claims, and report policy violations.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function all(): array
    {
        try {
            if (! Schema::hasTable('settings')) {
                return $this->defaults();
            }

            $stored = Setting::query()->pluck('value', 'key')->all();

            return array_merge($this->defaults(), array_map(fn ($v) => (string) ($v ?? ''), $stored));
        } catch (Throwable) {
            return $this->defaults();
        }
    }

    public function get(string $key, ?string $fallback = null): ?string
    {
        try {
            if (Schema::hasTable('settings')) {
                $setting = Setting::query()->find($key);
                if ($setting !== null) {
                    return $setting->value;
                }
            }
        } catch (Throwable) {
            // Fall back safely to defaults if settings table is not yet available.
        }

        return $this->defaults()[$key] ?? $fallback;
    }

    public function siteName(): string
    {
        $name = trim((string) $this->get('site_name', (string) config('app.name', 'OpenTalk')));

        return $name !== '' ? $name : 'OpenTalk';
    }

    public function siteTagline(): string
    {
        $tagline = trim((string) $this->get('site_tagline', 'Share. Discuss. Connect.'));

        return $tagline !== '' ? $tagline : 'Share. Discuss. Connect.';
    }

    public function registrationEnabled(): bool
    {
        return $this->get('registration_enabled', '1') === '1';
    }

    public function threadsPerPage(): int
    {
        $raw = (int) $this->get('threads_per_page', '15');

        if ($raw < 5) {
            return 15;
        }

        return min(50, $raw);
    }

    /**
     * @param  array<string, string|null>  $values
     */
    public function updateMany(array $values): void
    {
        DB::transaction(function () use ($values): void {
            foreach ($values as $key => $value) {
                if (! array_key_exists($key, $this->defaults())) {
                    continue;
                }

                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => $value ?? '']
                );
            }
        });
    }
}
