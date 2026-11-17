Hello {{ $request->name }},

Thank you for asking to join {{ config('app.name') }}.
@if ($request->status === 'waitlisted')

We have placed your request on our waitlist. {{ $request->decision_reason }}
We will email you as soon as a place opens up.
@else

We are not able to offer you a membership at the moment. {{ $request->decision_reason }}
You are welcome to apply again later.
@endif

The {{ config('app.name') }} team
