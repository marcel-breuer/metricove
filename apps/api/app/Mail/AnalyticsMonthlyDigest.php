<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AnalyticsMonthlyDigest extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, array{current: int|float|string, previous: int|float|string, delta: int|float, percent_delta: float|null}> $sections */
    public function __construct(public readonly string $period, public readonly array $sections) {}

    public function build(): self
    {
        return $this->subject('Your Metricove monthly review: '.$this->period)
            ->text('emails.analytics-monthly-digest');
    }
}
