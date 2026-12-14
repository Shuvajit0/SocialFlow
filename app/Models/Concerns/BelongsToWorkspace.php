<?php

namespace App\Models\Concerns;

use App\Models\Scopes\WorkspaceScope;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Makes a model tenant-owned.
 *
 * - Adds the fail-closed WorkspaceScope global scope.
 * - On create, always forces `workspace_id` to the current workspace (any value
 *   in the input is overwritten). Keep `workspace_id` out of `$fillable`.
 * - With no current workspace, `workspace_id` must be set explicitly (for example
 *   through `$workspace->channels()->create()` or a factory), otherwise creating throws.
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope(new WorkspaceScope);

        static::creating(function (self $model): void {
            $current = app(CurrentWorkspace::class);

            if ($current->has()) {
                $model->setAttribute('workspace_id', $current->id());

                return;
            }

            if ($model->getAttribute('workspace_id') === null) {
                throw new LogicException(sprintf(
                    'Cannot create [%s] without a workspace: set CurrentWorkspace or workspace_id explicitly.',
                    static::class,
                ));
            }
        });
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Explicitly opt out of tenant scoping (console commands, scheduler jobs).
     *
     * @param  Builder<static>  $query
     */
    public function scopeAcrossWorkspaces(Builder $query): void
    {
        $query->withoutGlobalScope(WorkspaceScope::class);
    }

    /**
     * Queue jobs restore models (SerializesModels) outside any request, usually
     * with no current workspace. The fail-closed scope would then hide the row
     * and the job would fail with ModelNotFoundException, so restoration must
     * never apply WorkspaceScope. The job must set CurrentWorkspace itself
     * before running further scoped queries.
     *
     * @param  array<int, mixed>|int|string  $ids
     * @return Builder<static>
     */
    public function newQueryForRestoration($ids)
    {
        return $this->newQueryWithoutScopes()->whereKey($ids);
    }
}
