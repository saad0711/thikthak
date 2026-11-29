<?php

namespace App\Http\Controllers;

use App\Models\VerificationRequest;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

class VerificationDocumentController extends Controller
{
    public function show(VerificationRequest $verificationRequest, string $document): Response
    {
        $this->authorize('view', $verificationRequest);
        abort_unless(in_array($document, ['nid_front', 'nid_back', 'extra_document'], true), 404);
        $path = $verificationRequest->{$document.'_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }
}
