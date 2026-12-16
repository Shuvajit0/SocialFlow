<?php

namespace App\Services\Agent\Drivers;

use Closure;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves the agent driver from config('agent.driver'), like
 * App\Services\Ai\AiWriterManager. fake = FakeAgentDriver (no network),
 * sdk = SdkAgentDriver (laravel/ai tool calling).
 */
class AgentDriverManager
{
    /** @var (Closure(): AgentDriver)|null */
    protected ?Closure $resolver = null;

    public function __construct(protected Container $container) {}

    public function driver(): AgentDriver
    {
        if ($this->resolver !== null) {
            return ($this->resolver)();
        }

        return match ($driver = config('agent.driver')) {
            'fake' => $this->container->make(FakeAgentDriver::class),
            'sdk' => $this->container->make(SdkAgentDriver::class),
            default => throw new InvalidArgumentException("Unsupported agent driver [{$driver}]."),
        };
    }

    /**
     * Which model the credits are priced for (null = default multiplier).
     */
    public function model(): ?string
    {
        return $this->resolver === null && config('agent.driver') === 'sdk'
            ? (config('assistant.model') ?: null)
            : null;
    }

    /**
     * @param  (Closure(): AgentDriver)|null  $resolver
     */
    public function resolveUsing(?Closure $resolver): void
    {
        $this->resolver = $resolver;
    }
}
