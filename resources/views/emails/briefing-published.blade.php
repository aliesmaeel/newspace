<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.55;">
    <h2 style="margin-bottom: 12px;">{{ $briefing->title }}</h2>
    <p>{{ $briefing->briefing_month->format('F Y') }}</p>

    <p>Your new monthly industry briefing is ready.</p>
    <p><a href="{{ rtrim(config('app.url'), '/') }}/subscription">Read it on the website</a></p>

    <p>Thank you,<br>{{ config('brand.name') }}</p>
</body>
</html>
