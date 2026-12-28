<?php

namespace App\Modules\Companies\Http;

use App\Modules\Companies\Services\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureCompanyContext
{
    public function __construct(private readonly CompanyContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->context->current() !== null) {
            return $next($request);
        }

        // Never carry on in another company by itself. The lost choice stays until the person is sent to
        // choose again; forgetting it earlier would open their only other company at the next page.
        abort_if($request->hasHeader('X-Livewire') || $request->expectsJson(), 403);
        $this->context->forget();

        return redirect()->route('companies.choose');
    }
}
