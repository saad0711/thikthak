<?php

namespace App\Http\Controllers\Provider;

use App\Enums\QuotationStatus;
use App\Enums\QuoteItemType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quotations\StoreQuotationRequest;
use App\Http\Requests\Quotations\UpdateQuotationRequest;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\Services\NotificationDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * F5: Providers submit, revise, withdraw and track their quotations.
 */
class QuotationController extends Controller
{
    public function index(Request $request): View
    {
        $profile = $request->user()->providerProfile;
        $status = QuotationStatus::tryFrom((string) $request->query('status'));

        $quotations = $profile->quotations()
            ->with(['serviceRequest.service.category', 'serviceRequest.customer', 'items'])
            ->withStatus($status)
            ->latest()
            ->paginate(10)
            ->withQueryString();

        return view('provider.quotations.index', [
            'profile' => $profile,
            'quotations' => $quotations,
            'currentStatus' => $status,
        ]);
    }

    public function create(ServiceRequest $serviceRequest): View
    {
        Gate::authorize('create', [Quotation::class, $serviceRequest]);

        return view('provider.quotations.create', [
            'serviceRequest' => $serviceRequest->load(['service.category', 'customer']),
            'itemTypes' => QuoteItemType::cases(),
        ]);
    }

    public function store(StoreQuotationRequest $request, ServiceRequest $serviceRequest): RedirectResponse
    {
        $quotation = Quotation::submit(
            $serviceRequest,
            $request->user()->providerProfile,
            $request->safe()->only(['duration_hours', 'valid_until', 'notes']),
            $request->validated('items'),
        );

        // F11: tell the customer a new quotation has arrived.
        app(NotificationDispatcher::class)->send(
            $serviceRequest->customer,
            'quotation.received',
            $request->user()->name.' quoted '.$quotation->totalLabel().' for "'.$serviceRequest->title.'".',
            route('requests.show', $serviceRequest, false),
        );

        return redirect()
            ->route('provider.jobs.show', $serviceRequest)
            ->with('status', "Quotation submitted ({$quotation->totalLabel()}). The customer can now review your bid.");
    }

    public function edit(Quotation $quotation): View
    {
        Gate::authorize('update', $quotation);

        return view('provider.quotations.edit', [
            'quotation' => $quotation->load(['items', 'serviceRequest.service.category', 'serviceRequest.customer']),
            'serviceRequest' => $quotation->serviceRequest,
            'itemTypes' => QuoteItemType::cases(),
        ]);
    }

    public function update(UpdateQuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        $quotation = $quotation->revise(
            $request->safe()->only(['duration_hours', 'valid_until', 'notes']),
            $request->validated('items'),
        );

        return redirect()
            ->route('provider.jobs.show', $quotation->service_request_id)
            ->with('status', "Quotation revised ({$quotation->totalLabel()}).");
    }

    public function withdraw(Quotation $quotation): RedirectResponse
    {
        Gate::authorize('withdraw', $quotation);

        $quotation->withdraw();

        return redirect()
            ->route('provider.quotations.index')
            ->with('status', 'Your quotation has been withdrawn.');
    }
}
