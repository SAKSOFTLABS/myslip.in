<?php
namespace App\Middleware;

use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\PermissionService;

/**
 * Route-level RBAC Authorization Middleware
 *
 * Usage in routes/web.php:
 *   PermissionMiddleware::require('sales.create')
 *   PermissionMiddleware::requireAny(['reports.view_sales', 'reports.view'])
 */
class PermissionMiddleware
{
    /**
     * Require a single permission key (e.g. 'sales.create')
     */
    public static function require(string $permission): callable
    {
        return static function (Request $request) use ($permission): void {
            if (!PermissionService::can(null, $permission)) {
                self::deny($request, "You do not have permission to perform this action ({$permission}).");
            }
        };
    }

    /**
     * Require at least one of the listed permission keys
     */
    public static function requireAny(array $permissions): callable
    {
        return static function (Request $request) use ($permissions): void {
            if (!PermissionService::canAny(null, $permissions)) {
                self::deny($request, 'You do not have permission to access this resource.');
            }
        };
    }

    /**
     * Emit consistent HTTP 403 JSON or HTML response
     */
    public static function deny(Request $request, string $message = 'Access Denied'): void
    {
        $uri = $request->getUri();
        $isApiOrAjax = $request->isAjax()
            || str_starts_with($uri, '/api/')
            || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');

        if ($isApiOrAjax) {
            Response::error($message, [], 403);
        }

        // Render clean 403 error view inside the app shell if authenticated, else standalone
        http_response_code(403);
        $errorView = dirname(__DIR__) . '/Views/errors/403.php';
        if (file_exists($errorView)) {
            $errorMessage = $message;
            $pageTitle = 'Access Denied';
            require $errorView;
            exit;
        }

        Response::abort(403, $message);
    }
}
