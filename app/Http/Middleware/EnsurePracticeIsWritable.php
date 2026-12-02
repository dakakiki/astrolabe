<?php

namespace App\Http\Middleware;

use App\Support\Subscription\SubscriptionRefusal;
use App\Support\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A practice without a plan after its trial or paid period is read-only (docs/spec/07):
 * it can be viewed, exported and deleted, but not changed. Reads pass; any other method
 * gets 403 `practice_read_only`. The export, the deletion and the terms sit outside this
 * group in routes/api.php; the person's own settings opt out with withoutMiddleware.
 */
class EnsurePracticeIsWritable
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && $this->current->get()?->subscription()->isReadOnly()) {
            throw SubscriptionRefusal::readOnly();
        }

        return $next($request);
    }
}
