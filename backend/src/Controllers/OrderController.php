<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\OrderService;

final class OrderController
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly Auth $auth,
    ) {
    }

    public function index(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $page = max(1, $request->queryInt('page', 1));
        $perPage = min(50, max(1, $request->queryInt('per_page', 10)));
        Response::data($this->orderService->listForUser((int) $user['id'], $page, $perPage));
    }

    public function show(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        Response::data($this->orderService->getDetail($request->param('orderNumber'), (int) $user['id']));
    }

    public function reveal(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $keys = $this->orderService->revealItemKeys(
            $request->param('orderNumber'),
            (int) $request->param('itemId'),
            (int) $user['id'],
            $request->ip()
        );
        Response::data(['keys' => $keys]);
    }

    public function review(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $body = $request->json();
        $res = $this->orderService->submitReview(
            $request->param('orderNumber'),
            (int) $request->param('itemId'),
            (int) $user['id'],
            (int) ($body['rating'] ?? 0),
            (string) ($body['comment'] ?? '')
        );
        Response::data($res, 201);
    }
}
