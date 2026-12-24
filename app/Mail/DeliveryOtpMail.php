<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class DeliveryOtpMail extends Mailable
{
    use Queueable;

    // The plain code exists only in this email (never in the database).
    public function __construct(
        public int $transactionId,
        public string $code,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Safe Cart delivery confirmation code for transaction #{$this->transactionId}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.delivery-otp',
            with: [
                'transactionId' => $this->transactionId,
                'code' => $this->code,
            ],
        );
    }
}
