<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $subject }}</title>
</head>
<body style="margin:0;padding:0;background:#f1f8f4;font-family:Arial,'Noto Sans Bengali',sans-serif;color:#102f3a;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f8f4;padding:24px 12px;">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border:1px solid #dcece0;border-radius:16px;">
<tr><td style="background:#07655d;color:#ffffff;padding:18px 24px;border-radius:16px 16px 0 0;font-size:18px;font-weight:bold;">{{ $appName }}</td></tr>
<tr><td style="padding:24px;">
<h1 style="margin:0 0 12px;font-size:20px;line-height:1.4;">{{ $headline }}</h1>
<p style="margin:0 0 12px;font-size:15px;line-height:1.7;">{{ $body }}</p>
@if ($referenceHint)
<p style="margin:0 0 16px;font-size:14px;color:#475569;">{{ $referenceHint }}</p>
@endif
<p style="margin:20px 0;"><a href="{{ $actionUrl }}" style="display:inline-block;background:#07655d;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:10px;">{{ $actionLabel }}</a></p>
<p style="margin:16px 0 0;font-size:13px;line-height:1.6;color:#475569;">{{ $privacyNote }}</p>
</td></tr>
<tr><td style="padding:16px 24px;border-top:1px solid #dcece0;font-size:12px;color:#64748b;">{{ $footer }}</td></tr>
</table>
</td></tr>
</table>
</body>
</html>
