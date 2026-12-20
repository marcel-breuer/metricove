<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class NotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $summary) {}

    public function build(): self
    {
        return $this->subject('Metricove notification')
            ->text('emails.notification')
            ->with(['summary' => $this->summary]);
    }
}
