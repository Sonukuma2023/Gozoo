<?php

namespace App\Mail;

use App\Models\DieselDistributor;
use App\Models\DieselDriver;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DieselDriverCredentialsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public DieselDriver $driver,
        public DieselDistributor $distributor,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Welcome to GOZOO Diesel Fleet – {$this->distributor->company_name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.diesel-driver-credentials',
        );
    }
}
