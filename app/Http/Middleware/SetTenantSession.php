<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetTenantSession
{
    public function handle(Request $request, Closure $next): Response
    {
        // 如果使用者已登入，且 Session 裡還沒有 tenant_id
        if (auth()->check() && !session()->has('tenant_id')) {
            $user = auth()->user();
            
            // 寫入 tenant_id 到 Session
            if ($user->tenant_id) {
                session(['tenant_id' => $user->tenant_id]);
            }
            
            // 順便處理 current_shop_id（如果你有這個欄位）
            if ($user->current_shop_id) {
                session(['current_shop_id' => $user->current_shop_id]);
            }
        }

        return $next($request);
    }
}