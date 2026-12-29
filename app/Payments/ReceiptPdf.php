<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Support\Pdf\SimplePdf;

/**
 * F8: lays out the PDF receipt for a paid (or refunded) payment.
 */
class ReceiptPdf
{
    private const TEAL = [0.059, 0.463, 0.431];

    private const INK = [0.11, 0.1, 0.09];

    private const MUTED = [0.47, 0.44, 0.42];

    private const WHITE = [1.0, 1.0, 1.0];

    private const LEFT = 56;

    private const RIGHT = 539;

    public function render(Payment $payment): string
    {
        $payment->loadMissing(['customer', 'providerProfile.user', 'booking.serviceRequest.service', 'refunds']);
        $booking = $payment->booking;
        $request = $booking->serviceRequest;
        $pdf = new SimplePdf;

        // Header band
        $pdf->rect(0, 0, 595.28, 100, self::TEAL)
            ->text(self::LEFT, 50, 'ThikThak', 24, true, self::WHITE)
            ->text(self::LEFT, 72, 'Trusted local services in Bangladesh', 9.5, false, [0.84, 0.95, 0.93])
            ->textRight(self::RIGHT, 50, 'PAYMENT RECEIPT', 12, true, self::WHITE)
            ->textRight(self::RIGHT, 70, (string) $payment->receipt_number, 10, false, self::WHITE);

        // Who paid whom
        $this->label($pdf, self::LEFT, 140, 'BILLED TO');
        $pdf->text(self::LEFT, 158, $payment->customer->name, 11.5, true)
            ->text(self::LEFT, 174, $payment->customer->email, 9.5, false, self::MUTED)
            ->text(self::LEFT, 188, (string) $payment->customer->phone, 9.5, false, self::MUTED);

        $this->label($pdf, 320, 140, 'SERVICE PROVIDER');
        $pdf->text(320, 158, $payment->providerProfile->user->name, 11.5, true)
            ->text(320, 174, (string) $payment->providerProfile->area_name, 9.5, false, self::MUTED);

        // Payment details
        $rows = [
            'Date paid' => $payment->settled_at?->format('j F Y, g:i a') ?? '-',
            'Payment method' => $payment->methodLabel(),
            'Transaction ID' => $payment->transaction_reference,
        ];
        if ($payment->gateway_reference) {
            $rows['Gateway reference'] = $payment->gateway_reference;
        }

        $y = 232;
        foreach ($rows as $label => $value) {
            $pdf->text(self::LEFT, $y, $label, 9.5, false, self::MUTED)->text(170, $y, $value, 9.5);
            $y += 17;
        }

        // What was paid for
        $y += 20;
        $pdf->rect(self::LEFT, $y, self::RIGHT - self::LEFT, 24, [0.96, 0.95, 0.94])
            ->text(self::LEFT + 10, $y + 16, 'Description', 9, true, self::MUTED)
            ->textRight(self::RIGHT - 10, $y + 16, 'Amount', 9, true, self::MUTED);

        $y += 46;
        $when = $booking->scheduled_start?->format('D, j M Y, g:i a') ?? 'time to be arranged';
        $pdf->text(self::LEFT + 10, $y, $request->service->name.' (booking #'.$booking->getKey().')', 10.5, true)
            ->textRight(self::RIGHT - 10, $y, $this->bdt((float) $booking->agreed_price), 10.5)
            ->text(self::LEFT + 10, $y + 15, $when.' - '.$request->area_name, 9, false, self::MUTED);

        if ((float) $booking->discount > 0) {
            $y += 34;
            $code = $booking->promoRedemption?->promoCode?->code;
            $pdf->text(self::LEFT + 10, $y, $code ? 'Discount (promo code '.$code.')' : 'Discount', 10)
                ->textRight(self::RIGHT - 10, $y, '-'.$this->bdt((float) $booking->discount), 10);
        }

        $y += 34;
        $pdf->line(self::LEFT, $y, self::RIGHT, $y);
        $y += 24;
        $pdf->text(320, $y, 'Total paid', 12, true)
            ->textRight(self::RIGHT - 10, $y, $this->bdt((float) $payment->amount), 14, true, self::TEAL);

        // Status stamp
        $refunded = $payment->status === PaymentStatus::Refunded;
        $stampColour = $refunded ? [0.43, 0.27, 0.75] : [0.08, 0.5, 0.24];
        $y += 46;
        $pdf->text(self::LEFT, $y, $refunded ? 'REFUNDED' : 'PAID', 20, true, $stampColour);
        if ($payment->isPartlyRefunded()) {
            $pdf->text(self::LEFT, $y + 18, $this->bdt($payment->refundedAmount()).' refunded: '.$payment->refunds->last()->reason, 9.5, false, self::MUTED);
        } elseif ($refunded && ($refund = $payment->refunds->last())) {
            $pdf->text(self::LEFT, $y + 18, 'Refunded on '.$refund->processed_at->format('j F Y').': '.$refund->reason, 9.5, false, self::MUTED);
        }

        // Footer
        $pdf->line(self::LEFT, 770, self::RIGHT, 770)
            ->text(self::LEFT, 790, 'Thank you for using ThikThak. Keep this receipt for your records.', 9, false, self::MUTED);
        if ($payment->gateway !== null) {
            $pdf->text(self::LEFT, 804, 'Sandbox payment: no real money was moved.', 9, false, self::MUTED);
        }

        return $pdf->output('ThikThak receipt '.$payment->receipt_number);
    }

    private function label(SimplePdf $pdf, float $x, float $y, string $text): void
    {
        $pdf->text($x, $y, $text, 8, true, self::MUTED);
    }

    private function bdt(float $amount): string
    {
        return 'BDT '.number_format($amount, 2);
    }
}
