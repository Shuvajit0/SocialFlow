<?php

namespace App\Support;

use App\Models\Workspace;

/**
 * Holds the workspace (tenant) the current request or job is acting for.
 *
 * Registered as a scoped singleton, so it is reset between requests and
 * between queued jobs. Workspace-scoped models are fail-closed: when no
 * workspace is set here, their queries return no rows.
 */
class CurrentWorkspace
{
    protected ?int $id = null;

    public function set(Workspace|int|null $workspace): void
    {
        $this->id = $workspace instanceof Workspace ? $workspace->getKey() : $workspace;
    }

    public function id(): ?int
    {
        return $this->id;
    }

    public function has(): bool
    {
        return $this->id !== null;
    }

    public function clear(): void
    {
        $this->id = null;
    }

    public function get(): ?Workspace
    {
        return $this->id === null ? null : Workspace::find($this->id);
    }

    /**
     * Run the callback with the given workspace as current, then restore the previous one.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Workspace|int $workspace, callable $callback): mixed
    {
        $previous = $this->id;
        $this->set($workspace);

        try {
            return $callback();
        } finally {
            $this->id = $previous;
        }
    }
}
