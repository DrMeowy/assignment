<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\AuthService;

final class AuthController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly Auth $auth,
    ) {
    }

    public function register(Request $request): void
    {
        Response::data($this->authService->register($request), 201);
    }

    public function login(Request $request): void
    {
        Response::data($this->authService->login($request));
    }

    public function logout(Request $request): void
    {
        $this->authService->logout($request);
        Response::data(['logged_out' => true]);
    }

    public function me(Request $request): void
    {
        Response::data($this->authService->me($request));
    }

    public function requireAuthenticated(Request $request): array
    {
        return $this->auth->requireUser($request);
    }
}
