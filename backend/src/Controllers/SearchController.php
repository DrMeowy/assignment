<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Request;
use App\Core\Response;
use App\Services\SearchService;

final class SearchController
{
    public function __construct(
        private readonly SearchService $searchService,
        private readonly Auth $auth,
    ) {
    }

    public function search(Request $request): void
    {
        $user = $this->auth->resolveUser($request);
        $q = $request->queryString('q', '') ?? '';
        $limit = min(48, max(1, $request->queryInt('limit', 20)));
        Response::data($this->searchService->search($q, $limit, $user ? (int) $user['id'] : null, true));
    }

    public function suggest(Request $request): void
    {
        $q = $request->queryString('q', '') ?? '';
        Response::data($this->searchService->suggest($q));
    }

    public function trending(Request $request): void
    {
        $limit = min(20, max(1, $request->queryInt('limit', 8)));
        Response::data(['queries' => $this->searchService->getTrendingQueries($limit)]);
    }
}
