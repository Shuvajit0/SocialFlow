<?php

namespace App\Services\Social;

use App\Enums\SocialProvider as Platform;
use Closure;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves the provider for a platform based on config('social.driver').
 *
 * - fake: FakeProvider for every platform.
 * - live: the class registered in config('social.providers.<platform>').
 */
class SocialProviderManager
{
    /** @var (Closure(Platform): SocialProvider)|null */
    protected ?Closure $resolver = null;

    public function __construct(protected Container $container) {}

    public function for(Platform $platform): SocialProvider
    {
        if ($this->resolver !== null) {
            return ($this->resolver)($platform);
        }

        $config = $this->container->make('config');

        return match ($driver = $config->get('social.driver')) {
            'fake' => new FakeProvider($platform, (array) $config->get('social.fake', []), $this->container->make(FakeProviderState::class)),
            'live' => $this->live($platform, $config->get('social.providers.'.$platform->value)),
            default => throw new InvalidArgumentException("Unsupported social driver [{$driver}]."),
        };
    }

    /**
     * Override resolution (tests, or a custom wiring).
     *
     * @param  (Closure(Platform): SocialProvider)|null  $resolver
     */
    public function resolveUsing(?Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    protected function live(Platform $platform, mixed $class): SocialProvider
    {
        if (! is_string($class) || ! class_exists($class)) {
            throw new InvalidArgumentException("No live provider configured for [{$platform->value}] (config social.providers).");
        }

        $provider = $this->container->make($class, ['platform' => $platform]);

        if (! $provider instanceof SocialProvider) {
            throw new InvalidArgumentException("[{$class}] must implement ".SocialProvider::class.'.');
        }

        return $provider;
    }
}
