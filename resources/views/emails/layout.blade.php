{{--
    系統郵件唯一的版面：簡單樸素的單欄排版（標題、資料列、按鈕、結尾文字）。
    可設定的文字（$tpl）一律經 MailTemplates::html() 先跳脫 HTML，再轉換基本 Markdown（粗體、條列、小標）。
    郵件用戶端不支援外部樣式，樣式一律寫在 style 屬性。
--}}
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $tpl['subject'] }}</title>
</head>
<body style="margin: 0; padding: 0; background: #ffffff; color: #1f2937; font-family: -apple-system, 'Segoe UI', 'Microsoft JhengHei', 'PingFang TC', 'Noto Sans TC', Arial, sans-serif; font-size: 15px; line-height: 1.7;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse: collapse;">
        <tr>
            <td style="padding: 32px 20px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 560px; margin: 0 auto; border-collapse: collapse;">
                    <tr>
                        <td>
                            <h1 style="margin: 0 0 20px; font-size: 20px; font-weight: 600; line-height: 1.4; color: #111827;">@yield('heading')</h1>

                            @if ($tpl['intro'] !== '')
                                <div style="margin: 0 0 20px;">{{ \App\Services\Mail\MailTemplates::html($tpl['intro']) }}</div>
                            @endif

                            @yield('body')

                            @if (! empty($buttonUrl) && $tpl['button'] !== '')
                                <p style="margin: 24px 0 0;">
                                    <a href="{{ $buttonUrl }}" style="display: inline-block; padding: 8px 18px; border: 1px solid #1f2937; border-radius: 4px; color: #1f2937; text-decoration: none; font-size: 14px;">{{ $tpl['button'] }}</a>
                                </p>
                            @endif

                            @if ($tpl['outro'] !== '')
                                <div style="margin: 28px 0 0; padding-top: 16px; border-top: 1px solid #e5e7eb; font-size: 13px; color: #6b7280;">{{ \App\Services\Mail\MailTemplates::html($tpl['outro']) }}</div>
                            @endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
