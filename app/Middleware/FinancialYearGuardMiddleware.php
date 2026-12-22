<?php
namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\FinancialYearService;

/**
 * Financial Year Read-Only Lock Guard Middleware
 *
 * Blocks mutating requests (POST/PUT/DELETE or create/edit/delete paths)
 * when the user's active session Financial Year is CLOSED or CLOSING_IN_PROGRESS.
 */
class FinancialYearGuardMiddleware
{
    public function handle(Request $request): void
    {
        $companyId = Session::getCompanyId();
        $fyId = Session::getFinancialYearId();
        if (!$companyId || !$fyId) {
            return;
        }

        $fy = FinancialYearService::getById($companyId, $fyId);
        if (!$fy || !FinancialYearService::isLocked($fy)) {
            return;
        }

        $uri = $request->getUri();
        $method = strtoupper($request->getMethod());
        $isMutationMethod = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);
        $isMutationGet = ($method === 'GET') && (
            str_contains($uri, '/create') ||
            str_contains($uri, '/edit/') ||
            str_contains($uri, '/delete/')
        );

        if (!$isMutationMethod && !$isMutationGet) {
            return;
        }

        $msg = "Financial Year {$fy['fy_name']} is CLOSED (Read-Only). Switch to an open Financial Year to create or modify transactions.";
        if ($request->isAjax() || str_starts_with($uri, '/api/')) {
            Response::error($msg, ['financial_year_closed' => true, 'fy_name' => $fy['fy_name']], 403);
        }

        Session::flash('danger', $msg);
        $ref = $_SERVER['HTTP_REFERER'] ?? '';
        if ($ref !== '' && str_starts_with($ref, url())) {
            header('Location: ' . $ref);
            exit;
        }
        Response::redirect('/dashboard');
    }
}
