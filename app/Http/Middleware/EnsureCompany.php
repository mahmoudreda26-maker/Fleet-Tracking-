<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Company\CompanyContext;
use App\Models\Company;

class EnsureCompany
{

    public function handle(
        Request $request,
        Closure $next
    ): Response {

        $user = $request->user();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        
        if (!$user->company_id) {
            return response()->json([
                'success' => false,
                'message' => 'Not found.',
            ], 404);
        }

        $company = Company::where('id', $user->company_id)
            ->where('is_active', true)
            ->first();

        if (!$company) {
            return response()->json([
                'success' => false,
                'message' => 'Not found.',
            ], 404);
        }

        $companyContext = app(CompanyContext::class);
        $companyContext->set($company->id);

        try {
            return $next($request);
        } catch (\Throwable $e) {
            $companyContext->clear();
            throw $e;
        } finally {
            $companyContext->clear();
        }
    }
}
