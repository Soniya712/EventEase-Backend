<!-- resources/views/emails/venue-inquiry-notification.blade.php -->

@component('mail::message')
# New Venue Inquiry

Hello **{{ $venue->owner->name }}**,

You have received a new inquiry for your venue **{{ $venue->name }}**.

## Inquiry Details

**From:** {{ $inquiry->full_name }}
**Email:** {{ $inquiry->email }}
**Contact:** {{ $inquiry->contact }}
**Date:** {{ $inquiry->created_at->format('F j, Y, g:i a') }}

**Message:**
{{ $inquiry->message }}

@component('mail::button', ['url' => url('/dashboard/venues/' . $venue->id . '/inquiries')])
View All Inquiries
@endcomponent

Best regards,
**{{ config('app.name') }} Team**
@endcomponent
