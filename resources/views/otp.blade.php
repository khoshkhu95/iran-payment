@php
    use Taha20\IranPayment\Support\Persian;
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>تأیید پرداخت اعتباری</title>
    <style>
        * { box-sizing: border-box; }

        body {
            margin: 0;
            min-height: 100vh;
            display: grid;
            place-items: center;
            padding: 24px;
            background: #f1f5f9;
            color: #0f172a;
            font-family: Vazirmatn, IRANSansX, IRANSans, "Segoe UI", Tahoma, system-ui, sans-serif;
        }

        .card {
            width: 100%;
            max-width: 420px;
            padding: 26px 22px;
            border-radius: 18px;
            background: #fff;
            border: 1px solid #e6e8ee;
            box-shadow: 0 20px 44px -28px rgba(15, 23, 42, .5);
        }

        .brand {
            width: 52px;
            height: 52px;
            margin: 0 auto 14px;
            display: grid;
            place-items: center;
            border-radius: 50%;
            font-size: 22px;
            font-weight: 800;
            color: {{ $color }};
            background: color-mix(in srgb, {{ $color }} 14%, #fff);
        }

        h1 {
            font-size: 16px;
            text-align: center;
            margin: 0 0 6px;
        }

        .lead {
            font-size: 12.5px;
            line-height: 1.9;
            color: #64748b;
            text-align: center;
            margin: 0 0 16px;
        }

        .lead b { color: #0f172a; }

        .summary {
            display: grid;
            gap: 8px;
            padding: 12px 14px;
            margin: 0 0 16px;
            border-radius: 12px;
            background: #f8fafc;
            border: 1px solid #e6e8ee;
            font-size: 12.5px;
        }

        .summary div {
            display: flex;
            justify-content: space-between;
            gap: 12px;
        }

        .summary span { color: #64748b; }
        .summary strong { font-weight: 700; }

        label {
            display: block;
            font-size: 12.5px;
            font-weight: 700;
            margin: 0 0 6px;
        }

        input[name="otp"] {
            width: 100%;
            padding: 13px 14px;
            border-radius: 11px;
            border: 1px solid #cbd5e1;
            background: #fff;
            color: #0f172a;
            font-family: inherit;
            font-size: 22px;
            font-weight: 700;
            letter-spacing: .35em;
            text-align: center;
            outline: none;
            transition: border-color .15s, box-shadow .15s;
        }

        input[name="otp"]:focus {
            border-color: {{ $color }};
            box-shadow: 0 0 0 3px color-mix(in srgb, {{ $color }} 18%, transparent);
        }

        button {
            width: 100%;
            margin-top: 14px;
            padding: 12px;
            border: 0;
            border-radius: 11px;
            background: {{ $color }};
            color: #fff;
            font-family: inherit;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }

        .note {
            font-size: 11.5px;
            line-height: 1.8;
            color: #64748b;
            text-align: center;
            margin: 14px 0 0;
        }

        @media (prefers-color-scheme: dark) {
            body { background: #0b1220; color: #e8eefc; }
            .card { background: #0f172a; border-color: #24334f; }
            .lead { color: #93a4bf; }
            .lead b { color: #e8eefc; }
            .summary { background: #111c33; border-color: #24334f; }
            .summary span, .note { color: #93a4bf; }
            input[name="otp"] { background: #0b1220; border-color: #2c3e5e; color: #e8eefc; }
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="brand" aria-hidden="true">ر</div>

        <h1>تأیید پرداخت اعتباری {{ $gatewayTitle }}</h1>

        <p class="lead">
            @if ($maskedPhone)
                رمز یکبارمصرف به شمارهٔ موبایل <b dir="ltr">{{ Persian::digits($maskedPhone) }}</b> پیامک شد.
            @else
                رمز یکبارمصرف به شمارهٔ موبایل ثبت‌شده در بانک پیامک شد.
            @endif
            رمز را وارد کنید تا خرید اقساطی نهایی شود.
        </p>

        <div class="summary">
            <div>
                <span>مبلغ قابل پرداخت</span>
                <strong>{{ $amount }}</strong>
            </div>
            <div>
                <span>تعداد اقساط</span>
                <strong>{{ Persian::digits((string) $months) }} قسط</strong>
            </div>
            <div>
                <span>شمارهٔ سفارش</span>
                <strong dir="ltr">{{ Persian::digits((string) $transaction->order_id) }}</strong>
            </div>
        </div>

        <form method="POST" action="{{ $action }}">
            @csrf
            <input type="hidden" name="order_id" value="{{ $transaction->order_id }}">
            <input type="hidden" name="uuid" value="{{ $transaction->uuid }}">

            <label for="iran-payment-otp">رمز یکبارمصرف (OTP)</label>
            <input
                id="iran-payment-otp"
                name="otp"
                type="text"
                inputmode="numeric"
                autocomplete="one-time-code"
                maxlength="10"
                required
                autofocus
                dir="ltr"
                placeholder="••••••"
            >

            <button type="submit">تأیید و ثبت خرید اقساطی</button>
        </form>

        <p class="note">
            اعتبار رمز یکبارمصرف ۲ دقیقه است. اگر رمز منقضی شد یا اشتباه وارد شد، پرداخت را دوباره از ابتدا شروع کنید.
        </p>
    </div>
</body>
</html>
