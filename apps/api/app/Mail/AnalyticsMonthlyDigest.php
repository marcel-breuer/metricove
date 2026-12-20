<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AnalyticsMonthlyDigest extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, array<string, mixed>> $sections */
    public function __construct(public readonly string $period, public readonly array $sections) {}

    public function build(): self
    {
        return $this->subject('Your Metricove monthly review: '.$this->period)
            ->text('emails.analytics-monthly-digest');
    }
}
