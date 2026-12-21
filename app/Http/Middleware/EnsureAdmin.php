<?php

namespace App\Http\Middleware;

use App\Services\BudgetRoleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Admin-only pages and APIs: the same privileged users who may use the GL Actual Template. */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! BudgetRoleService::isPrivilegedUserAccount($request->user(), $request)) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json(['status' => 'error', 'message' => 'ไม่มีสิทธิ์ในการเข้าถึงฟังก์ชันนี้'], 403);
            }

            return redirect()->route('budget_list');
        }

        return $next($request);
    }
}
