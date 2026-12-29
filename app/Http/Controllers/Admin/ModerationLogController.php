<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ModerationAction;
use Illuminate\View\View;

/**
 * F20: every moderation action, with the admin who took it and when.
 */
class ModerationLogController extends Controller
{
    public function __invoke(): View
    {
        return view('admin.moderation.index', [
            'actions' => ModerationAction::query()
                ->with(['admin', 'target', 'review.providerProfile.user'])
                ->latest()
                ->latest('id')
                ->paginate(25),
        ]);
    }
}
