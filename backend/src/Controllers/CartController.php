<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Services\CartService;

final class CartController
{
    public function __construct(private readonly CartService $cartService)
    {
    }

    public function show(Request $request): void
    {
        Response::data($this->cartService->getCartPayload($request));
    }

    public function addItem(Request $request): void
    {
        $body = $request->json();
        $offerId = (int) ($body['offer_id'] ?? 0);
        $quantity = (int) ($body['quantity'] ?? 1);
        if ($offerId <= 0) {
            throw HttpException::unprocessable('A valid offer_id is required.', 'INVALID_OFFER');
        }
        Response::data($this->cartService->addItem($request, $offerId, $quantity), 201);
    }

    public function updateItem(Request $request): void
    {
        $itemId = (int) $request->param('itemId');
        $body = $request->json();
        $quantity = (int) ($body['quantity'] ?? 1);
        Response::data($this->cartService->updateItemQuantity($request, $itemId, $quantity));
    }

    public function removeItem(Request $request): void
    {
        $itemId = (int) $request->param('itemId');
        Response::data($this->cartService->removeItem($request, $itemId));
    }

    public function clear(Request $request): void
    {
        Response::data($this->cartService->clear($request));
    }

    public function validateCoupon(Request $request): void
    {
        $body = $request->json();
        $code = trim((string) ($body['code'] ?? ''));
        $cart = $this->cartService->getCartPayload($request);
        $result = $this->cartService->evaluateCoupon($code, (int) $cart['subtotal_cents']);
        Response::data($result);
    }
}
