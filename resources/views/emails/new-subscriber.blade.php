<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.55;">
    <h2 style="margin-bottom: 12px;">{{ $addressChanged ? 'Updated postal address' : 'New subscriber' }}</h2>

    <p>{{ $addressChanged ? 'Please send the Legacy Journal to the address below instead.' : 'Please send them a copy of the Legacy Journal.' }}</p>

    <ul>
        <li><strong>Name:</strong> {{ $subscription->user->name }}</li>
        <li><strong>Email:</strong> {{ $subscription->user->email }}</li>
        <li><strong>Postal address:</strong> {{ $subscription->formattedAddress() }}</li>
        @if ($subscription->shipping_phone)
            <li><strong>Phone:</strong> {{ $subscription->shipping_phone }}</li>
        @endif
    </ul>

    <p><a href="{{ rtrim(config('app.url'), '/') }}/admin/subscriptions">Open subscribers in the dashboard</a></p>
</body>
</html>
