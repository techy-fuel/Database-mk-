@php($rtl = $language === 'ur')
<!DOCTYPE html>
<html lang="{{ $language }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<body style="margin:0;padding:24px 12px;background:#f4f4f6;color:#1a1a1a;font:16px/1.8 {{ $rtl ? "'Noto Naskh Arabic',Tahoma" : "'Noto Sans',Arial" }},sans-serif;text-align:{{ $rtl ? 'right' : 'left' }}">
<div style="max-width:600px;margin:0 auto;background:#ffffff;border-top:8px solid #d8a055">
    <div lang="ar" dir="rtl" style="padding:16px 24px;background:#1f4a5a;color:#ffffff;font-size:20px;text-align:center">معہد الخلیل الاسلامی</div>
    <div style="padding:24px;overflow-wrap:break-word">{!! nl2br(e($text)) !!}</div>
    <div style="padding:16px 24px;border-top:1px solid #e2e2e2;color:#555555;font-size:13px"><a href="{{ $link }}" style="color:#2b6b84">{{ __('messages.mail_unsubscribe', [], $language) }}</a></div>
</div>
</body>
</html>
