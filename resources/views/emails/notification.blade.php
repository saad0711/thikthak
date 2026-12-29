<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><title>ThikThak notification</title></head>
<body style="font-family: Arial, sans-serif; color: #222; line-height: 1.5;">
    <h2>{{ $notification->title() }}</h2>
    <p>{{ $notification->body }}</p>
    <p style="color:#666;font-size:12px;">{{ $notification->sent_at?->format('d M Y, h:i A') }}</p>
    <p><a href="{{ $notification->url ? url($notification->url) : route('notifications.index') }}">Open ThikThak</a></p>
</body>
</html>
