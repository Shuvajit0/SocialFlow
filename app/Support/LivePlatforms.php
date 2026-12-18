<?php

namespace App\Support;

use App\Enums\SocialProvider;

/**
 * Platforms the public pages may name: only those with a real provider
 * (config/social.php `providers`) while the live driver is on. With the fake
 * driver, or before any provider ships, the list is empty and the pages
 * speak of "your social channels" instead.
 */
final class LivePlatforms
{
    /**
     * @return array<int, array{key: string, label: string}>
     */
    public static function all(): array
    {
        if (config('social.driver') !== 'live') {
            return [];
        }

        $platforms = [];

        foreach (array_keys((array) config('social.providers', [])) as $key) {
            $provider = is_string($key) ? SocialProvider::tryFrom($key) : null;

            if ($provider !== null) {
                $platforms[] = ['key' => $provider->value, 'label' => $provider->label()];
            }
        }

        return $platforms;
    }
}
