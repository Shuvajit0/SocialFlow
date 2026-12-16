<?php

namespace App\Support;

use App\Models\Workspace;

/**
 * The workspace's AI settings, stored in `workspaces.settings.ai`.
 *
 * - enabled: the composer AI helper is available (default on). Off hides the
 *   AI panel and /ai/compose answers 403.
 */
final readonly class AiSettings
{
    public function __construct(public bool $enabled = true) {}

    public static function fromWorkspace(?Workspace $workspace): self
    {
        $data = (array) ((($workspace?->settings) ?? [])['ai'] ?? []);

        return new self(enabled: (bool) ($data['enabled'] ?? true));
    }

    /**
     * @return array{enabled: bool}
     */
    public function toArray(): array
    {
        return ['enabled' => $this->enabled];
    }

    public function saveTo(Workspace $workspace): void
    {
        $workspace->settings = [...($workspace->settings ?? []), 'ai' => $this->toArray()];
        $workspace->save();
    }
}
