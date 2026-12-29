<?php

namespace App\Http\Controllers;

use App\Models\Dispute;
use App\Models\DisputeEvidence;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * F19: Serves private dispute evidence files only to the involved parties and admins.
 */
class DisputeEvidenceController extends Controller
{
    public function show(Dispute $dispute, DisputeEvidence $evidence): StreamedResponse
    {
        abort_unless((int) $evidence->dispute_id === (int) $dispute->id, 404);
        Gate::authorize('view', $dispute);
        abort_unless(Storage::disk('local')->exists($evidence->file_path), 404);

        return Storage::disk('local')->response($evidence->file_path, $evidence->original_name ?? basename($evidence->file_path));
    }
}
