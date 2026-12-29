<?php

namespace App\Support;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Errors in Khmer and English instead of the pages of Laravel. The words are "error_…" in lang/*.json.
 * When the app itself is broken or closed, views/errors is used: it needs no session, database or build.
 */
class ErrorPage
{
    private const PAGES = [403, 404, 419, 429, 500, 503];

    public static function respond(Response $response, Throwable $error, Request $request): Response
    {
        $inApp = $request->hasHeader('X-Inertia');
        $status = $response->getStatusCode();

        // Someone was working in the app and their login ended. Say so on the login page.
        if ($error instanceof AuthenticationException && $inApp && $response instanceof RedirectResponse && $request->hasSession()) {
            return $response->withErrors(['server' => $request->isMethod('GET') ? 'signed_out' : 'signed_out_unsaved'])->setStatusCode(303);
        }

        // Developers still get the details of a crash.
        if (! in_array($status, self::PAGES, true) || ($status === 500 && config('app.debug'))) {
            return $response;
        }

        if (! $request->isMethod('GET')) {
            // Go back to the form with a message, so what was typed is kept.
            return $inApp && $request->hasSession()
                ? redirect()->back(303)->withErrors(['server' => (string) $status])
                : $response;
        }

        if ($status >= 500 && ! $inApp) {
            return $response;
        }

        try {
            return Inertia::render('Error', ['status' => $status, 'locale' => app()->getLocale()])->toResponse($request)->setStatusCode($status);
        } catch (Throwable $broken) {
            report($broken);

            return $response;
        }
    }
}
