<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Services\HomeBlockService;

final class HomeController
{
    public function __construct(private readonly HomeBlockService $homeService)
    {
    }

    public function layout(Request $request): void
    {
        Response::data($this->homeService->getLayout());
    }

    public function navigation(Request $request): void
    {
        Response::data($this->homeService->getNavigation());
    }

    public function footer(Request $request): void
    {
        Response::data($this->homeService->getFooter());
    }

    public function block(Request $request): void
    {
        $key = $request->param('blockKey');
        Response::data($this->homeService->resolveBlock($key));
    }

    public function namedBlock(string $blockKey): void
    {
        Response::data($this->homeService->resolveBlock($blockKey));
    }
}
