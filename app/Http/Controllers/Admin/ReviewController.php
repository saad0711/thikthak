<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ModerationNotAllowed;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ModerateReviewRequest;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * F10: the admin goes through reported reviews and keeps or hides each one.
 * Hidden reviews can be restored. Every decision goes in the moderation log.
 */
class ReviewController extends Controller
{
    private const TABS = ['reported', 'hidden', 'all'];

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'reported';

        $reviews = match ($tab) {
            'reported' => Review::query()->reported(),
            'hidden' => Review::query()->where('moderation_status', Review::HIDDEN),
            'all' => Review::query(),
        };

        return view('admin.reviews.index', [
            'tab' => $tab,
            'reviews' => $reviews
                ->with(['customer', 'providerProfile.user', 'photos', 'openReports.user'])
                ->latest()->latest('id')
                ->paginate(20)->withQueryString(),
            'reportedCount' => Review::query()->reported()->count(),
        ]);
    }

    public function moderate(ModerateReviewRequest $request, Review $review): RedirectResponse
    {
        try {
            $log = $review->moderate($request->user(), $request->action(), $request->validated('reason'));
        } catch (ModerationNotAllowed $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', $log->summary().'. The decision is in the moderation log.');
    }
}
