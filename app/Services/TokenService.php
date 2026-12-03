<?php

namespace App\Services;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

final class TokenService
{
    private const DEFAULT_TTL_MINUTES = 43200; // 30 días

    private const SERVICE_TTL_MINUTES = 525600; // 365 días

    /**
     * Emite un token con las abilities permitidas para el rol.
     *
     * @param  list<string>  $requestedAbilities
     * @return array{token: string, abilities: list<string>, expires_at: string, token_id: int}
     */
    public function issue(
        User $user,
        string $deviceName,
        array $requestedAbilities = [],
        ?int $expiresInMinutes = null
    ): array {
        if (! $user->activo) {
            throw new AuthorizationException('El usuario está inactivo.');
        }

        $allowed = $user->abilitiesForRole();

        $abilities = $requestedAbilities === []
            ? $allowed
            : array_values(array_unique(array_intersect($allowed, $requestedAbilities)));

        if ($abilities === []) {
            throw ValidationException::withMessages([
                'abilities' => 'Las abilities solicitadas no están permitidas para este usuario.',
            ]);
        }

        $ttl = $expiresInMinutes ?? $this->ttlForRole($user->role);
        $expiresAt = Carbon::now()->addMinutes($ttl);

        $newToken = $user->createToken($deviceName, $abilities, $expiresAt);

        return [
            'token' => $newToken->plainTextToken,
            'abilities' => $abilities,
            'expires_at' => $expiresAt->toIso8601String(),
            'token_id' => $newToken->accessToken->getKey(),
        ];
    }

    private function ttlForRole(Rol $role): int
    {
        if ($role === Rol::Service) {
            return (int) config('tokens.service_expiration_minutes', self::SERVICE_TTL_MINUTES);
        }

        return (int) config('tokens.default_expiration_minutes', self::DEFAULT_TTL_MINUTES);
    }
}
