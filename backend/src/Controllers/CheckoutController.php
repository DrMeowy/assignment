<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\CheckoutService;

final class CheckoutController
{
    public function __construct(
        private readonly CheckoutService $checkoutService,
        private readonly Auth $auth,
    ) {
    }

    public function preview(Request $request): void
    {
        $this->auth->requireUser($request);
        $body = $request->json();
        $pm = (string) ($body['payment_method'] ?? 'card');
        $coupon = isset($body['coupon_code']) ? (string) $body['coupon_code'] : null;
        Response::data($this->checkoutService->preview($request, $pm, $coupon));
    }

    public function createOrder(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $body = $request->json();
        $pm = (string) ($body['payment_method'] ?? 'card');
        $coupon = isset($body['coupon_code']) ? (string) $body['coupon_code'] : null;
        $billingEmail = isset($body['billing_email']) ? (string) $body['billing_email'] : null;
        $idempotencyKey = $request->header('idempotency-key') ?? (isset($body['idempotency_key']) ? (string) $body['idempotency_key'] : null);

        $order = $this->checkoutService->createOrder($request, $user, $pm, $coupon, $billingEmail, $idempotencyKey);
        Response::data($order, 201);
    }

    public function pay(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        $orderNumber = $request->param('orderNumber');
        $body = $request->json();
        $outcome = (string) ($body['simulation_outcome'] ?? 'approve');
        $threeDsAction = isset($body['three_ds_action']) ? (string) $body['three_ds_action'] : null;

        Response::data($this->checkoutService->processPayment($orderNumber, (int) $user['id'], $outcome, $threeDsAction));
    }

    public function cancel(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        Response::data($this->checkoutService->cancelOrder($request->param('orderNumber'), (int) $user['id']));
    }

    public function restoreCart(Request $request): void
    {
        $user = $this->auth->requireUser($request);
        Response::data($this->checkoutService->restoreOrderToCart($request, $request->param('orderNumber'), (int) $user['id']));
    }
}
