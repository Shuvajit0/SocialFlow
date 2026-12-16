<?php

namespace App\Services\Ai;

use Closure;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves the AI writer from config('assistant.driver'), like
 * App\Services\Social\SocialProviderManager.
 *
 * - fake: FakeAiWriter (deterministic, no network).
 * - sdk: SdkAiWriter (laravel/ai; provider from AI_PROVIDER).
 */
class AiWriterManager
{
    /** @var (Closure(): AiWriter)|null */
    protected ?Closure $resolver = null;

    public function __construct(protected Container $container) {}

    public function writer(): AiWriter
    {
        if ($this->resolver !== null) {
            return ($this->resolver)();
        }

        return match ($driver = config('assistant.driver')) {
            'fake' => $this->container->make(FakeAiWriter::class),
            'sdk' => $this->container->make(SdkAiWriter::class),
            default => throw new InvalidArgumentException("Unsupported AI driver [{$driver}]."),
        };
    }

    /**
     * Override resolution (tests).
     *
     * @param  (Closure(): AiWriter)|null  $resolver
     */
    public function resolveUsing(?Closure $resolver): void
    {
        $this->resolver = $resolver;
    }
}
