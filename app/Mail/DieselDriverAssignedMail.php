<?php

namespace App\Mail;

use App\Models\DieselDistributor;
use App\Models\DieselDriver;
use App\Models\DieselOrder;
use App\Models\DieselVehicle;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DieselDriverAssignedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public DieselDriver $driver,
        public DieselDistributor $distributor,
        public DieselOrder $order,
        public DieselVehicle $vehicle,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "New Diesel Delivery Assigned: {$this->order->order_number}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.diesel-driver-assigned',
        );
    }
}
