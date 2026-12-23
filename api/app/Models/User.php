<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Contracts\Attachable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasAttachments;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements Attachable, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasAttachments, HasFactory, HasRoles, Notifiable;

    /** Roles and permissions are stored for the Passport `api` guard. */
    protected string $guard_name = 'api';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    /**
     * Revokes every access token (and its refresh tokens), optionally keeping one, and ends the browser sessions
     * on the login page, which would otherwise hand out new tokens straight away.
     */
    public function revokeSessions(?string $exceptTokenId = null): void
    {
        $ids = $this->tokens()->when($exceptTokenId, fn ($q) => $q->where('id', '!=', $exceptTokenId))->pluck('id');

        RefreshToken::query()->whereIn('access_token_id', $ids)->update(['revoked' => true]);
        Token::query()->whereIn('id', $ids)->update(['revoked' => true]);
        $this->endWebSessions();
    }

    /** Deletes the account's sessions on the API's login page. */
    public function endWebSessions(): void
    {
        DB::table(config('session.table'))->where('user_id', $this->getKey())->delete();
    }

    public function isSuperadmin(): bool
    {
        return $this->hasRole(config('access.superadmin_role'));
    }
}
