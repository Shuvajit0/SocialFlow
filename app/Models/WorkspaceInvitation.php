<?php

namespace App\Models;

use App\Enums\WorkspaceRole;
use App\Models\Concerns\BelongsToWorkspace;
use Database\Factories\WorkspaceInvitationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * An email invitation to join a workspace. Only a sha256 hash of the token is
 * stored; the plain token exists only in the signed accept link.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $invited_by
 * @property string $email
 * @property WorkspaceRole $role
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property int|null $accepted_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WorkspaceInvitation extends Model
{
    /** @use HasFactory<WorkspaceInvitationFactory> */
    use BelongsToWorkspace, HasFactory;

    public const VALID_DAYS = 7;

    protected $fillable = ['email', 'role', 'expires_at'];

    protected function casts(): array
    {
        return [
            'role' => WorkspaceRole::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function normalizeEmail(string $email): string
    {
        return Str::lower(trim($email));
    }

    /**
     * Create an invitation (replacing any pending one for the same email in
     * that workspace). Returns the invitation and the plain token.
     *
     * @return array{0: self, 1: string}
     */
    public static function issue(Workspace $workspace, string $email, WorkspaceRole $role, ?User $inviter): array
    {
        $email = static::normalizeEmail($email);
        $token = Str::random(40);

        static::acrossWorkspaces()
            ->where('workspace_id', $workspace->id)
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->delete();

        $invitation = new self([
            'email' => $email,
            'role' => $role,
            'expires_at' => now()->addDays(self::VALID_DAYS),
        ]);
        $invitation->workspace_id = $workspace->id;
        $invitation->invited_by = $inviter?->id;
        $invitation->token_hash = static::hashToken($token);
        $invitation->save();

        return [$invitation, $token];
    }

    /**
     * The signed link sent by email. Expiry is checked against `expires_at`
     * (not baked into the signature), so an old link shows a clear message.
     */
    public function acceptUrl(string $token): string
    {
        return URL::signedRoute('invitations.show', ['invitation' => $this->id, 'token' => $token]);
    }

    /**
     * Find an invitation by id across workspaces, only if the token is its own.
     */
    public static function findWithToken(int|string $id, ?string $token): ?self
    {
        $invitation = static::acrossWorkspaces()->find($id);

        return $invitation !== null && $invitation->matchesToken($token) ? $invitation : null;
    }

    public function matchesToken(?string $token): bool
    {
        return is_string($token) && $token !== '' && hash_equals($this->token_hash, static::hashToken($token));
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function isAccepted(): bool
    {
        return $this->accepted_at !== null;
    }

    public function isFor(User $user): bool
    {
        return static::normalizeEmail($user->email) === $this->email;
    }

    /**
     * Not accepted and not expired.
     *
     * @param  Builder<static>  $query
     */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
