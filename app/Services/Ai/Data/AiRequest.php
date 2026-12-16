<?php

namespace App\Services\Ai\Data;

/**
 * One composer AI action, already validated. Everything in it belongs to the
 * current workspace (channels, brand profile).
 */
final readonly class AiRequest
{
    public const CAPTION = 'caption';

    public const REWRITE = 'rewrite';

    public const SHORTEN = 'shorten';

    public const HASHTAGS = 'hashtags';

    public const TRANSLATE = 'translate';

    public const VARIANTS = 'variants';

    public const ACTIONS = [self::CAPTION, self::REWRITE, self::SHORTEN, self::HASHTAGS, self::TRANSLATE, self::VARIANTS];

    public const TONES = ['professional', 'casual', 'friendly', 'witty'];

    /**
     * @param  array<int, ChannelTarget>  $channels  the target channel (shorten, an override tab) or every channel (variants)
     * @param  array{voice: string, audience: string, do_dont: string}|null  $brand
     */
    public function __construct(
        public string $action,
        public string $brief = '',
        public string $text = '',
        public ?string $tone = null,
        public ?string $language = null,
        public array $channels = [],
        public ?array $brand = null,
    ) {}

    public function channel(): ?ChannelTarget
    {
        return $this->channels[0] ?? null;
    }
}
