<?php

namespace App\Mail;

use App\Models\Venue;
use App\Models\VenueInquiry;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class VenueInquiryNotification extends Mailable
{
    use Queueable, SerializesModels;

    public $inquiry;
    public $venue;

    public function __construct(VenueInquiry $inquiry, Venue $venue)
    {
        $this->inquiry = $inquiry;
        $this->venue = $venue;
    }

    public function build()
    {
        return $this->subject('New Venue Inquiry - ' . $this->venue->name)
                    ->markdown('emails.venue-inquiry-notification');
    }
}