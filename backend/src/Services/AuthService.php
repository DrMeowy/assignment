<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Validator;
use App\Repositories\UserRepository;

final class AuthService
{
    public function __construct(
        private readonly Auth $auth,
        private readonly UserRepository $userRepo,
        private readonly CartService $cartService,
    ) {
    }

    /** @return array<string, mixed> */
    public function register(Request $request): array
    {
        $body = $request->json();
        $email = Validator::email($body['email'] ?? '');
        $password = Validator::password($body['password'] ?? '', 8);
        $displayName = Validator::string($body['display_name'] ?? '', 'Display name', 2, 60);

        if ($this->userRepo->findByEmail($email) !== null) {
            throw HttpException::conflict('An account with this email already exists.', 'EMAIL_TAKEN', ['field' => 'email']);
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $userId = $this->userRepo->create($email, $hash, $displayName);

        $this->auth->createSession($userId, $request);
        $this->cartService->mergeGuestCartIntoUser($request, $userId);

        $user = $this->userRepo->findPublicById($userId);
        return [
            'user' => $user,
            'wishlist_count' => 0,
        ];
    }

    /** @return array<string, mixed> */
    public function login(Request $request): array
    {
        $body = $request->json();
        $email = Validator::email($body['email'] ?? '');
        $password = (string) ($body['password'] ?? '');

        $user = $this->userRepo->findByEmail($email);
        if ($user === null || !password_verify($password, (string) $user['password_hash'])) {
            throw HttpException::unauthorized('Invalid email or password.', 'INVALID_CREDENTIALS');
        }

        $userId = (int) $user['id'];
        $this->auth->createSession($userId, $request);
        $this->cartService->mergeGuestCartIntoUser($request, $userId);

        return [
            'user' => $this->userRepo->findPublicById($userId),
            'wishlist_count' => $this->userRepo->countWishlist($userId),
        ];
    }

    public function logout(Request $request): void
    {
        $this->auth->destroySession($request);
    }

    /** @return array<string, mixed>|null */
    public function me(Request $request): ?array
    {
        $user = $this->auth->resolveUser($request);
        if ($user === null) {
            return null;
        }
        $uid = (int) $user['id'];
        unset($user['session_id']);
        return [
            'user' => $user,
            'wishlist_count' => $this->userRepo->countWishlist($uid),
        ];
    }
}
