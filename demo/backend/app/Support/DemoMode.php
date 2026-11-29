<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * One place to answer "are we the public demo?" and to hold the copy every
 * guard shows. The middleware, the Filament panel and the custom settings
 * pages all read from here so the wording never drifts.
 */
class DemoMode
{
    public const ADMIN_MESSAGE = 'This is a read-only demo. Create, edit, delete and save actions are disabled. The demo data is restored automatically every night.';

    public const API_MESSAGE = 'This is a read-only demo. This action is disabled and the demo data is restored automatically every night.';

    public const BANNER_TITLE = 'You are exploring the SkillForge demo';

    public const BANNER_BODY = 'Everything you see is sample data. Sign in with one of the demo accounts to explore the student, instructor and admin areas — changes are disabled and the demo resets every night.';

    /**
     * Actions disabled in the Filament panel. These are the default names
     * Filament gives to the write actions used across the resources, plus the
     * named actions on the approval and payment screens.
     */
    public const ADMIN_WRITE_ACTIONS = [
        'create',
        'edit',
        'save',
        'delete',
        'deleteAny',
        'forceDelete',
        'forceDeleteAny',
        'restore',
        'restoreAny',
        'replicate',
        'approve',
        'reject',
        'publish',
        'unpublish',
        'markAsPaid',
        'mark_as_paid',
        'markCanceled',
        'resync',
        'resyncSelected',
        'refund',
        'send',
        'resend',
        'assign',
        'close',
        'archive',
        'import',
        'export',
        'attach',
        'detach',
        'upload',
    ];

    /**
     * API writes that remain available so the storefront can still be tried
     * as a visitor: cart, wishlist, a review, free enrollment, lesson
     * progress and marking notifications read. They only touch rows that are
     * wiped by the nightly reset.
     */
    private const ALLOWED_API_WRITES = [
        '#^cart(/.*)?$#',
        '#^wishlist(/.*)?$#',
        '#^coupon(-apply)?$#',
        '#^courses/[^/]+/enroll$#',
        '#^courses/[^/]+/quiz/attempts$#',
        '#^review$#',
        '#^lessons/[^/]+/progress$#',
        '#^notifications(/.*)?$#',
    ];

    public static function enabled(): bool
    {
        return (bool) config('demo.enabled', false);
    }

    public static function isWriteMethod(string $method): bool
    {
        return in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    /**
     * Whether a state-changing API request is part of the interactive demo.
     */
    public static function allowsApiWrite(Request $request): bool
    {
        $path = trim($request->path(), '/');

        // The API is mounted at /api/v1; match against the route part only.
        $path = preg_replace('#^api/v\d+/#', '', $path) ?? $path;

        foreach (self::ALLOWED_API_WRITES as $pattern) {
            if (preg_match($pattern, $path) === 1) {
                return true;
            }
        }

        return false;
    }

    public static function resetTime(): string
    {
        return (string) config('demo.reset_at', '03:00');
    }
}
