@extends('layouts.app')

@section('title', 'Booking with '.$booking->providerProfile->user->name)

{{-- F7: one booking, with reschedule, cancel and book-again actions. --}}
@section('content')
    @php($serviceRequest = $booking->serviceRequest)

    <nav class="text-sm text-stone-500">
        <a href="{{ route('bookings.index') }}" class="hover:text-stone-800">My bookings</a> /
        <span class="text-stone-800">{{ $serviceRequest->service->name }}</span>
    </nav>

    <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="page-title">{{ $serviceRequest->service->name }} with {{ $booking->providerProfile->user->name }}</h1>
            <p class="mt-1 text-sm text-stone-600">{{ $booking->timeLabel() }}</p>
        </div>
        <div class="flex items-center gap-2">
            @if ($booking->is_late_cancellation)
                <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-sm font-medium text-amber-800">Late cancellation</span>
            @endif
            <x-status-badge :status="$booking->status" class="text-sm" />
        </div>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <section class="card">
                <h2 class="font-semibold">The job</h2>
                <p class="mt-2 whitespace-pre-line text-sm text-stone-700">{{ $serviceRequest->description }}</p>
                <p class="mt-3 text-xs text-stone-500">
                    {{ $serviceRequest->service->category->name }} · {{ $serviceRequest->area_name }} ·
                    <a href="{{ route('requests.show', $serviceRequest) }}" class="link">View the request</a>
                </p>
            </section>

            @if ($booking->status === \App\Enums\BookingStatus::Cancelled)
                <section class="card text-sm">
                    <h2 class="font-semibold">Cancelled</h2>
                    <p class="mt-2 text-stone-700">
                        By the {{ $booking->cancelledByLabel() }}
                        on {{ $booking->cancelled_at->format('j M Y, g:i a') }}.
                        @if ($booking->is_late_cancellation)
                            This was within {{ \App\Models\Booking::freeCancellationHours() }} hours of the start.
                        @endif
                    </p>
                    @if ($booking->cancel_reason)
                        <p class="mt-1 text-stone-600">"{{ $booking->cancel_reason }}"</p>
                    @endif
                </section>
            @else
                {{-- F15: job progress, the start code and confirming the job is done. --}}
                <section class="card" id="progress">
                    <h2 class="font-semibold">Job progress</h2>

                    @if ($booking->status->isActive() && $booking->status !== \App\Enums\BookingStatus::InProgress)
                        <div class="mt-3 rounded-lg border border-teal-200 bg-teal-50 px-4 py-3">
                            <p class="text-sm text-teal-900">Your start code</p>
                            <p class="mt-1 font-mono text-3xl font-bold tracking-[0.4em] text-teal-900">{{ $booking->start_code }}</p>
                            <p class="mt-1 text-xs text-teal-800">Give this code to {{ $booking->providerProfile->user->name }} when they arrive. They need it to start the job, so don't share it before then.</p>
                        </div>
                    @endif

                    <ol class="mt-4 space-y-3 border-l-2 border-teal-200 pl-4">
                        @foreach ($booking->timeline() as $step)
                            <li>
                                <p class="text-sm font-medium text-stone-900">{{ $step['label'] }}</p>
                                <p class="text-xs text-stone-500">{{ $step['at']->format('j M Y, g:i a') }}</p>
                                @if ($step['note'])
                                    <p class="mt-0.5 text-sm text-stone-700">"{{ $step['note'] }}"</p>
                                @endif
                            </li>
                        @endforeach
                    </ol>

                    @if ($booking->awaitsCustomerConfirmation())
                        <form method="POST" action="{{ route('bookings.confirm', $booking) }}" class="mt-4 rounded-lg bg-stone-50 p-4">
                            @csrf
                            <p class="text-sm text-stone-700">
                                Is the job done? Please confirm. If you don't, it confirms itself on
                                {{ $booking->autoConfirmsAt()->format('j M, g:i a') }}.
                            </p>
                            <button type="submit" class="btn-primary mt-3">Confirm the job is done</button>
                        </form>
                    @endif
                </section>
            @endif

            {{-- F8: pay for the job once the provider marks it done. --}}
            @if ($booking->status === \App\Enums\BookingStatus::Completed)
                @php($settled = $booking->settledPayment())
                @php($waiting = $booking->pendingPayment())
                <section class="card" id="payment">
                    <h2 class="font-semibold">Payment</h2>
                    @if ($settled)
                        <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-stone-700">
                            {{ $settled->amountLabel() }} · {{ $settled->methodLabel() }} · {{ $settled->settled_at->format('j M Y, g:i a') }}
                            <x-status-badge :status="$settled->status" />
                            @if ($settled->isPartlyRefunded())
                                <span class="text-xs text-violet-700">{{ \App\Support\Money::bdt($settled->refundedAmount()) }} refunded</span>
                            @endif
                        </p>
                        <div class="mt-4 flex flex-wrap items-center gap-3">
                            <a href="{{ route('payments.receipt', $settled) }}" class="btn-secondary">Download PDF receipt</a>
                            <a href="{{ route('payments.show', $settled) }}" class="link text-sm">View payment</a>
                        </div>
                    @else
                        @if ($waiting?->method === \App\Enums\PaymentMethod::Cash)
                            <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">
                                Waiting for {{ $booking->providerProfile->user->name }} to confirm your cash payment of {{ $waiting->amountLabel() }}.
                            </p>
                        @else
                            <p class="mt-1 text-sm text-stone-600">The job is done. Pay {{ $booking->payableLabel() }} online, or in cash to the provider.</p>
                        @endif

                        {{-- F9: apply a promo code before paying. --}}
                        @if ($booking->promoRedemption)
                            <p class="mt-3 rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                                Promo code <strong>{{ $booking->promoRedemption->promoCode->code }}</strong> applied:
                                {{ \App\Support\Money::bdt($booking->discount) }} off {{ $booking->priceLabel() }}.
                            </p>
                        @elseif ($booking->canApplyPromoCode())
                            <form method="POST" action="{{ route('bookings.promo.store', $booking) }}" class="mt-4 flex flex-wrap items-end gap-2">
                                @csrf
                                <div class="min-w-48 flex-1">
                                    <x-input label="Promo code" name="code" maxlength="40" placeholder="e.g. EID20" autocomplete="off" />
                                </div>
                                <button type="submit" class="btn-secondary">Apply</button>
                            </form>
                        @endif
                        <div class="mt-4 flex flex-wrap gap-3">
                            <form method="POST" action="{{ route('payments.store', $booking) }}">
                                @csrf
                                <input type="hidden" name="method" value="online">
                                <button type="submit" class="btn-primary">Pay {{ $booking->payableLabel() }} online</button>
                            </form>
                            @unless ($waiting?->method === \App\Enums\PaymentMethod::Cash)
                                <form method="POST" action="{{ route('payments.store', $booking) }}">
                                    @csrf
                                    <input type="hidden" name="method" value="cash">
                                    <button type="submit" class="btn-secondary">Pay in cash</button>
                                </form>
                            @endunless
                        </div>
                    @endif
                </section>
            @elseif ($booking->canBeCompleted())
                <section class="card text-sm">
                    <h2 class="font-semibold">Payment</h2>
                    <p class="mt-1 text-stone-600">You can pay once {{ $booking->providerProfile->user->name }} marks the job done.</p>
                </section>
            @endif

            {{-- F10: review the job once it is done, confirmed and paid. --}}
            @if ($booking->review)
                @php($review = $booking->review)
                <section class="card text-sm" id="review">
                    <h2 class="font-semibold">Your review</h2>
                    @if ($review->isHidden())
                        <p class="mt-2 rounded-lg bg-amber-50 px-3 py-2 text-amber-900">The ThikThak team has hidden this review, so other people can't see it.</p>
                    @endif
                    <p class="mt-2 text-stone-700">
                        Quality {{ $review->quality_score }}/5 · Punctuality {{ $review->punctuality_score }}/5 · Value {{ $review->value_score }}/5
                    </p>
                    @if ($review->comment)
                        <p class="mt-2 whitespace-pre-line text-stone-700">{{ $review->comment }}</p>
                    @endif
                    @include('reviews._photos')
                    @if ($review->provider_reply)
                        <p class="mt-3 rounded bg-teal-50 p-3"><strong>Reply from {{ $booking->providerProfile->user->name }}:</strong> {{ $review->provider_reply }}</p>
                    @endif
                </section>
            @elseif ($booking->canBeReviewed())
                <section class="card" id="review">
                    <h2 class="font-semibold">Rate {{ $booking->providerProfile->user->name }}</h2>
                    <form method="POST" action="{{ route('bookings.reviews.store', $booking) }}" enctype="multipart/form-data" class="mt-4 space-y-4">
                        @csrf
                        <div class="grid gap-4 sm:grid-cols-3">
                            @foreach (['quality_score' => 'Quality', 'punctuality_score' => 'Punctuality', 'value_score' => 'Value for money'] as $field => $label)
                                <x-select :label="$label" :name="$field" :options="[5 => '5 · Excellent', 4 => '4 · Good', 3 => '3 · OK', 2 => '2 · Poor', 1 => '1 · Bad']" placeholder="Choose" required />
                            @endforeach
                        </div>
                        <x-textarea label="Comment (optional)" name="comment" rows="3" maxlength="2000" />
                        <div>
                            <x-input label="Photos (optional)" name="photos[]" id="photos" type="file" multiple accept="image/jpeg,image/png,image/webp"
                                     :hint="'Up to '.config('thikthak.reviews.max_photos').' photos. JPG, PNG or WEBP, '.(config('thikthak.reviews.max_photo_kb') / 1024).' MB each.'" />
                            @foreach (collect($errors->get('photos'))->merge(collect($errors->get('photos.*'))->flatten())->unique() as $message)
                                <p class="field-error">{{ $message }}</p>
                            @endforeach
                        </div>
                        <button type="submit" class="btn-primary">Post review</button>
                    </form>
                </section>
            @elseif ($booking->status === \App\Enums\BookingStatus::Completed && ! $booking->customer_confirmed_at)
                <p class="text-sm text-stone-500">You can rate this job once you confirm it is done and pay for it.</p>
            @endif
        </div>

        <aside class="space-y-6">
            <section class="card">
                <dl class="space-y-3 text-sm">
                    <div>
                        <dt class="text-stone-500">Provider</dt>
                        <dd class="font-medium"><a href="{{ route('providers.show', $booking->providerProfile) }}" class="link">{{ $booking->providerProfile->user->name }}</a></dd>
                    </div>
                    <div>
                        <dt class="text-stone-500">When</dt>
                        @if ($booking->isScheduled())
                            <dd class="font-medium">{{ $booking->scheduled_start->format('l, j F Y') }}</dd>
                            <dd class="font-medium">{{ $booking->scheduled_start->format('g:i a') }} – {{ $booking->scheduled_end->format('g:i a') }} ({{ $booking->durationMinutes() }} min)</dd>
                        @else
                            <dd class="font-medium">{{ $booking->timeLabel() }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-stone-500">Price</dt>
                        <dd class="font-medium">{{ $booking->priceLabel() }}</dd>
                        @if ((float) $booking->discount > 0)
                            <dd class="text-emerald-700">− {{ \App\Support\Money::bdt($booking->discount) }} promo · you pay {{ $booking->payableLabel() }}</dd>
                        @endif
                    </div>
                    <div>
                        <dt class="text-stone-500">Booked</dt>
                        <dd class="font-medium">{{ $booking->created_at->format('j M Y, g:i a') }}</dd>
                    </div>
                </dl>
            </section>

            @if ($booking->canBeRescheduled())
                <a href="{{ route('bookings.edit', $booking) }}" class="{{ $booking->isScheduled() ? 'btn-secondary' : 'btn-primary' }} w-full">{{ $booking->isScheduled() ? 'Reschedule' : 'Pick a time' }}</a>
            @elseif ($booking->isUpcoming())
                <p class="text-xs text-stone-500">It's less than {{ \App\Models\Booking::freeCancellationHours() }} hours to the start, so this booking can't be moved any more.</p>
            @endif

            {{-- F12: chat with the provider about this job. --}}
            @include('conversations.partials.start', [
                'providerId' => $booking->providerProfile->user_id,
                'label' => 'Message '.$booking->providerProfile->user->name,
                'buttonClass' => 'btn-secondary w-full',
            ])

            @if ($booking->canBeCancelledBy(\App\Enums\UserRole::Customer))
                <form method="POST" action="{{ route('bookings.cancel', $booking) }}" class="card space-y-3"
                      onsubmit="return confirm('Cancel this booking?')">
                    @csrf
                    <h2 class="font-semibold">Cancel this booking</h2>
                    @if (! $booking->isScheduled())
                        <p class="text-sm text-stone-600">Free, since no time is set yet.</p>
                    @elseif ($booking->isNoShow())
                        <p class="text-sm text-stone-600">Free, because the job hasn't started and its booked time has passed.</p>
                    @elseif ($booking->isInFreeCancellationWindow())
                        <p class="text-sm text-stone-600">Free until {{ $booking->scheduled_start->copy()->subHours(\App\Models\Booking::freeCancellationHours())->format('D, j M \a\t g:i a') }}.</p>
                    @else
                        <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">It's less than {{ \App\Models\Booking::freeCancellationHours() }} hours to the start, so this will be marked as a late cancellation.</p>
                    @endif
                    <x-textarea label="Reason (optional)" name="cancel_reason" rows="2" maxlength="500" />
                    <button type="submit" class="btn-danger w-full">Cancel booking</button>
                </form>
            @endif

            @unless ($booking->isUpcoming())
                <a href="{{ route('bookings.again', $booking) }}" class="btn-primary w-full">Book again</a>
            @endunless

            {{-- F19: Dispute & complaint resolution --}}
            @if ($openDispute = $booking->openDispute())
                <section class="card border-rose-200 bg-rose-50/60 text-sm">
                    <h2 class="font-semibold text-rose-900">Dispute #{{ $openDispute->id }} ({{ $openDispute->status->label() }})</h2>
                    <p class="mt-1 text-xs text-rose-800">Payout is frozen while an admin reviews this ticket.</p>
                    <a href="{{ route('disputes.show', $openDispute) }}" class="link mt-2 inline-block text-xs">View dispute &amp; evidence &rarr;</a>
                </section>
            @elseif ($booking->canRaiseDisputeBy(auth()->user()))
                <a href="{{ route('bookings.disputes.create', $booking) }}" class="btn-secondary w-full text-rose-700 hover:bg-rose-50">
                    Raise a dispute
                </a>
            @endif
        </aside>
    </div>
@endsection
