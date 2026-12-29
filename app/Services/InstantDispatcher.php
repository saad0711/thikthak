<?php

namespace App\Services;

use App\Enums\DispatchOfferStatus;
use App\Enums\ServiceRequestMode;
use App\Enums\ServiceRequestStatus;
use App\Exceptions\NoProviderAvailable;
use App\Models\ProviderProfile;
use App\Models\Service;
use App\Models\ServiceRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

/**
 * F6 Instant Service Booking: sends an urgent job to the best-matched online
 * providers nearby, a few at a time.
 *
 *  1. start():   creates the customer's request and sends the first batch.
 *  2. advance(): once a batch's time is up (or everyone in it declined), sends
 *                the next batch. When nobody is left inside the current search
 *                radius, the radius widens to the next step. When nobody is
 *                left at all, the request expires.
 *  3. A provider accepts with DispatchOffer::accept(), which locks the request
 *     so only one provider can win.
 *
 * advance() runs from the `instant:advance` command every minute, and also
 * whenever the customer's waiting page or a provider's offers page loads.
 */
class InstantDispatcher
{
    private readonly SmartMatcher $matcher;

    public function __construct(?SmartMatcher $matcher = null)
    {
        $this->matcher = $matcher ?? app(SmartMatcher::class);
    }

    /**
     * Business rule: one open urgent job per customer, service and area. Asking
     * again returns the job already waiting (its wasRecentlyCreated is false).
     *
     * @param  array{description: string, area_name: string}  $job
     */
    public function start(User $customer, Service $service, array $job): ServiceRequest
    {
        // Close a waiting job whose time has run out, so it doesn't block a new one.
        $waiting = $this->waitingJob($customer, $service, $job['area_name']);
        if ($waiting !== null) {
            $this->advance($waiting);
        }

        return DB::transaction(function () use ($customer, $service, $job) {
            // Two clicks at the same moment: the second waits here, then finds the first one's job.
            User::query()->whereKey($customer->getKey())->lockForUpdate()->first();

            return $this->waitingJob($customer, $service, $job['area_name'])
                ?? $this->createJob($customer, $service, $job);
        });
    }

    private function waitingJob(User $customer, Service $service, string $area): ?ServiceRequest
    {
        return ServiceRequest::query()
            ->where('customer_id', $customer->getKey())
            ->where('service_id', $service->getKey())
            ->where('area_name', $area)
            ->where('request_mode', ServiceRequestMode::Instant->value)
            ->where('status', ServiceRequestStatus::Open->value)
            ->latest('id')
            ->first();
    }

    /**
     * @param  array{description: string, area_name: string}  $job
     */
    private function createJob(User $customer, Service $service, array $job): ServiceRequest
    {
        [$latitude, $longitude] = config("thikthak.areas.{$job['area_name']}");
        $candidates = $this->candidates($latitude, $longitude, $service->id);

        if ($candidates->isEmpty()) {
            throw NoProviderAvailable::for($service->name, $job['area_name']);
        }

        $prices = $candidates->map(fn (array $c) => (float) $c['profile']->priceFor($service));

        $request = new ServiceRequest([
            'service_id' => $service->id,
            'title' => Str::limit('Urgent: '.$service->name.' in '.$job['area_name'], 120, ''),
            'description' => $job['description'],
            // The price is set by whoever accepts; until then, the range nearby.
            'budget_min' => $prices->min(),
            'budget_max' => $prices->max(),
            'deadline' => today()->toDateString(),
            'area_name' => $job['area_name'],
        ]);
        $request->customer()->associate($customer);
        $request->request_mode = ServiceRequestMode::Instant;
        $request->save();

        $this->sendNextBatch($request);

        return $request;
    }

    /**
     * Expire offers whose time is up and, if nobody is still deciding, send
     * the next batch. Does nothing once the job is taken, cancelled or expired.
     */
    public function advance(ServiceRequest $request): void
    {
        if (! $request->isInstant() || $request->status !== ServiceRequestStatus::Open) {
            return;
        }

        DB::transaction(function () use ($request) {
            $locked = ServiceRequest::query()->whereKey($request->getKey())->lockForUpdate()->first();
            if ($locked === null || $locked->status !== ServiceRequestStatus::Open) {
                return;
            }

            $locked->dispatchOffers()
                ->where('status', DispatchOfferStatus::Pending->value)
                ->where('expires_at', '<=', now())
                ->update(['status' => DispatchOfferStatus::Expired->value]);

            if ($locked->dispatchOffers()->live()->exists()) {
                return;
            }

            if ($this->sendNextBatch($locked) === 0) {
                $locked->cancel_reason = 'No provider accepted in time.';
                $locked->transitionTo(ServiceRequestStatus::Expired);
            }
        });

        $request->refresh();
    }

    /**
     * Advance every instant job still waiting (the scheduled command).
     */
    public function advanceAll(): int
    {
        $waiting = ServiceRequest::query()
            ->where('request_mode', ServiceRequestMode::Instant->value)
            ->where('status', ServiceRequestStatus::Open->value)
            ->get();

        $waiting->each(fn (ServiceRequest $request) => $this->advance($request));

        return $waiting->count();
    }

    /**
     * Business rule: the customer can cancel until a provider accepts.
     */
    public function cancel(ServiceRequest $request): void
    {
        DB::transaction(function () use ($request) {
            $locked = ServiceRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== ServiceRequestStatus::Open) {
                throw new LogicException('A provider has already accepted this job, so cancel the booking instead.');
            }

            $locked->cancel('Cancelled before any provider accepted.');
        });

        $request->refresh();
    }

    /**
     * Send the next batch of offers. Returns how many were sent (0 = nobody left).
     */
    public function sendNextBatch(ServiceRequest $request): int
    {
        $alreadyOffered = $request->dispatchOffers()->pluck('provider_profile_id')->all();
        $candidates = $this->candidates((float) $request->latitude, (float) $request->longitude, $request->service_id, $alreadyOffered);

        if ($candidates->isEmpty()) {
            return 0;
        }

        // Search the nearest ring first; widen only when nobody is left in it.
        $radius = collect(config('thikthak.instant.radius_steps_km'))
            ->first(fn (int $step) => $candidates->contains(fn (array $c) => $c['distance'] <= $step));

        $batch = $candidates
            ->filter(fn (array $c) => $c['distance'] <= $radius)
            ->sortByDesc('score')
            ->take((int) config('thikthak.instant.batch_size'))
            ->values();

        $attempt = (int) $request->dispatchOffers()->max('attempt_number') + 1;
        $now = CarbonImmutable::now();
        $expires = $now->addMinutes((int) config('thikthak.instant.offer_minutes'));

        foreach ($batch as $index => $candidate) {
            $request->dispatchOffers()->create([
                'provider_profile_id' => $candidate['profile']->getKey(),
                'matching_weights_id' => $candidate['weights_id'],
                'attempt_number' => $attempt,
                'rank' => $index + 1,
                'match_score' => $candidate['score'],
                'distance_km' => $candidate['distance'],
                'sent_at' => $now,
                'expires_at' => $expires,
            ]);
        }

        // F11: tell each of them; they only have a few minutes to answer.
        DB::afterCommit(fn () => $batch->each(fn (array $candidate) => app(NotificationDispatcher::class)->send(
            $candidate['profile']->user,
            'instant.offered',
            "Urgent job: {$request->service->name} in {$request->area_name}. The first provider to accept gets it.",
            route('provider.instant.index', absolute: false),
        )));

        return $batch->count();
    }

    /**
     * Who could take the job now: verified, active and online providers who
     * offer the service, whose own travel radius reaches the job, inside the
     * widest search radius, and not busy with another booking at that time.
     * Ranked by F18 SmartMatcher using the admin-configured MatchingWeights.
     *
     * @param  array<int, int>  $exclude  provider profile ids already offered this job
     * @return Collection<int, array{profile: ProviderProfile, distance: float, score: float, weights_id: int}>
     */
    public function candidates(float $latitude, float $longitude, int $serviceId, array $exclude = []): Collection
    {
        $maxRadius = (float) max(config('thikthak.instant.radius_steps_km'));
        $busyFrom = CarbonImmutable::now();

        return $this->matcher
            ->rankAt($latitude, $longitude, $serviceId, $exclude, $maxRadius)
            ->reject(fn (array $c) => $this->isBusy($c['profile'], $busyFrom))
            ->values();
    }

    /**
     * Already booked between now and the end of an instant job started now.
     */
    private function isBusy(ProviderProfile $profile, CarbonImmutable $from): bool
    {
        $until = $from->addMinutes((int) config('thikthak.instant.arrival_minutes') + $profile->slot_minutes);

        return $profile->bookings()->active()->overlapping($from, $until)->exists();
    }
}
