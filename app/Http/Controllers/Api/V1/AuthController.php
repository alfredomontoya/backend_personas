<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\TokenService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function token(LoginRequest $request, TokenService $tokens): JsonResponse
    {
        $data = $request->validated();

        $user = User::query()->where('email', $data['email'])->first();

        // Mensaje genérico para no revelar si el correo existe.
        if (! $user || ! $user->activo || ! Hash::check($data['password'], $user->password)) {
            throw new AuthenticationException('Credenciales inválidas.');
        }

        $result = $tokens->issue($user, $data['device_name'], $data['abilities'] ?? []);

        return response()->json([
            'success' => true,
            'message' => 'Token emitido correctamente.',
            'data' => [
                'token_type' => 'Bearer',
                'access_token' => $result['token'],
                'abilities' => $result['abilities'],
                'expires_at' => $result['expires_at'],
                'user' => new UserResource($user),
            ],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Usuario autenticado.',
            'data' => new UserResource($request->user()),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Token revocado. La sesión se cerró correctamente.',
        ]);
    }
}
