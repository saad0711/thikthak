<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Test checkout · ThikThak sandbox</title>
    @vite(['resources/css/app.css'])
</head>
{{-- F8: ThikThak's own sandbox checkout (the "test" gateway). It stands in for a
     hosted gateway page: no card details, no real money. It posts back to the
     same callback addresses a real gateway uses. --}}
<body class="min-h-screen bg-stone-100 font-sans text-stone-900 antialiased">
    <div class="mx-auto max-w-md px-4 py-12">
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-center text-sm font-medium text-amber-900">
            Test mode · no real money is moved
        </div>

        <div class="overflow-hidden rounded-2xl border border-stone-200 bg-white shadow-sm">
            <div class="bg-stone-800 px-6 py-4 text-white">
                <p class="text-xs uppercase tracking-wide text-stone-300">ThikThak sandbox gateway</p>
                <p class="mt-1 text-lg font-semibold">Pay {{ $payment->providerProfile->user->name }}</p>
            </div>

            <div class="space-y-4 px-6 py-5">
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-stone-500">For</dt><dd class="text-right font-medium">{{ $payment->booking->serviceRequest->service->name }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-stone-500">Transaction</dt><dd class="font-medium tabular-nums">{{ $payment->transaction_reference }}</dd></div>
                    <div class="flex justify-between gap-4 border-t border-stone-100 pt-2"><dt class="font-medium">Amount</dt><dd class="text-xl font-semibold tabular-nums">{{ $payment->amountLabel() }}</dd></div>
                </dl>

                <form method="POST" action="{{ route('payments.callback', 'success') }}">
                    @foreach ($fields as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <button type="submit" class="btn-primary w-full py-3 text-base">Pay {{ $payment->amountLabel() }}</button>
                </form>

                <div class="flex justify-between gap-3 text-sm">
                    <form method="POST" action="{{ route('payments.callback', 'fail') }}">
                        <input type="hidden" name="tran_id" value="{{ $payment->transaction_reference }}">
                        <button type="submit" class="text-rose-700 hover:underline">Simulate a failed payment</button>
                    </form>
                    <form method="POST" action="{{ route('payments.callback', 'cancel') }}">
                        <input type="hidden" name="tran_id" value="{{ $payment->transaction_reference }}">
                        <button type="submit" class="text-stone-600 hover:underline">Cancel</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</body>
</html>
