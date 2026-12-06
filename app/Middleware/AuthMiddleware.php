<?php
namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\UserSessionService;

class AuthMiddleware
{
    public function handle(Request $request): void
    {
        if (!Session::isAuthenticated()) {
            if ($request->isAjax() || str_starts_with($request->getUri(), '/api/')) {
                Response::error('Authentication required. Please log in.', [], 401);
            }
            Session::flash('warning', 'Please login to access your account.');
            Response::redirect('/login');
        }

        // Verify user account is still active and session has not been remotely revoked
        $userId = Session::getUserId();
        if ($userId) {
            $check = UserSessionService::validateActiveSession($userId);
            if (!$check['valid']) {
                Session::destroy();
                Session::start();
                $reason = $check['reason'] ?: 'Your session has expired. Please log in again.';
                if ($request->isAjax() || str_starts_with($request->getUri(), '/api/')) {
                    Response::error($reason, [], 401);
                }
                Session::flash('danger', $reason);
                Response::redirect('/login');
            }
        }
    }
}
