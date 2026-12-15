<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * When PILOT_EVAL_ENABLED=true and a facilitator has locked the browser session
 * for a respondent handoff, block all non-respondent authenticated routes (403)
 * so the respondent cannot inspect facilitator panels, mode mappings, or live
 * adaptive weights via Browser Back, direct URL, or DevTools fetch.
 *
 * Production default (PILOT_EVAL_ENABLED=false) returns immediately with zero impact.
 */
class EnforcePilotRespondentLock
{
    private const ALLOWED_LOCKED_PATHS = [
        'internal/pilot-eval/respondent',
        'internal/pilot-eval/recommend',
        'internal/pilot-eval/interact',
        'internal/pilot-eval/step-draft',
        'internal/pilot-eval/responses',
        'internal/pilot-eval/unlock',
        'internal/pilot-eval/facilitator',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('recommendation.pilot_eval.enabled', false)) {
            return $next($request);
        }

        if (! $request->hasSession()) {
            return $next($request);
        }

        $pilotSession = $request->session()->get('pilot_eval_session');
        if (! is_array($pilotSession) || empty($pilotSession['locked_for_respondent'])) {
            return $next($request);
        }

        $path = ltrim($request->path(), '/');
        if (in_array($path, self::ALLOWED_LOCKED_PATHS, true)) {
            return $next($request);
        }

        abort(403, 'Sesi perangkat sedang terkunci untuk evaluasi responden.');
    }
}
