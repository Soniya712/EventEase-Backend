<!-- resources/views/emails/venue-inquiry-confirmation.blade.php -->

@component('mail::message')
# Thank You for Your Inquiry!

Dear {{ $inquiry->full_name }},

Thank you for your interest in **{{ $venue->name }}**. We have received your inquiry and the venue owner will contact you shortly.

## Your Inquiry Details

**Venue:** {{ $venue->name }}
**Location:** {{ $venue->address }}, {{ $venue->city }}
**Your Message:**
{{ $inquiry->message }}

## What's Next?

1. The venue owner will review your inquiry
2. You'll receive a response within 24-48 hours
3. Feel free to reply to this email if you have any questions

@component('mail::button', ['url' => url('/venues/' . $venue->id)])
View Venue Details
@endcomponent

Best regards,
**{{ config('app.name') }} Team**

@component('mail::subcopy')
If you didn't submit this inquiry, please ignore this email.
@endcomponent
@endcomponent