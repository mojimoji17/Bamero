# BAMERO — Test Evidence Log

فرمت اجباری هر آزمون طبق AGENTS.md §6:
Input / Action / Expected / Actual / Evidence

## T-001 — Real Zibal sandbox: create transaction (`/v1/request`)

- **Input:** `POST https://gateway.zibal.ir/v1/request` با بدنه `{"merchant":"zibal","amount":150000,"callbackUrl":"https://bamero.example.com/wp-json/bamero-zibal/v1/callback","orderId":"TEST-EVIDENCE-001","description":"Bamero CI sandbox transaction","mobile":"09120000000"}`
- **Action:** اجرای واقعی با curl از sandbox اجرا، تاریخ `2026-11-29T02:14:23Z` (طبق بند 4 AGENTS.md: تست با `merchant="zibal"` پیش از merchant واقعی)
- **Expected:** HTTP 200 و `result: 100` همراه `trackId`
- **Actual:** `{"message":"success","result":100,"trackId":4943408749}` — HTTP 200
- **Evidence:** خروجی کامل در همین سند؛ در CI نیز job ‏`zibal-sandbox-smoke` همین آزمون را در هر اجرا تکرار و اگر `result:100` نباشد FAIL می‌کند.

## T-002 — Real Zibal sandbox: verify روی تراکنش پرداخت‌نشده (`/v1/verify`)

- **Input:** `{"merchant":"zibal","trackId":4943408749}`
- **Action:** اجرای واقعی curl، `2026-11-29T02:14:35Z`
- **Expected:** `result: 202` (payment failed / هنوز پرداخت نشده)
- **Actual:** `{"message":"transaction failed","result":202}` — HTTP 200
- **Evidence:** تأیید رفتار رسمی: بدون پرداخت واقعی، verify هرگز `100/201` نمی‌دهد؛ مبنای `verify_succeeded()` در کد.

## T-003 — Real Zibal sandbox: inquiry همان تراکنش (`/v1/inquiry`) — اثبات قاعده «result inquiry ≠ وضعیت پرداخت»

- **Input:** `{"merchant":"zibal","trackId":4943408749}`
- **Action:** اجرای واقعی curl، همان لحظه T-002
- **Expected:** `result: 100` (موفق بودن *خودِ فراخوانی inquiry*) و `status: -1` (در انتظار پرداخت)، `refNumber: null`, `paidAt: null`
- **Actual:** `{"message":"success","result":100,"refNumber":null,"paidAt":null,"status":-1,"amount":150000,"orderId":"TEST-EVIDENCE-001",...}`
- **Evidence:** این پاسخِ واقعی، قاعده بند 4 AGENTS.md را علمی اثبات می‌کند: `result=100` به معنای پرداخت نیست؛ فقط `status=1` وضعیت پرداخت را نشان می‌دهد. همین payload واقعی به‌صورت fixture در `tests/Unit/ZibalClientTest.php::test_inquiry_is_paid_ignores_result_and_requires_status_1` قفل شده است.

## T-004 — Local CI-equivalent runs (Step 1)

- **Input:** کل کد `wp-content/` و `tests/` (۲۲ فایل PHP)
- **Action:** `php -l` روی همه فایل‌ها؛ `php vendor/bin/phpstan analyse` (level 6)؛ `php vendor/bin/phpunit --testsuite unit`؛ `composer validate --strict --no-check-publish`
- **Expected:** صفر خطا و OK شدن تمام تست‌ها
- **Actual:** `php -l` روی ۲۲ فایل: `errors: 0`؛ PHPStan: `[OK] No errors`؛ PHPUnit: `OK (52 tests, 127 assertions)`؛ composer: `./composer.json is valid`
- **Evidence:** اجرای واقعی CI روی `main` @ `df64413` — ‏`run 46771205520`، هر ۴ job موفق و خروجی PHPUnit دقیقاً `OK (52 tests, 127 assertions)`: https://github.com/mojimoji17/Bamero/actions/runs/46771205520

> **اصلاحیه (ممیزی ۲۰۲۶-۱۲-۰۱):** این بند پیش‌تر `OK (23 tests, 52 assertions)` را گزارش می‌کرد؛ رقمی مربوط به زمانی که فقط `ZibalClientTest` وجود داشت. اعداد بالا از لاگ واقعی CI و اجرای محلی خوانده شده‌اند، نه از حافظه.

## T-005 — شکستگی Runtime Loading (B-01) و اثبات رگرسیونی بودن تست

- **Input:** نبودِ `require` برای `Bamero\Commerce\RialConverter` در entrypoint پلاگین (وضعیت پیش از کامیت `41594c2`)
- **Action:** (۱) اجرای کامل `composer check` روی کد اصلاح‌شده؛ (۲) حذف موقت خط `require` (موتانت اول) و اجرای `PluginBootstrapTest`؛ (۳) حذف موقت `bamero-commerce/bamero-commerce.php` (موتانت دوم) و اجرای همان تست؛ (۴) بازگرداندن هر دو
- **Expected:** (۱) سبز؛ (۲) و (۳) باید شکست بخورند دقیقاً با پیام gap؛ (۴) دوباره سبز
- **Actual:** (۱) `OK (52 tests, 127 assertions)`؛ (۲) `FAILURES! Tests: 3, Assertions: 22, Failures: 1` با پیام `RUNTIME GAP — Bamero\Commerce\RialConverter -> .../bamero-commerce/includes/RialConverter.php referenced by .../PaymentProcessor.php`؛ (۳) `PLUGIN BOOTSTRAP GAP: plugin bamero-commerce has includes/*.php but no top-level PHP entry file`؛ (۴) `OK (52 tests, 127 assertions)`
- **Evidence:** کامیت `41594c2` (رفع) و `a72a4b7` (تست‌های رگرسیونی)؛ اجرای CI `run 46771205520`. **بدون این تست، CI سبز بود در حالی که checkout در WordPress واقعی هرگز کار نمی‌کرد.**

## منابع معتبر (برای تصمیم‌های API/امنیت)

1. مستندات رسمی زیبال و پنل: https://zibal.ir و https://help.zibal.ir — قرارداد endpointها با سورس مرجع `abbasudo/laravel-zibal` (github.com/abbasudo/laravel-zibal) و **تراکنش‌های واقعی T-001..T-003** سه‌سو‌گیری شده است.
2. AGENTS.md v2.1.0 §2/§4 — معماری قفل‌شده و قواعد result/status.
3. SECURITY.md — قواعد امنیتی الزامی.
