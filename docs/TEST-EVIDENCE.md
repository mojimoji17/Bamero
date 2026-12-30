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

- **Input:** نبودِ `require` برای `Bamero\Commerce\RialConverter` در entrypoint پلاگین (وضعیت پیش از PR #4)
- **Action:** (۱) اجرای کامل `composer check` روی کد اصلاح‌شده؛ (۲) حذف موقت خط `require` (موتانت اول) و اجرای `PluginBootstrapTest`؛ (۳) حذف موقت `bamero-commerce/bamero-commerce.php` (موتانت دوم) و اجرای همان تست؛ (۴) بازگرداندن هر دو
- **Expected:** (۱) سبز؛ (۲) و (۳) باید شکست بخورند دقیقاً با پیام gap؛ (۴) دوباره سبز
- **Actual:** (۱) `OK (52 tests, 127 assertions)`؛ (۲) `FAILURES! Tests: 3, Assertions: 22, Failures: 1` با پیام `RUNTIME GAP — Bamero\Commerce\RialConverter -> .../bamero-commerce/includes/RialConverter.php referenced by .../PaymentProcessor.php`؛ (۳) `PLUGIN BOOTSTRAP GAP: plugin bamero-commerce has includes/*.php but no top-level PHP entry file`؛ (۴) `OK (52 tests, 127 assertions)`
- **Evidence:** PR #4، کامیت squash `df64413` روی `main`؛ اجرای CI `run 46771205520` (هر ۴ job سبز، `OK (52 tests, 127 assertions)`). **بدون این تست، CI سبز بود در حالی که checkout در WordPress واقعی هرگز کار نمی‌کرد.**

> ⚠️ اصلاح دقت (ممیزی ۲۰۲۶-۱۲-۰۱): نسخهٔ قبلی این بند کامیت‌های شاخهٔ feature (`41594c2`، `a72a4b7`) را ارجاع می‌داد. چون PR #4 با squash ادغام شد، این SHAها در `main` قابل ردیابی نیستند (`git merge-base --is-ancestor 41594c2 main` → false). مرجع معتبر، PR #4 و کامیت squash آن است.

## T-006 — اندازه‌گیری پوشش تست (C-01)

- **Input:** اجرای CI روی PR #5 با درایور `pcov` و `--coverage-text` (پیش از این `coverage: none` بود و هیچ عددی وجود نداشت)
- **Action:** خواندن لاگ واقعی job «PHPUnit (unit + coverage)» در `run 46774157802`
- **Expected:** گزارش پوشش چاپ شود؛ صرفاً *اندازه‌گیری* شود، **آستانه رد نشود** (baseline وجود ندارد و ساختن عدد قراردادی نقض بند ۶ AGENTS.md است)
- **Actual:** `Classes: 14.29% (1/7)` · `Methods: 48.39% (15/31)` · **`Lines: 36.51% (115/315)`**
- **Evidence:** https://github.com/mojimoji17/Bamero/actions/runs/46774157802 (job PHPUnit)

### تفکیک پوشش از همان لاگ

| کلاس | Lines | وضعیت |
|---|---|---|
| `Bamero\Zibal\ZibalClient` | `100.00% (44/44)` | ✅ کامل |
| `Bamero\Theme\ThemeMetadata` | `96.00% (24/25)` | ✅ |
| `Bamero\Commerce\RialConverter` | `94.12% (16/17)` | ✅ |
| `Bamero\Zibal\PaymentProcessor` | `91.18% (31/34)` | ✅ |
| `Bamero\Zibal\ZibalGateway` | **بدون هیچ خط پوششی** | ❌ لایه امنیتی پرداخت — شامل H-01 |
| `Bamero\Zibal\WooOrderGatewayAdapter` | **بدون هیچ خط پوششی** | ❌ تنها پل واقعی به WooCommerce |
| `Bamero\Zibal\CurlTransport` | **بدون هیچ خط پوششی** | ❌ شامل timeout 30s (M-07) |
| `functions.php` (پدر/فرزند) | **بدون هیچ خط پوششی** | ❌ |

**نتیجه‌گیری:** ۱۱۵ خط از ۳۱۵ خط تولیدی پوشش داده شده. گزارش فقط کلاس‌هایی را نشان می‌دهد که **دست‌کم یک خطشان اجرا شده**، بنابراین فایل‌های `ZibalGateway.php`، `WooOrderGatewayAdapter.php`، `CurlTransport.php` و هر دو `functions.php` در فهرست بالا غایب‌اند — یعنی **هیچ خطی از آن‌ها در تست‌ها اجرا نشده است** (اینترفیس‌های `HttpTransport` و `OrderGatewayPort` خط اجرایی ندارند و غیبت‌شان طبیعی است).

این رقم baseline نام دارد و تا زمانی که آستانه‌ای وضع نشود، ردشدن CI به آن وابسته نیست — بخش بعدی backlog (تست‌های `ZibalGateway` و `WooOrderGatewayAdapter`) مستقیماً همین شکاف را می‌بندد.

## T-007 — H-01 اصلاح نشت order-key و اثبات جهش (mutation)

**مشکل:** `PaymentProcessor::handle_callback()` (خطوط ۶۲–۶۴ پیش از اصلاح) کلید `paid` را **قبل** از تطبیق `trackId` بررسی می‌کرد و `true` برمی‌گرداند. `ZibalGateway::handle_wc_callback()` با دیدن `true` به `get_checkout_order_received_url()` ریدایرکت می‌کرد.

**اثبات شدت از سورس رسمی WooCommerce (نه حافظه):**
- `WC_Order::get_checkout_order_received_url()` → `add_query_arg( 'key', $this->get_order_key(), … )` **بدون قید**.
- `WC_Shortcode_Checkout::order_received()` → فقط وقتی `hash_equals( $order->get_order_key(), $order_key )` درست باشد سفارش را نشان می‌دهد.
- یعنی کلید سرقت‌شده واقعاً صفحه جزئیات سفارش را باز می‌کند و شناسه سفارش قابل شمارش است.

| Input | Action | Expected | Actual |
|---|---|---|---|
| سفارش ۴۲، `paid=true`، `track_id=4949329093`؛ callback با `trackId=111111` | `handle_callback(42, 111111)` | `\InvalidArgumentException` (احراز هویت قبل از پاسخ | **`Failed asserting that exception of type "InvalidArgumentException" is thrown.`** ← بعد از بازگرداندن ترتیب آسیب‌پذیر |
| همان سفارش با `trackId=4949329093` (replay مشروع) | `handle_callback(42, 4949329093)` | `true`، صفر فراخوانی verify، صفر تغییر سفارش | `true` · `assertCount(0, $transport->calls)` · `assertSame([], $orders->events)` |

**اثبات جهش:** با جابه‌جایی دو بلوک به ترتیب قبلی (paid اول) → فقط `test_handle_callback_rejects_wrong_track_id_even_when_order_is_already_paid` شکست. بازگردانی → `OK (71 tests, 312 assertions)`.

## T-008 — سبزِ دروغین (false green): صفر تست با exit 0

**Input:** `php vendor/bin/phpunit --testsuite unit` هنگامی که `NullAuditLogger.php` شامل `defined( 'ABSPATH' ) || exit;` بود.
**Action:** اجرای کامل suite.
**Expected:** `OK (N tests, …)` با N > 0.
**Actual:** خروجی تنها بنر PHPUnit (۱۵۸ بایت)، **`exit=0`**، **هیچ تستی اجرا نشد**. علت: `Bamero\Zibal\` به `includes/` PSR-4 می‌شود، پس PHPUnit همان فایل را autoload می‌کند و `exit` پروسه را با کد ۰ می‌بندد.
**Evidence:** لاگ `$TMPDIR/fg.log` (۱۵۸ بایت) + `grep -qE '^OK \([0-9]+ tests?…'` → **TRIPS** (درست شکست می‌خورد).

**دو سد اضافه شد:**
1. `PluginBootstrapTest::test_autoloadable_includes_files_never_call_exit()` — علت را حذف می‌کند. با افزودن دستی guard → `wp-content/plugins/bamero-zibal/includes/NullAuditLogger.php` نام‌گذاری و `FAILURES!`.
2. گام PHPUnit در `.github/workflows/ci.yml` حالا وجود خط `OK (N tests, N assertions)` را الزامی می‌کند؛ هر خروج زودهنگامی build را می‌شکاند.

**نکته:** `ZibalGateway.php` به‌عنوان استثنای مستند باقی می‌ماند (extends `WC_Payment_Gateway`، در تست‌ها autoload نمی‌شود)؛ فایل‌های entry مثل `bamero-zibal.php` اسکن نمی‌شوند چون PSR-4 نیستند و guard در آنها درست است.

## T-009 — M-04 جلوگیری از تراکنش دوم برای سفارش پرداخت‌شده

**Input:** سفارش ۴۲ با `paid=true` و مبلغ `15000 IRT`؛ `/v1/request` پاسخ `100 + trackId 4949329093` را آماده دارد.
**Action:** `start_payment( 42, CALLBACK )`
**Expected:** `\RuntimeException`، **صفر** فراخوانی transport (بدون تراکنش دوم)، صفر تغییر سفارش، یک رکورد `warning` در audit.
**Actual:** `OK (73 tests, 320 assertions)` — exception پرتاب می‌شود، `assertCount(0, $transport->calls)`، `assertSame([], $orders->events)`، و `assertContains('warning|Refused to start a payment for an order that is already paid', …)`.

**اثبات جهش:** حذف کل بلوک `if ( $order['paid'] )` از `start_payment()` →
`Failed asserting that null is not null.` ← یعنی exception‌ای پرتاب نشد و تراکنش دوم درخواست می‌شد.
بازگردانی → `OK (73 tests, 320 assertions)`.

**تست مکمل:** `test_start_payment_still_requests_a_transaction_for_an_unpaid_order` — سفارش `paid=false` همچنان یک transport call دارد و trackId ذخیره می‌شود (یعنی guard مسیر عادی را نشکسته است).

> **نکته درباره شکستِ تست:** نسخهٔ اولِ این تست داخل `try` از `$this->fail()` استفاده می‌کرد و `catch (\RuntimeException)` آن را می‌گرفت — چون `PHPUnit\Framework\AssertionFailedError` خودش از `\RuntimeException` ارث می‌برد. نتیجه، پیام شکست ثانویه و گمراه‌کننده بود. تست بازنویسی شد تا exception در متغیر ذخیره و بیرون از `try` assert شود؛ شکست جهش حالا پیام تمیز `null is not null` می‌دهد.

## T-010 — پوشش `ZibalGateway` و اثبات سرتاسری H-01 در لایهٔ HTTP

**Input:** سفارش ۴۲ پرداخت‌شده با `trackId=4949329093` ذخیره‌شده؛ `$_GET['order_id']=42` و `$_GET['trackId']=111111`.
**Action:** `ZibalGateway::handle_wc_callback()`
**Expected:** فقط redirect به checkout — هیچ `order-received`، پس هیچ `key=` در هیچ هدر `Location`.
**Actual:** فقط redirect به checkout. `OK (82 tests, 342 assertions)`.

**اثبات جهش:** بازگرداندن ترتیب قدیمی (کوتاه‌سازِ `paid` **قبل** از بررسی `trackId`) داخل `handle_callback()`:
```
H-01 REGRESSION: a wrong trackId must never reach the order-received redirect.
Failed asserting that 'https://store.test/checkout/order-received/42/?key=wc_order_testkey
```
یعنی تست دقیقاً همان URL نشتی را بازتولید می‌کند. تست لایهٔ `PaymentProcessor` هم در همان اجرا شکست می‌خورد.
بازگردانی → `OK (82 tests, 342 assertions)`.

**لایهٔ runtime جدید:** `tests/Support/wp-stubs.php` (شامل `ABSPATH`، ۱۱ تابع WP/WC، و دابل‌های `WC_Payment_Gateway` و `WC_Order`) — بدون آن `ZibalGateway.php` اصلاً قابل بارگذاری نبود چون با `defined('ABSPATH') || exit` محافظت شده است. `wp_safe_redirect()` به‌جای `exit` که PHPUnit را می‌کُشد، URL را ثبت و `SimulatedExit` پرتاب می‌کند؛ چون `ZibalGateway` اولین redirect را در `catch (\Throwable)` دارد، throw به redirect بعدی می‌افتد و یک مسیر می‌تواند چند URL ثبت کند — پس تست‌ها روی `first_redirect()` assert می‌کنند.

**نکتهٔ PHPStan:** `WC_Order` و `WC_Payment_Gateway` از `woocommerce-stubs` resolve می‌شوند؛ بنابراین دابل‌ها باید API واقعی WooCommerce را آینه کنند (سازندهٔ ۰-۱ آرگومان، `set_total/set_currency/set_status/...`) نه سازندهٔ دلخواه. خودِ `wp-stubs.php` در `phpstan.neon` مستثنی است چون ناگزیر کلاس‌های سراسری را دوباره اعلام می‌کند و فقط تعارضِ کاذب تولید می‌کند — اما **فراخوانی‌ها** در `tests/Unit/*` همچنان در برابر امضاهای واقعی تحلیل می‌شوند.

## T-011 — نگهبانان سندی (C-08 / L-05) و چهار جهش اثبات‌شده

**Input:** پنج سند `CONTRIBUTING.md`، `CHANGELOG.md`، `.github/PULL_REQUEST_TEMPLATE.md`، `.github/ISSUE_TEMPLATE/`، `docs/RELEASE-GATES.md`.
**Action:** `tests/Unit/DocsIntegrityTest.php` — پنج نگهبان.
**Expected:** همهٔ اسناد مرجعِ `CONTRIBUTING` موجود و غیرخالی باشند؛ الگوی PR همهٔ تیترهای §5 را داشته باشد؛ مشکل‌نگاری‌ها موجود و `blank_issues_enabled: false` باشد؛ `CHANGELOG` بدون برچسبِ git بخشِ نسخهٔ عددی نداشته باشد؛ هیچ ردیفِ backlog به‌تنهایی SHA نداشته باشد.
**Actual:** `OK (87 tests, 401 assertions)`.

**چهار جهش (هر کدام اعمال و سپس بازگردانی شد):**

| # | جهش | خروجی واقعی |
|---|---|---|
| 1 | `rm CONTRIBUTING.md` | `Failed asserting that file ".../CONTRIBUTING.md" exists.` |
| 2 | حذف `**Rollback command**` از الگوی PR | `FAILURES! Tests: 1, Assertions: 7, Failures: 1.` |
| 3 | درج `## [1.0.0]` در CHANGELOG (بدون هیچ tag) | `Failed asserting that two arrays are identical.` |
| 4 | تغییر `| PR #13 |` به `| 6f106f8 |` در backlog | `Backlog row cites a bare SHA with no PR number - squash merges make branch commits unreachable from main` |

بازگردانی → `OK (87 tests, 401 assertions)`.

**نگهبان ۵** (موجود بودن فایل‌های مشکل‌نگاری + `blank_issues_enabled: false`) روی فایل‌های واقعی سبز است؛ نگهبان‌های ۱ تا ۴ با جهش اثبات شدند.

**شکستِ ثبت‌شده:** نسخهٔ اولِ `setUpBeforeClass()` به‌صورت `protected` نوشته شد و PHPUnit **قبل از اجرای هر تستی** با `Fatal error` و `exit 255` مرد. **نگهبان G-01 آن را گرفت** (چون خروجیِ `OK (N tests, N assertions)` نداشت) — یعنی همان نگهبانِ PR #12 روی حالت شکستی که ارتباطی با باگ اصلی نداشت کار کرد.

**بازرسی L-05 (ادعاهای `SECURITY.md` با کد سنجیده شد، نه فرض‌شده):**
```
grep -rni "token" wp-content/plugins/bamero-zibal/
  -> فقط یک کلمهٔ docblock در AuditLogger.php، هیچ چیز دیگر
```
تنها اعتبارِ ارسالی `merchant` است — در بدنهٔ `/v1/request` (خط ۸۷) و از طریق `call()` مشترک در `/v1/verify` و `/v1/inquiry` (خط ۲۰۰).
بازرسی تیتر به تیترِ بخش «Enforced»: صفر REST endpoint، صفر nonce، صفر `current_user_can()`، صفر خروجی HTML، صفر `$wpdb`. ادعاهای غایب به‌عنوانِ «انجام‌شده» ارائه‌شدن، بدتر از نیامدنشان است.

## T-012 — نصب PHP_CodeSniffer و اعتبارسنجی annotationهای موجود (C-02)

**Input:** مخزنِ بدون هیچ `phpcs` نصب‌شده؛ دو دسته annotation موجود: `WordPress.Security.NonceVerification.Recommended` در `ZibalGateway.php` و `Generic.Files.OneObjectStructurePerFile.MultipleFound` در `tests/Support/wp-stubs.php`.
**Action:** نصب `squizlabs/php_codesniffer` 3.13.6 + `wp-coding-standards/wpcs` 3.4.1، ساخت `phpcs.xml.dist`، افزودن `composer phpcs` به `composer check`، و افزودن job `phpcs` به CI.
**Expected:** `phpcs` با exit 0 تمام شود؛ حذف هر annotation باید build را بشکند.
**Actual:** `phpcs exit=0` روی ۳۶ فایل؛ `OK (89 tests, 420 assertions)`.

**دو جهش (اثبات اینکه annotationها حالا واقعاً بررسی می‌شوند):**

| # | جهش | خروجی واقعی |
|---|---|---|
| A | حذف ۲ annotation از `ZibalGateway.php` | `A TOTAL OF 0 ERRORS AND 4 WARNINGS WERE FOUND IN 1 FILE` ← `phpcs exit=1` |
| B | حذف ۳ annotation از `wp-stubs.php` | `Only one object structure is allowed in a file` ×۲ ← `phpcs exit=1` |

بازگردانی → `phpcs exit=0`.

**نکتهٔ exit code:** در `Runner.php` خط 582: `$return = totalErrors + totalWarnings` — یعنی **هشدار هم مثل خطا build را می‌شکند**؛ هیچ لایهٔ «نرم» وجود ندارد.

**چرا `ExceptionNotEscaped` مستثنی شد (و چرا امنیت از بین نرفت):** این کد فقط روی `throw` شلیک می‌شود (`EscapeOutputSniff.php` خط 278)؛ خروجی واقعی `echo`/`printf` با کد `OutputNotEscaped` (خط 467، پیش‌فرض) گزارش می‌شود و **همچنان فعال است**. همهٔ ۱۲ خطای اولیه از نوع `ExceptionNotEscaped` به‌جز ۲ موردِ `bin/make-pot.php` بودند.

**نکتهٔ `bin/make-pot.php`:** دو خطای `OutputNotEscaped` واقعی‌اند اما خروجیِ CLI است (`printf` به stdout و `exit( main() )`) با گارد `PHP_SAPI === 'cli'` — `esc_html()` در آن بافت معنا ندارد. با `phpcs:disable` سطح فایل و توضیح، نه با حذف sniff.

**عیبی که خودم در PR #15 وارد کردم (C-08):** قالب‌های issue با YAML خراب کامیت شدند — `Write "UNKNOWN: <what>"` شامل `: ` در scalar بدون نقل‌قول، که YAML آن را mapping می‌خواند:
```
Invalid YAML in .github/ISSUE_TEMPLATE/bug_report.yml: A colon cannot be used
in an unquoted mapping value at line 70
```
GitHub هر دو فرم را رد می‌کرد. **جهش نگهبان جدید:** بازگرداندن همان باگ → `test_github_yaml_files_parse` شکست می‌خورد؛ حذف job `phpcs` از CI → `test_ci_workflow_runs_every_local_gate` شکست می‌خورد. بازگردانی → `OK (89 tests, 420 assertions)`.

**نکته دربارهٔ ترتیب دروازه‌ها:** `composer check` حالا چهار دروازه است (`lint`، `phpcs`، `analyse`، `test`) و `test_ci_workflow_runs_every_local_gate` تضمین می‌کند فهرست CI از فهرست محلی جدا نشود.

## T-013 — پوشش مسیر HPOS/CRUD در `WooOrderGatewayAdapter` (شکافِ نام‌گذاری‌شدهٔ C-01)

**Input:** پوششِ CIِ آخرین اجرای سبز: `WooOrderGatewayAdapter` برابر `Methods 20.00% (1/5)` و `Lines 73.91% (17/23)`.
**Action:** ساخت `tests/Unit/WooOrderGatewayAdapterTest.php` (۱۰ تست) روی هر ۵ متد، و افزودن دو ثبتِ مشاهدَه به دوبلِ تست (`WpStubs::$saves` برای `WC_Order::save()` و `WpStubs::$status_notes` برای یادداشتِ وضعیت) + `get_status()` و `get_transaction_id()` روی دوبل.
**Expected:** مسیرِ نوشتنِ سفارش (دقیقاً همان چیزی که ADR-001 قفل کرده) پوشش داده شود؛ هر سه جهشِ زیر باید build را بشکنند.
**Actual:** محلی — `OK (99 tests, 442 assertions)` (پیش‌تر `89/421`)؛ `phpcs exit=0`؛ PHPStan `[OK] No errors`؛ lint روی ۳۷ فایل صفر خطا. CI — job پوششِ `46804944478` (روی PR #17؛ `headSha` با `git rev-parse HEAD` تطبیق داده شد) با **هر ۵ job سبز**.

**مقایسهٔ اندازه‌گیری‌شده (همان روز، همان پیکربندی CI — دو اجرای مجزا، نه تخمین):**

| | `main` `bc1f80d` ← run `46798682806` | PR #17 ← run `46804944478` |
|---|---|---|
| `WooOrderGatewayAdapter` | `Methods 20.00% (1/5)`، `Lines 73.91% (17/23)` | **`Methods 100.00% (5/5)`، `Lines 100.00% (23/23)`** |
| Classes | `33.33% (3/9)` | `44.44% (4/9)` |
| Methods | `66.67% (22/33)` | `78.79% (26/33)` |
| Lines | `68.22% (264/387)` | `69.77% (270/387)` |
| Suite | `OK (89 tests, 421 assertions)` | `OK (99 tests, 442 assertions)` |

**هنوز پوشش‌داده‌نشده (صادقانه):** `CurlTransport` و `WcAuditLogger` هر دو **۰٪** و به‌همین دلیل در جدولِ per-class اصلاً ظاهر نمی‌شوند؛ هر دو `functions.php` کلاس نیستند و در جدول نیستند؛ به‌علاوه یک مетод در `RialConverter` (`50.00% (1/2)`)، یکی در `ThemeMetadata` (`66.67% (2/3)`) و یکی در `ZibalGateway` (`80.00% (4/5)`).

**چرا این شکاف اهمیت دارد:** تنها متدِ پوشش‌داده‌شده، `get_order_summary()` بود — یعنی مجموعهٔ ثابت می‌کرد آداپتور **می‌تواند بخواند** و هیچ‌چیز دربارهٔ **نوشتن** نمی‌دانست، در حالی که ADR-001 و AGENTS.md §1/§4/§7 می‌گویند «همهٔ تغییرات سفارش فقط از طریق CRUD ووکامرس، بدون SQL مستقیم».

**سه جهش (اثبات اینکه تستها واقعاً مسیر CRUD را می‌سنجهند):**

| # | جهش تزریق‌شده | خروجی واقعی |
|---|---|---|
| A | `save_track_id()` متا را بنویسد اما `save()` را صدا نزند | `save_track_id() must call save(); WooCommerce persists meta only on save()` ← `phpunit exit=1` |
| B | `mark_paid()` به‌جای `payment_complete()` از `update_status('completed', …)` استفاده کند | `the Zibal reference must reach the order as its transaction id` ← `phpunit exit=1` |
| C | `require_order()` به‌جای استثنا، یک سفارشِ خالی برگرداند (بی‌صدایی) | ۲ شکست، از جمله `must throw when the order does not exist; a silent return would drop a payment decision.` ← `phpunit exit=1` |

بازگردانیِ هر سه → `OK (10 tests, 21 assertions)` و `git diff` روی آداپتور خالی.

**جهش B دقیقاً همان چیزی است که AGENTS.md §1 ممنوع کرده:** تغییر وضعیتِ سفارش با نوشتنِ مستقیمِ وضعیت به‌جای `$order->payment_complete()` — تست ثابت می‌کند این جایگزینیِ به‌ظاهر بی‌خطر رد می‌شود.

**دو ایرادی که در همین دسته خودم وارد کردم و رفع شد:**

1. **`var_export()` در پیامِ assertion** ← `phpcs` آن را `WordPress.PHP.DevelopmentFunctions.error_log_var_export` گزارش کرد و چون exit code = خطا + هشدار، build می‌شکست. جایگزین با `sprintf( …, get_debug_type( … ) )`.
2. **`@dataProvider` در docblock** ← PHPUnit 11.5.58 آن را `PHPUnit test runner deprecation` اعلام کرد (در PHPUnit 12 حذف می‌شود). جایگزین با `#[DataProvider( 'unusableTrackIdProvider' )]`؛ پس از رفع، `--display-all-issues` هیچ خطایی نشان نمی‌دهد و خروجی دقیقاً `OK (99 tests, 442 assertions)` است.

**نکتهٔ طراحی (چرا دوبل را باز کردم، نه `WC_Order` را):** `phpstan.neon` فایل `tests/Support/wp-stubs.php` را از تحلیل مستثنی می‌کند چون دوبلِ `WC_Order` را دوباره تعریف می‌کند؛ بنابراین هر دسترسی به پراپرتیِ اعلام‌نشده در `woocommerce-stubs` (مثل `status_log`) یا خطای PHPStan می‌شد یا مجبور می‌شدیم از APIِ واقعیِ ووکامرس فاصله بگیریم. راه‌حل: `get_status()` و `get_transaction_id()` (هر دو **اعلام‌شده در `woocommerce-stubs`**، به‌ترتیب خطوط 2114 و 33572) به دوبل اضافه شد، و `save()`/`update_status()` روی `WpStubs::$saves`/`$status_notes` ثبت می‌کنند تا تست بتواند «آیا پرسیست شد؟» را بپرسد.

**نکتهٔ پوشش:** هیچ آستانه‌ای اجرا نمی‌شود و اینجا هم ادعایی دربارهٔ آن نمی‌شود — `AGENTS.md` §6 اجازهٔ اختراعِ baseline نمی‌دهد. اعداد بالا از job پوششِ CI خوانده شده‌اند، نه از این سمت.

## T-014 — محدودسازی نرخ callback غیراحرازشده (M-01)

**Input:** `handle_wc_callback()` بدون هیچ سقفی؛ هر درخواست یک خواندنِ DB و — در صورت تطبیق `trackId` روی سفارشِ پرداخت‌نشده — یک فراخوانی خروجی به Zibal `/v1/verify` هزینه داشت؛ به‌ازای هر درخواست هم یک رکورد audit نوشته می‌شد.
**Action:** افزودن پورت `RateLimiter` + پیاده‌سازی `TransientRateLimiter` (مبتنی بر transient ووکامرس)، اتصال در `ZibalGateway::handle_wc_callback()` با بودجهٔ دوگانه در پنجرهٔ ثابتِ مشترکِ ۶۰ ثانیه، و افزودن `get_transient`/`set_transient`/`sanitize_text_field` به لایهٔ استاب.
**Expected:** درخواستِ فراتر از بودجه رد و ثبت شود؛ درخواستِ مجازِ اول هرگز؛ شش جهش باید تستها را بشکنند.
**Actual:** نهایی — `OK (113 tests, 480 assertions)` (پیش‌تر `99/442`)؛ `phpcs exit=0`؛ PHPStan `[OK] No errors`؛ lint روی ۴۰ فایل صفر خطا؛ `composer.json is valid`. CI — اجرای `46922318472` روی PR #18 با **هر ۵ job سبز** (این اجرا همان وضعیتِ نهاییِ کد را پوشش می‌دهد؛ تغییرِ بعدی فقط همین سند است).
**تکمیلی:** یک تستِ دیگر نیز افزوده شد چون `client_ip()` شاخهٔ `return 'unknown'` را هیچ تستی اجرا نمی‌کرد (`setUp()` همیشه `REMOTE_ADDR` می‌گذاشت). این فقط پوشش نیست: بدون آدرس، کلیدِ سطل رشتهٔ خالی می‌شد — سطلی واقعی اما خاموش؛ همهٔ کلاینت‌های بدون آدرس یک سطل مشترک می‌گرفتند و رکورد audit کلیدِ خالی می‌نوشت بدون هیچ نشانی برای تشخیص «آدرس نبود» از «آدرس واقعاً خالی بود». رشتهٔ `'unknown'` سطل را تعریف‌شده و رکورد را صادقانه نگه می‌دارد.

**دو بودجه و دلیلِ جدا بودنشان:**

| بودجه | سقف | چرا |
|---|---|---|
| `CALLBACK_IP_MAX` | ۶۰ در ۶۰ ثانیه | مهارِ سیلابِ یک کلاینت. عمداً **سخاوتمند**: اپراتورهای موبایل ایران مشترکان زیادی را پشت یک CGNAT مشترک دارند و سقفِ تنگ، پرداخت‌کنندهٔ واقعی را قفل می‌کند. |
| `CALLBACK_ORDER_MAX` | ۲۰ در ۶۰ ثانیه | شمارهٔ سفارش قابل حدس زدن است و هر درخواستِ پذیرفته‌شده یک `verify` خروجی به Zibal می‌فرستد. این همان بردارِ تقویت است. |

**ترتیبِ اجرا مهم است:** بررسی IP **قبل از هر** نگاه‌کردن به سفارش انجام می‌شود (ارزان‌ترین مسیر)، و بررسی سفارش **بعد از** اعتبارسنجی پارامترها اما **قبل از** `wc_get_order()` — یعنی درخواستی که بودجه‌اش تمام شده، هرگز به دیتابیس نمی‌رسد.

**شش جهش (اثبات اینکه تستها واقعاً می‌سنجهند):**

| # | جهش تزریق‌شده | خروجی واقعی |
|---|---|---|
| A | بررسی بودجهٔ IP حذف شود | `The 61st request must be rejected and recorded.` ← `phpunit exit=1` |
| B | بررسی بودجهٔ سفارش حذف شود | `actual size 21 matches expected size 20` ← `phpunit exit=1` |
| C | ردِ درخواست دیگر رکورد audit ننویسد (بازگشت به H-02) | ۲ شکست، هر دو `must be rejected and recorded` ← `phpunit exit=1` |
| D | لیمیتر همه را بپذیرد (`return true`) | **۷ شکست** از جمله `budget is 5, not "5 plus however many fit"` ← `phpunit exit=1` |
| E | پنجره هرگز ریست نشود | `the limiter is a permanent lockout` ← `phpunit exit=1` |
| F | همهٔ کلاینت‌ها سطلِ مشترک داشته باشند (`'ip:shared'`) | `one flooded IP must not lock out other payers` ← `phpunit exit=1` |

بازگردانیِ همهٔ شش مورد → `OK (112 tests, 476 assertions)` و فایلها بایت‌به‌بایت یکسان.

**چرا درصدِ `Methods` کلاس `ZibalGateway` پایین آمد — اندازه‌گیری‌شده، نه استنباط‌شده:**

این PR اعداد پوششِ این کلاس را تغییر داد. به‌جای توضیحِ آنها از رویِ میانگین، دادهٔ سطح‌خطی از گزارش clover در CI استخراج شد (اجرا `46920043022`):

| | main (`5a67b2e`) | پیش از تستِ fallback | پس از تستِ fallback |
|---|---|---|---|
| Methods | 80.00% (4/5) | 57.14% (4/7) | 71.43% (5/7) |
| Lines | 95.00% (76/80) | 95.00% (95/100) | 96.00% (96/100) |
| خطهای پوشش‌نیافته | ۴ | ۵ | **۴: خطوط ۱۶۴، ۱۷۶، ۱۹۱، ۲۴۲** |

هر چهار خطِ پوشش‌نیافته، عبارت `exit;` درست بعد از `wp_safe_redirect()` هستند که استابِ آن `SimulatedExit` را پیش از رسیدن به `exit` پرتاب می‌کند. **روی main هم همین چهار `exit`یِ غیرقابل‌دسترس بود و همان تعداد ۴.** پس هیچ خطِ قبلاً پوشش‌یافته‌ای اجرا را متوقف نکرده: تعداد پوشش‌نیافته ۴ → ۴ ماند در حالی که ۲۰ خط اجراپذیر اضافه شد، و همین تست یکی از آنها را پوشش داد (۹۵/۱۰۰ ← ۹۶/۱۰۰ و ۴/۷ ← ۵/۷).

نسبتِ `Methods` پایین می‌آید چون `php-code-coverage` در `Report/Text.php:225` فقط وقتی یک متد را پوشش‌یافته حساب می‌کند که `$method['coverage'] == 100` باشد. دو متود اضافه شد — `handle_wc_callback` (که از قبل روی main پوشش‌نیافته بود) و `reject_rate_limited` — و مخرج از ۵ به ۷ رسید. درصد عوض شد چون نسبت عوض شد، نه چون پوشش افت کرده باشد.

**تصحیح:** پیامِ یک کامیتِ میانی در این شاخه ادعا کرده بود «سه متود که با `exit;` تمام می‌شوند». فایل **دو** متود دارد: `handle_wc_callback` و `reject_rate_limited`. آن کامیت پیش از merge بازنویسی شد؛ این ادعا هرگز در کد یا مستنداتِ تحویلی وجود نداشت.

**چرا transient و نه آرایهٔ درون‌پروسه‌ای:** هر درخواست `wc-api` یک پروسهٔ PHPِ تازه است؛ شمارنده‌ای که با پروسه می‌مُرد روی هر بار صفر می‌شد و هیچ‌چیز را محدود نمی‌کرد.

**چرا `REMOTE_ADDR` و نه `X-Forwarded-For`:** دومی را خودِ کلاینت می‌تواند ست کند، پس مهاجم با هر درخواست سطلِ تازه‌ای می‌گرفت و محدودیت بی‌اثر می‌شد.

**چرا redirect و نه بدنهٔ 429:** قراردادِ `handle_wc_callback()` این است که همیشه redirect کند و هیچ‌وقت echo نکند؛ پرداخت‌کننده‌ای که به هر دلیلی سقف را بزند باید به checkout قابل‌استفاده برسد، نه به صفحهٔ خطا. آنچه رویداد را قابل‌مشاهده می‌کند رکورد audit با سطح `warning` است.

**سه محدودیتِ صادقانه (پنهان نشده):** transient بدون قفلِ همزمانی است پس سقف زیرِ همزمانی تقریبی است، نه دقیق؛ پنجره ثابت است نه لغزشی، پس دو درخواستِ دوطرفِ مرز می‌توانند هر دو مجاز شوند؛ بودجه per-site است و زیرسایت‌های multisite مشترک نیستند.

**UNKNOWN:** آیا این فروشگاه پشت reverse proxy یا CDN است؟ اگر باشد همهٔ درخواستها یک `REMOTE_ADDR` مشترک دارند و بودجهٔ per-IP به بودجهٔ per-store تبدیل می‌شود — در آن حالت بودجهٔ per-Order است که کار می‌کند. **انجام نشد:** سقفها `const` هستند نه `apply_filters()`، پس تغییرشان نیازمند تغییر کد است؛ سیلابِ چند-IP خارج از دامنه است و به WAF/CDN نیاز دارد که وجودش **UNKNOWN** است.

## T-015 — پاک‌سازی گزینهٔ `merchant` (نیمهٔ sanitization از M-02)

**Input:** سازندهٔ `ZibalGateway` گزینهٔ `merchant` را فقط با `trim()` می‌خواند، در حالی که `AGENTS.md` §7 برای هر ورودی `sanitize_text_field()` را الزامی کرده است.
**Action:** عبور گزینهٔ `merchant` از `sanitize_text_field()` پیش از نوشتن در `merchant_id`، افزودن سه تست در `ZibalGatewayTest` که هر سه روی **مقدار روی wire** (`FakeTransport`) قضاوت می‌کنند، و افزودن فروریختن whitespace در استاب `sanitize_text_field` (پیش‌تر فقط tag-stripping می‌کرد در حالی که docblock ادعا می‌کرد whitespace را هم جمع می‌کند — ناسازگاریِ سند با پیاده‌سازی).
**Expected:** مقدارِ خامِ دارای tag و whitespace پاک‌شده به wire برسد؛ مقدارِ تمیز دست‌نخورده بماند؛ گزینهٔ خالی همچنان به `zibal` برگردد؛ سه جهش باید تستها را بشکنند.
**Actual:** `OK (116 tests, 484 assertions)` (پیش‌تر `113/480`)؛ `phpcs exit=0`؛ PHPStan `[OK] No errors`؛ lint روی ۴۰ فایل صفر خطا؛ `composer.json is valid`.

**پوشش — بدون تغییر، و دلیلش:** اجرای `46930661001` روی `headSha`ی نهاییِ PR #19: `ZibalGateway` **71.43% (5/7) متود و 96.00% (96/100) خط**، `TransientRateLimiter` **100% (4/4) و 100% (27/27)**، مجموع `Classes 50.00% (5/10)` / `Methods 79.49% (31/39)` / `Lines 72.71% (317/436)` — **دقیقاً همان اعدادِ وضعیتِ نهایی PR #18** (پیش از این، اجرای `46929730183` روی SHA قبلی همین اعداد را داده بود). دلیل اینکه عوض نشد: این تغییر هیچ خطِ اجراپذیرِ تازهای نساخت — یک عبارت را روی یک خطِ موجود عوض کرد و بقیه کامنت بود؛ سه تستِ جدید هم مسیرهایی را پوشش دادند که از قبل پوشش بودند. پس نه پوشش افت کرد و نه بالا رفت، و ادعایی در این باره ساخته نمی‌شود. کامیتِ بعد از این اجرا **فقط همین سند** را تغییر می‌دهد.

**ناهنجاریِ CI (ثبت می‌شود، پنهان نمی‌شود):** `pull_request` برای PR #19 هیچ اجرایی نساخت — با `opened`، `reopened` و `synchronize` هر سه آزمایش شد و هر سه بی‌نتیجه بود، در حالی که PR #18 همان رویداد را ۸ ثانیه بعد داشت. رویدادهای خودِ GitHub هم `opened` برای #18 را ثبت می‌کند و هیچ رویدادی برای #19 را. `push` روی `main` و `workflow_dispatch` اما کار می‌کنند، پس اثبات بالا با `workflow_dispatch` روی **همان** `headSha` گرفته شد: اجرای `46930661001`، **هر ۵ job سبز**. **UNKNOWN:** چرا رویداد `pull_request` برای این PR ساخته نشد.
> **⚠ اصلاح در T-022 — این جمله برای head نهاییِ #19 درست است، اما به‌صورت قاعدهٔ کلی نه.** شاخهٔ همان PR دو اجرای `pull_request` برای head های **قدیمی‌تر** خود دارد (`aac8ef1` → `46932119133` و `c120f20` → `46932333533`، هر دو **بعد از** merge ساعت `17:07:13` ساخته شده‌اند)، و هفت PR دیگر — `#18` و `#20` تا `#25` — همگی اجرای `pull_request` روی head نهایی خود داشتند. `UNKNOWN` باقی می‌ماند، اما دامنه‌اش دقیقاً **یک head** است، نه «این مخزن».

**سه تست و دلیلِ هرکدام:**

| تست | ورودی | چرا لازم بود |
|---|---|---|
| `…_is_sanitized_before_it_reaches_the_wire` | `<b>  \tmerchant_998877  </b>\n` | یک assertion، هر دو نیمهٔ کار را اثبات می‌کند: tag رفته و دویدهٔ whitespace به یک فضا جمع و trim شده. باقی‌مانده عمداً `merchant_998877` است نه `zibal`، تا assertion از مسیر fallback هم نتواند سبز شود. |
| `…_reaches_the_wire_byte_for_byte` | `abcDEF123` | **نگهبانِ مقابل.** پاک‌سازی‌ای که شناسهٔ درست را تغییر دهد پرداختها را بی‌صدا می‌شکند — Zibal با `result 102` جواب می‌دهد و تسویه برای همهٔ مشتریان می‌افتد، بدتر از همان خواندنِ پاک‌نشده. |
| `…_falls_back_to_the_sandbox_default` | `""` | رفتارِ **کنونی** را پین می‌کند. تعویض پیش‌فرضِ sandbox با یک production guard نیمۀ دیگر M-02 است و به تصمیمِ صاحب پروژه نیاز دارد (**UNKNOWN:** این deployment تولید است یا staging)، پس عمداً انجام نشد. |

**سه جهش، هرکدام بازگردانی شد و سبز:**

| جهش | خروجی |
|---|---|
| `sanitize_text_field()` ← `trim()` | `exit=1`، یک شکست: `test_merchant_option_is_sanitized_before_it_reaches_the_wire` — `The merchant option must be sanitised before it is put on the wire.` |
| افزودن `strtolower()` (پاک‌سازیِ مخرب) | `exit=1`، یک شکست: `test_a_clean_merchant_option_reaches_the_wire_byte_for_byte` |
| حذفِ fallbackِ مقدار خالی | `exit=1`، یک شکست: `test_an_empty_merchant_option_falls_back_to_the_sandbox_default` |

**مدلِ تهدید به‌صراحت، نه بادکردن:** `merchant_id` هرگز در HTML رندر نمی‌شود (بررسی شد: فقط در payloadهای `ZibalClient` می‌آید) و `CurlTransport` بدنه را با `json_encode( …, JSON_THROW_ON_ERROR )` می‌فرستد، پس مقدار از پیش JSON-escaped به wire می‌رسید. این اصلاح **انطباق با §7 و دفاع در عمق است، نه وصلهٔ یک سوراخِ زنده** — و همان‌طور هم نوشته شده.

**عمداً انجام نشد:** الگو-محوریِ `merchant` در برابر الگوی شناسهٔ زیبال. ردِ مقدارِ ناشناخته با بازگشت به `zibal` یعنی هدایتِ بی‌صداِ پرداختِ **تولید** به merchantِ **sandbox** — بدتر از همان مقداری که Zibal خودش با `result 102` رد می‌کند. پاک کن، هدایت نکن.
**انجام نشد:** `title` و `description` فقط با cast خوانده می‌شوند و عمداً دست نخورده‌اند — در قالبهای هستهٔ WooCommerce رندر می‌شوند (هیچ overrideای در theme نیست، بررسی شد) و escape در خروجی انجام می‌شود؛ پاک‌سازیِ `description` با `sanitize_text_field` خطوطِ جدایش را جمع می‌کرد و چیزی را که فروشگاه نشان می‌دهد عوض می‌کرد.
**UNKNOWN:** الگوی شناسهٔ merchant واقعیِ زیبال، پس هیچ assertion اینجا ادعای دانستنِ شکلِ یک مقدارِ معتبر را ندارد.

## T-016 — پوششِ اعلامِ سازگاری HPOS (ADR-001)

**Input:** `FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true )` در `bamero-zibal.php` هیچ تستی نداشت؛ حذفِ فراخوانی، جابه‌جاییِ زمانِ اجرا، یا `false` کردنِ پرچم هیچ assertionای را نمی‌شکست.
**Action:** ساخت `tests/Support/FeaturesUtilSpy.php` (کلاس `Automattic\WooCommerce\Utilities\FeaturesUtil` در runtime)، ثبتِ callbackها در `WpStubs::$action_callbacks`، و سه تست در `tests/Unit/HposCompatibilityTest.php`.
**Expected:** سه خواصِ ADR-001 مستقل از هم شکسته شوند؛ پنج جهش باید هرکدام تستی را بشکنند.
**Actual:** `OK (119 tests, 493 assertions)` (پیش‌تر `116/484`)؛ `phpcs exit=0` (۴۲ فایل)؛ PHPStan `[OK] No errors`؛ lint روی ۴۲ فایل صفر خطا؛ `composer.json is valid`.

**چرا این شکاف برای CI نامرئی بود — دلیلِ ساختاری، نه بی‌توجهی:**

`php-stubs/woocommerce-stubs` در `composer.json` خود `"no-autoload"` دارد، پس `class_exists( FeaturesUtil::class )` در پروسهٔ PHPUnit **false** است. گاردِ ورودی فعال می‌شود، فراخوانی هرگز اجرا نمی‌شود، و PHPStan هم سایتِ فراخوانی را کاملاً type-safe می‌بیند چون کلاس را از `scanFiles` می‌شناسد. **هم سبزِ تست و هم سبزِ تحلیل‌گرِ ایستا، نبودِ یک الزامِ قفل‌شده را ندیدند.**

**سه تست و خواصِ مستقلِ هرکدام:**

| تست | خواص | چرا جدا از بقیه |
|---|---|---|
| `…_binds_the_declaration_to_before_woocommerce_init` | رویداد درست + دقیقاً یک handler | زمانبندی. مستنداتِ متدِ واقعی می‌گوید خارج از آن hook مقدار `false` برمی‌گرداند — پس declaration روی hookِ اشتباه در production بی‌صدا شکست می‌خورد و اینجا همه‌چیز سبز می‌ماند. |
| `…_does_not_run_at_load_time` | اجرا در لحظهٔ load نیست | فراخوانی در سطحِ بالایِ فایل هم رشته را دارد و هم type-check می‌شود، ولی قبل از hook اجرا می‌شود. این تست «برای بعد ثبت شده» را از «خیلی زود صدا زده شده» جدا می‌کند. |
| `…_declares_compatible_with_custom_order_tables` | دقیقاً یک فراخوانی با سه آرگومانِ ADR | `true` با `assertSame` نه `assertEquals` — یک رشتهٔ truthy یا `1` از `assertEquals` رد می‌شد ولی برای پارامتر `bool` معنای دیگری داشت. |

**پنج جهش، هرکدام بازگردانی شد و سبز:**

| جهش | خروجی |
|---|---|
| A — حذفِ کلِ فراخوانی | `exit=1`، یک شکست: `test_firing_the_hook_declares_compatible_with_custom_order_tables` |
| B — اعلام در لحظهٔ load (بیرون از hook) | `exit=1`، دو شکست: `…_does_not_run_at_load_time` و `…_declares_compatible…` |
| C — hook به `init` | `exit=1`، دو شکست: `…_binds_the_declaration…` و `…_declares_compatible…` |
| D — پرچم `true` ← `false` | `exit=1`، یک شکست: `…_declares_compatible…` |
| E — feature id ← `checkout_blocks` | `exit=1`، یک شکست: `…_declares_compatible…` |

پس از بازگردانی: `entrypoint` بایت‌به‌بایت برابر `main` و `OK (119 tests, 493 assertions)`.

**چرا دابل وضعیتِ خودش را نگه نمی‌دارد:** PHPStan کلاس `FeaturesUtil` را از `woocommerce-stubs` می‌خواند نه از دابل، پس `$calls`/`reset()` روی آن در همهٔ سایتهای فراخوانی `staticProperty.notFound`/`staticMethod.notFound` می‌شد — دقیقاً همان دلیلی که `WpStubs::$option_overrides` روی `WC_Payment_Gateway` قرار ندارد. دابل در `WpStubs::$compatibility_declarations` می‌نویسد و امضای متد را عیناً از متدِ واقعی می‌گیرد.

**چرا فایلِ جداگانه:** `tests/Support/wp-stubs.php` در global namespace است و PHP مخلوطِ namespaceِ bracketed و unbracketed را fatal می‌کند.

**دربارهٔ شناسه:** این شکاف هرگز شناسهٔ بک‌لاگ نگرفت و من هم نساختم — شناسه‌های این فایل مرجع‌اند و ساختنِ شناسهٔ جدید همان اشتباهی است که `C-12` را ساخت.

## T-017 — باندلِ فونتِ Vazirmatn (L-09)

**Input:** `theme.json` خانوادهٔ `Vazirmatn, Tahoma, system-ui, -apple-system, sans-serif` را به‌عنوان فونتِ فروشگاه اعلام کرده بود، اما هیچ فایل فونتی در مخزن وجود نداشت.
**Action:** دانلود `vazirmatn-v33.003.zip` از release رسمی `rastikerdar/vazirmatn`، کپیِ `fonts/webfonts/Vazirmatn[wght].woff2` به `wp-content/themes/bamero/assets/fonts/Vazirmatn-Variable.woff2`، کپیِ `OFL.txt` در همان پوشه، افزودنِ `settings.typography.fontFace` با `fontWeight: "100 900"`، و چهار تست در `tests/Unit/ThemeFontBundleTest.php`.
**Expected:** چهار خواصِ مستقل از هم شکسته شوند؛ پنج جهش هرکدام تستی را بشکنند.
**Actual:** `OK (123 tests, 520 assertions)` (پیش‌تر `119/493`)؛ `phpcs exit=0`؛ PHPStan `[OK] No errors`؛ lint روی ۴۳ فایل صفر خطا.

**اثرِ واقعیِ نقص:** مرورگر `Vazirmatn` را در اختیار نداشت و **همهٔ بازدیدکنندگان با Tahoma رندر می‌شدند**. رشتهٔ `fontFamily` یک *درخواست* است نه *تحویل* — هیچ‌چیز خطا نمی‌داد، هیچ‌چیز لاگ نمی‌شد و هیچ تستی هم نگاه نمی‌کرد.

**اثباتِ یکتایی (فونت دست‌نوشته نیست، فقط کپی شده):**

```
upstream fonts/webfonts/Vazirmatn[wght].woff2  sha256 4e3fa217d38fdafc1fea4414ceb58ca5e662cf0ab5fa735a8c8c20e8b42cad92
bundled  assets/fonts/Vazirmatn-Variable.woff2 sha256 4e3fa217d38fdafc1fea4414ceb58ca5e662cf0ab5fa735a8c8c20e8b42cad92
```

**تنها نامِ فایل عوض شده** (حذفِ `[` `]` از URL)؛ خودِ فونت دست‌نخورده است — و همین است که توزیع را با OFL سازگار می‌کند نه یک اثرِ اشتقاقی. مجوز OFL §1 توزیع را فقط همراه با متنِ مجوز می‌پذیرد، پس `OFL.txt` کنارِ خودِ فونت می‌نشیند.

**چهار تست و خواصِ مستقلِ هرکدام:**

| تست | خواص | چرا جدا از بقیه |
|---|---|---|
| `…_resolves_to_a_bundled_file` | هر `src` به فایلِ واقعی روی دیسک می‌رسد | `@font-face`ِ اشاره‌کننده به فایلِ غایب یک درخواست هدر می‌دهد و بازدیدکننده را روی همان fallback می‌گذارد — همان نقصِ L-09 |
| `…_structurally_intact_woff2_files` | magic `wOF2` **و** تطابقِ طولِ اعلام‌شدهٔ هدر با اندازهٔ واقعی | فقط magic برای فایلِ بریده‌شده کافی نیست؛ هدر WOFF2 طولِ خودِ فایل را در offset 8 نگه می‌دارد |
| `…_licence_ships_beside_the_fonts` | وجودِ OFL.txt + نامِ مجوز + خطِ copyright | انطباقِ حقوقی — مستقل از اینکه فونت درست رندر شود |
| `…_backed_by_a_font_face` | خانوادهٔ اولِ هر preset باید توسط یک `fontFace` ثبت شده باشد | این همان مکانیسمِ خاموشِ L-09 است: مرورگر بی‌صدا Tahoma می‌دهد و هیچ خطایی ثبت نمی‌شود |

**پنج جهش، هرکدام بازگردانی شد و سبز:**

| جهش | خروجی |
|---|---|
| A — حذفِ فایلِ فونت | `exit=1`، **۲** شکست: `…_resolves_to_a_bundled_file` و `…_structurally_intact_woff2_files` |
| B — حذفِ `fontFace` از `theme.json` | `exit=1`، **۲** شکست: `…_resolves_to_a_bundled_file` و `…_backed_by_a_font_face` |
| C — حذفِ `OFL.txt` | `exit=1`، **۱** شکست: `…_licence_ships_beside_the_fonts` |
| D — اشارهٔ `src` به فایلِ ناموجود | `exit=1`، **۱** شکست: `…_resolves_to_a_bundled_file` |
| E — بریدنِ فونت به‌اندازهٔ یک بایت | `exit=1`، **۱** شکست: `…_structurally_intact_woff2_files` |

پس از بازگردانی: `sha256` هر دو فایل برابر نسخهٔ پشتیبان، `theme.json` با `diff` برابر، و `OK (123 tests, 520 assertions)`.

**یک اشتباهِ خودم که تست اصلاحش کرد (ثبت می‌شود چون تکرارشدنی است):** نوشتهٔ اولِ تست، طولِ هدر را **little-endian** (`unpack('V')`) می‌خواند و روی فایلِ کاملاً سالمِ ۱۱۱۱۵۲بایتی شکست خورد: `the woff2 header declares 816972032 bytes`. هدر WOFF برخلافِ WOFF1 با **big-endian** است — با `unpack('N')` درست شد. یعنی فرض را خودِ تست رد کرد، نه اینکه من درستش کرده باشم.

**نکتهٔ روششناختی دربارهٔ پوشش (اندازه‌گیری‌شده، نه پیش‌بینی):** خلاصهٔ پوششِ CI روی این PR دقیقاً `Lines 75.63% (329/435)` است — **بدونِ هیچ تغییری** نسبت به سرِ PR #20، با اینکه `wp-content` تغییر کرده. دلیلش این است که تنها فایلِ تغییریافتهٔ `wp-content` یعنی `theme.json` پسوندِ `.php` ندارد و پوشش فقط `.php`ها را می‌سنجد (`<source><include><directory suffix=".php">wp-content</directory>`). این عدد را از همان اجرای CI این PR (run `47026089030`) خواندم؛ اول گفتم «انتظار جابه‌جایی می‌رود» و اندازه‌گیری نادرستِ مرا رد کرد. آستانهٔ پوشش همچنان اجرا نمی‌شود (بدان‌بابتِ baseline صادقانه، AGENTS.md §6).

## T-018 — باز کردنِ `phpcs.xml.dist` به استاندارد کاملِ WordPress

**Input:** `phpcs.xml.dist` فقط زیرمجموعه‌ای از WPCS را اجرا می‌کرد ( sniffهای امنیتیِ §7 به‌علاوهٔ `Generic.Files.OneObjectStructurePerFile` ) و `docs/RELEASE-GATES.md` صراحتاً نوشته بود: *«Widening to the full standard is a **new backlog item, not started**.»* اندازه‌گیری روی همان درخت: **۳۹۹ خطا + ۱۰۱ هشدار در ۳۵ فایل** با استاندارد کامل.
**Action:** افزودن `<rule ref="WordPress"/>` (Core + Docs + Extra) به ruleset، حفظِ پنج استثنای قبلی، افزودنِ سه استثنای جدیدِ مستندشده (`WordPress.Files.FileName` به‌دلیل قفلِ PSR-4 در G-01؛ `Squiz.Commenting`/`Generic.Commenting.DocComment`/`Generic.CodeAnalysis.UnusedFunctionParameter` فقط برای `tests/` و `bin/`)، سپس `phpcbf` برای ۸۶ مورد و اصلاحِ دستیِ ۷۴ مورد.
**Expected:** `phpcs exit=0` بدونِ پایین‌آوردنِ هیچ‌یک از گیت‌های دیگر؛ شش جهش هرکدام `phpcs exit≠0` با نامِ sniff؛ بازگردانی بایت‌به‌بایت.
**Actual:** `phpcs exit=0`؛ `OK (123 tests, 731 assertions)`؛ PHPStan `[OK] No errors`؛ lint صفر خطا؛ `composer.json` معتبر؛ هر شش جهش با نامِ sniff شکستند و همه بازگردانی شدند.

**اثرِ واقعیِ نقص:** استانداردِ ناقص یعنی بخشِ بزرگی از کدِ منتشرشده هرگز قالب‌بندی، نام‌گذاری، i18n یا قواعد تفسیری را نمی‌سنجید — و `docs/RELEASE-GATES.md` همین را از قبل هشدار داده بود. دو مورد **رفتاری** بودند نه تزئینی:

1. **`curl_close()` داخلِ یک `try/finally`** در `CurlTransport` — deprecated از PHP 8.5، و از PHP 8.0 به‌بعد no-op. چون AGENTS.md §2 روی PHP 8.2+ قفل است، نه لازم بود و نه `finally`ای که فقط برای تضمینِ فراخوانیِ آن وجود داشت. حذف شد.
2. **`catch ( \Throwable )` کاملاً خالی** در `ZibalGateway::handle_wc_callback()` — تصمیمِ پرداختِ شده/نشده را بی‌صدا می‌بلعید. حالا `$paid = false` را اختصاص می‌دهد: هم صادقانه می‌گوید «نه، و دلیلش را نمی‌گوییم»، و هم بدنه دیگر خالی نیست.

**شش جهش، هرکدام بازگردانی شد و سبز:**

| # | جهش | خروجی |
|---|---|---|
| ۱ | بازگرداندنِ `curl_close( $ch );` | `Generic.PHP.DeprecatedFunctions.Deprecated` — `phpcs exit=1` |
| ۲ | خالی‌کردنِ دوبارهٔ `catch ( \Throwable )` در ZibalGateway | `Generic.CodeAnalysis.EmptyStatement.DetectedCatch` ×۲ — `exit=2`، **با این حال `phpunit` همچنان `OK (123/731)`** |
| ۳ | بازگرداندنِ `?:` در `bin/make-pot.php` | `Universal.Operators.DisallowShortTernary` — `exit=1` |
| ۴ | حذفِ docblockِ کلاسِ `TransportException` | `Squiz.Commenting.ClassComment.Missing` — `exit=1` |
| ۵ | حذفِ `<rule ref="WordPress"/>` | **۱۴۸ خطا** — `exit=۲` (جهتِ متضادِ انتظار؛ توضیح پایین) |
| ۶ | افزودنِ `==` شل + کامنتِ `//` روی تابع | `Universal.Operators.StrictComparisons.LooseEqual` + `Squiz.Commenting.FunctionComment.WrongStyle` — **`exit=2` با widening، `exit=0` بدون آن** |

جهش ۶ تنها‌کسی است که **خودِ widenedشدن** را اثبات می‌کند: زیرمجموعهٔ قدیمی هیچ‌کدام از این دو sniff را نمی‌بیند (`exit=0` روی همان کدِ مرتکب). جهش ۲ نکتهٔ روششناختیِ مهم‌تری دارد — ** sniff چیزی را می‌گیرد که سوئیت نمی‌گیرد**: با خالی‌شدنِ catch، PHPUnit سبز ماند و فقط phpcs شکست.

**جهش ۵ برعکسِ انتظار بود و علتش را اندازه گرفتم، نه اینکه کنار بگذارم:** حذفِ یک خط باعث شد خطاها از ۰ به **۱۴۸** برسد نه کم شود. بررسی نشان داد `WordPress-Docs` خودش **۱۵ زیر sniff خامِ `Squiz.Commenting`/`Generic.Commenting` را مستثنا کرده** — `ClosingDeclarationComment.Missing`، `FileComment.MissingSubpackageTag`، `FunctionComment.IncorrectParamVarName`، `Generic.Commenting.DocComment.ContentAfterOpen` و بقیه — و هر ۱۵ مورد با تطبیق مستقیم روی `vendor/wp-coding-standards/wpcs/WordPress-Docs/ruleset.xml` **تأیید** شد (۱۵/۱۵). بدونِ آن خط، `<rule ref="Squiz.Commenting">`ِ خودِ ruleset بی‌مهار اجرا می‌شود و قراردادهایی را می‌خواهد که WordPress عمداً کنار گذاشته. پس این خط دو کار هم‌زمان می‌کند: چک‌های WordPress را **اضافه می‌کند** و استثناهای WordPress را برای همان Squiz **می‌پذیرد**.

**پرشِ assertion از ۵۲۰ به ۷۳۱ (+۲۱۱) — اندازه‌گیری‌شده، نه حدس:** رفعِ catchِ خالی، `$this->addToAssertionCount(1)` را به `invoke_callback()` اضافه کرد که تست‌های بودجهٔ M-01 داخلِ حلقه صدایش می‌زنند. **۲۰۵ تکرارِ حلقه** (۶۰+۲۱+۶۱+۶۱ در چهار تست) **به‌علاوهٔ ۶ فراخوانیِ منفرد = ۲۱۱**، دقیقاً. مقایسهٔ `--log-junit` پیش و پس می‌گوید **۱۱ تست تغییر کردند و هیچ‌کدام دیگر**؛ سوئیت در اجرای مکرر قطعی است.

**بازگردانی:** هر فایل از پشتیبانِ `sha256`-دار بازگردانده شد و برابری با `diff`/`sha256` تأیید شد؛ `phpcs exit=0` و `OK (123 tests, 731 assertions)` پس از بازگردانی.

**⚠ اصلاح شده در T-022 — این جمله به‌صورت کلی نادرست بود.** ادعای «`pull_request` برای PRهای جدید در این مخزن run نمی‌سازد» اندازه‌گیری بعدی رد کرد: **هفت PR از هشت PR (`#18` و `#20` تا `#25`) اجرای `pull_request` روی head نهایی خود داشتند** و فقط head نهایی `#19` نداشت. جایگزینِ `gh workflow run CI --ref <branch>` روی همان head SHA همچنان معتبر است و شمارهٔ run در بدنهٔ PR نوشته می‌شود. جدول کاملِ اندازه‌گیری: **T-022**.

## T-019 — بستنِ شکاف‌های نام‌گذاری‌شدهٔ C-01 (CurlTransport، WcAuditLogger، یک خط در RialConverter و یک خط در ThemeMetadata)

**Input:** سطر C-01 در `docs/RELEASE-GATES.md` می‌نوشت: *«Still uncovered: `CurlTransport` and `WcAuditLogger` (both 0%), both `functions.php`, plus one method each in `RialConverter`, `ThemeMetadata` and `ZibalGateway`.»* اندازه‌گیری قبلی: `CurlTransport` ۰٪ از **۳۲ خط / ۳ متد**، `WcAuditLogger` ۰٪ از **۴ خط / ۱ متد**، به‌علاوهٔ `RialConverter::to_rial()` یک خطِ `throw` و `ThemeMetadata::validate_theme_json()` یک `return false`.
**Action:** چهار گروه تستِ جدید: `tests/Unit/CurlTransportTest.php` (۷ تست، با سرورِ `php -S` روی loopback که از `proc_open` ساخته می‌شود و اگر بالا نیامد **fail می‌کند نه skip**)، `tests/Unit/WcAuditLoggerTest.php` (۵ تست روی داده‌هایی که به `wc_get_logger()` می‌رسند)، یک تستِ `to_rial( 0.4, 'IRR' )` در `RialConverterTest` و یک تستِ JSONِ scalar در `ThemeMetadataTest`. برای اینکه `WcAuditLogger` در پروسهٔ تست زنده باشد، `wc_get_logger()` و `WC_Logger` به `tests/Support/wp-stubs.php` اضافه شدند و state روی `WpStubs::$logger_calls` ماند (همان دلیلِ `$option_overrides`).
**Expected:** هر گروه از خطوطِ هدف از فهرستِ خطوطِ اجرا‌نشده خارج شود؛ هر چهار گیت محلی `exit=0`؛ هفت جهش هرکدام `phpunit exit≠0` با نامِ تست.
**Actual:** `OK (137 tests, 770 assertions)`؛ `phpcs exit=0`؛ PHPStan `[OK] No errors`؛ lint صفر خطا؛ `composer.json` معتبر؛ هر هفت جهش با نامِ تستِ مربوطه شکستند و بایت‌به‌بایت بازگردانی شدند.

**اثرِ واقعیِ نقص:** کلاسِ حمل‌ونقلِ cURL — تنها جایی که این پلاگین واقعاً بایت روی سیم می‌فرستد — هرگز در سوئیت فراخوانی نشده بود، چون همه‌جا یک transport جای‌گزین سر کار بود. یعنی **هیچ‌کس تا امروز ثابت نکرده بود** که `post_json()` درخواست را به‌صورت JSON می‌فرستد، پاسخ را decode می‌کند، یا یک پاسخِ نامعتبر را به `TransportException` تبدیل می‌کند — سه‌چیزی که AGENTS.md §4 (جداکردن `result` از `status`) و §7 (هر ورودیِ پاسخ باید validation شود) مستقیماً به آن وابسته‌اند. `WcAuditLogger` هم صفر بود، یعنی هیچ تستی نمی‌گفت آیا رکوردِ حسابرسیِ پرداخت با کلیدِ `source=bamero-zibal` به WooCommerce می‌رسد یا نه — و بدونِ همان کلید، اپراتور هرگز نمی‌تواند این خطوط را در *WooCommerce > Status > Logs* پیدا کند.

**چرا `CurlTransportTest` سرور واقعی می‌سازد، نه double:** یک double به این تست می‌گفت «ما این آرگومان‌ها را به cURL دادیم» و هیچ‌چیز دربارهٔ اینکه آیا cURL واقعاً آن‌ها را می‌فرستد نمی‌گفت. پس یک `php -S` روی `127.0.0.1` با routerای که `/echo`، `/invalid`، `/scalar` و `/boom` را جواب می‌دهد ساخته شد. **هرگز فراتر از loopback نمی‌رود.** اگر سرور پس از ۱۰ تلاش بالا نیامد، تست **`fail` می‌کند نه `skip`** — یک skip بی‌صدا کلاس را دوباره به ۰٪ برمی‌گرداند و همان سبزِ دروغینِ T-008 را تکرار می‌کرد.

**نکتهٔ `BAMERO_PHP_BINARY`:** `PHP_BINARY` تحتِ phpdbg خودِ phpdbg را برمی‌گرداند که `-S` ندارد. متغیرِ محیطی `BAMERO_PHP_BINARY` راهِ فرار می‌دهد تا سوئیت زیرِ phpdbg هم برای تشخیصِ پوشش اجرا شود. در CI مقداری ندارد و از `PHP_BINARY` عادی استفاده می‌کند.

**تشخیصِ پوشش بدونِ driver (روشی که هزینه‌اش را دادم):** روی این ماشین نه pcov هست نه xdebug، نه `pecl` و نه `autoconf` (پس هیچ‌کدام قابلِ ساخت نیستند)، و php-code-coverage v11 درایورِ phpdbg را حذف کرده. phpdbg هم در PHP 8.5 `phpdbg_start_code_coverage()` را حذف کرده، اما `phpdbg_start_oplog()` هر opcodeِ اجراشده را با فایل و خطِ خودش ثبت می‌کند. با یک wrapperِ خارج از مخزن (`pdwrap.php`) این لاگ به یک subscriber روی رویدادِ `ExecutionFinished` PHPUnit وصل شد و با `ParsingFileAnalyser` روی خطوطِ اجراشده diff شد. **دو اشتباهِ پرهزینه، هرکدام یک اجرا:**

1. باید به `ExecutionFinished` گره بخورد نه به shutdown function — phpdbg وقتی اسکریپت با `exit()` تمام می‌شود shutdown را اجرا نمی‌کند، و `Application`ِ PHPUnit همیشه با `exit()` تمام می‌شود.
2. نباید لاگِ خام را `var_export` کرد: لاگِ opcodeِ سوئیتِ ۱۳۷تایی **۱۷ گیگابایت** خواست و کلِ پروسه با `exit=137` کشته شد (dump صفر بایت شد). diff داخلِ خودِ subscriber انجام شد تا خروجی فقط خطوطِ موردنظر باشد.

**نتیجهٔ تشخیص، خط به خط:**

| فایل | قبل | بعد | باقی‌مانده و دلیل |
|---|---|---|---|
| `CurlTransport.php` | **۳۲/۳۲ نپوشیده** | **۷** | یکی `L59` = `throw` ساختارِ `curl_init() === false` (**سقفِ دائمی**، PHPStan خودش این چک را می‌خواهد)؛ شش تای دیگر خطوطِ آرگومانِ چندخطیِ `curl_setopt_array()` هستند که oplog به‌اشتباه نپوشیده می‌بیند — تأیید با اینکه `ZibalClient` در CI **۱۰۰٪** گزارش شده و باز هم پنج خطِ مشابه در همین فهرست دارد |
| `WcAuditLogger.php` | **۴/۴ نپوشیده** | **۱** | فقط `L42` = زودترین `return`ِ داخلِ `function_exists('wc_get_logger')` — **سقفِ دائمی**؛ تنها محلِ ساختِ کلاس خودش محافظت‌شده است |
| `RialConverter.php` | ۱ خط (`L60`) | **۰** | `throw` مبلغِ گردشده به صفر، حالا با `to_rial( 0.4, 'IRR' )` اجرا می‌شود |
| `ThemeMetadata.php` | ۱ خط (`L79`) | **۰** | `return false`ِ داخلِ `is_array()`، حالا با پنج payloadِ scalar معتبر (`5`، `"bamero"`، `null`، `true`، `42.5`) اجرا می‌شود |
| `ZibalGateway.php` | ۵ خط | **۵** | پنج `exit;` (L228/L240/L255/L260/L311) — **سقفِ دائمی**؛ `wp_safe_redirect()` در تست جایی `throw` می‌کند که در production برمی‌گردد و بعد `exit` |

**سه سقفِ دائمی را حذف نمی‌کنم، و علتش را می‌نویسم:** هر سه اگر برای بالا بردنِ عدد پاک شوند، **دروغ** است نه بهبود. پنج `exit;`ِ `ZibalGateway` با `exit=0` کشتنِ PHPUnit (G-01، T-008) تمام می‌شوند؛ `throw`ِ `curl_init()` را خودِ PHPStan واجب می‌داند و حذفش یعنی `curl_init()` بدونِ چک استفاده شود؛ `return`ِ اولِ `WcAuditLogger` را فقط می‌توان با برداشتنِ محافظتش اجرا کرد — یعنی حذفِ یک guard ازِ یک کلاسِ حسابرسیِ پرداخت. عددِ پوشش یک هدف نیست، **کدِ صادق است.**

**هفت جهش، هرکدام `phpunit exit≠0` با نامِ تست، همه بازگردانی و بایت‌به‌بایت تأیید شدند:**

| # | جهش | خروجی |
|---|---|---|
| ۱ | `CURLOPT_POSTFIELDS => $payload` به `''` | `did not arrive at the server` |
| ۲ | `throw`ِ پاسخِ غیرJSON در CurlTransport به `return array()` | `test_a_non_json_body_raises_a_transport_exception` |
| ۳ | `throw`ِ پاسخِ scalar در CurlTransport به `return array()` | `test_a_scalar_json_body_raises_a_transport_exception` |
| ۴ | حذفِ `+ array( 'source' => 'bamero-zibal' )` در WcAuditLogger | `test_the_record_reaches_the_woocommerce_logger_with_its_source_key` |
| ۵ | غیرفعال‌کردنِ عادی‌سازیِ سطحِ log در WcAuditLogger | `test_an_unrecognised_level_degrades_to_info` |
| ۶ | `if ( $rial <= 0 )` به `if ( false )` در RialConverter | `test_rejects_an_amount_that_rounds_to_zero_rial` |
| ۷ | `return false` به `return true` در گاردِ `is_array()`ِ ThemeMetadata | `test_validate_theme_json_rejects_json_that_is_not_an_object` |

جهش ۱ در اولین تلاش **شکست نخورد** — `CURLOPT_HTTPGET` جایگزین شد و سوئیت سبز ماند. علتش این است که cURL با دیدنِ `CURLOPT_POSTFIELDS` خودش دوباره POST را فعال می‌کند، پس جهش اصلاً به رفتارِ تست‌شده نرسید. به `''` کردنِ خودِ body عوض شد و آن‌وقت شکست. **این را نگه داشتم چون نشان می‌دهد «جهش شکست خورد» لزوماً یعنی تستِ خوبی نداری، گاهی یعنی جهش به جایِ درست نخورده.**

**پرشِ assertion از ۷۳۱ به ۷۷۰ (+۳۹):** ۱۴ تستِ جدید (۷ CurlTransport + ۵ WcAuditLogger + ۱ RialConverter + ۱ ThemeMetadata) و ۱۳۷ تست در مجموع؛ شمارش با `phpunit` مستقیماً خوانده شد.

**بازگردانی:** هر فایل از پشتیبانِ `cp` گرفته شد، پس از جهش با `cmp` برابریِ بازگردانی تأیید شد و `git status` بعد از هر هفت جهش فقط همان هفت تغییرِ اصلیِ بچ را نشان داد.

**⚠ اصلاح شده در T-022 — دامنهٔ این ادعا اشتباه بود.** اجرا نشدنِ `pull_request` برای «#19 تا #21» نادرست است: **#20** (`694be5a` → اجرای `47020924976`) و **#21** (`14b1ffc` → اجرای `47026359679`) هر دو اجرای `pull_request` روی head نهایی خود دارند و هر پنج چکشان به PR متصل و سبز است. **`UNKNOWN` فقط برای head نهایی PR #19 (`eba88cf`) باقی می‌ماند** — چرا آن یکی اجرا نساخت، هنوز نامشخص است؛ مثلِ قبلی با `gh workflow run CI --ref <branch>` جبران می‌شود. دادهٔ کامل: **T-022**.

**عددِ نهاییِ پوشش از CI خوانده شد، نه پیش‌بینی شد** — روی این ماشین درایورِ پوشش نیست (نه pcov، نه xdebug، نه `pecl`، نه `autoconf` برای ساختشان، و php-code-coverage v11 درایورِ phpdbg را حذف کرده)، پس فقط pcovِ CI می‌تواند عددِ صادقانه چاپ کند. **PR #23، اجرای `pull_request` `47272742822` (head SHA `f0481c4` = HEAD محلی، ۵/۵ success):**

| | `main` `f39b32f` — run `47036869033` | PR #23 — run `47272742822` |
|---|---|---|
| `CurlTransport` | `Methods 0.00% (0/3)`, `Lines 0.00% (0/32)` | **`Methods 66.67% (2/3)`, `Lines 96.88% (31/32)`** |
| `WcAuditLogger` | `Methods 0.00% (0/1)`, `Lines 0.00% (0/4)` | **`Methods 0.00% (0/1)`, `Lines 75.00% (3/4)`** |
| `ThemeMetadata` | `Methods 66.67% (2/3)` | **`Methods 100.00% (3/3)`, `Lines 100.00% (25/25)`** |
| Summary — Classes | `50.00% (5/10)` | **`70.00% (7/10)`** |
| Summary — Methods | `79.49% (31/39)` | **`89.74% (35/39)`** |
| Summary — Lines | `75.63% (329/435)` | **`83.91% (365/435)`** |
| Suite | `OK (123 tests, 731 assertions)` | `OK (137 tests, 770 assertions)` |

**حساب و کتاب دقیقاً درمی‌آید و همین است که دلیلِ چاپش است:** `+4` متد = `CurlTransport` constructor + `last_http_code()` (۲)، `ThemeMetadata::validate_theme_json()` (۱)، `RialConverter::to_rial()` (۱). `+36` خط = `CurlTransport` ۳۱ + `WcAuditLogger` ۳ + `RialConverter` ۱ + `ThemeMetadata` ۱. `+2` کلاس = `CurlTransport` و `ThemeMetadata`.

**`WcAuditLogger` با `Lines 75.00%` هنوز `Methods 0.00%` است — تناقض نیست:** طبق `Report/Text.php:225` یک متد فقط وقتی شمرده می‌شود که پوششش دقیقاً ۱۰۰ باشد، و `log()` همان `L42`ِ غیرقابل‌دسترس را دارد. همین قاعده است که `CurlTransport` را `2/3` نشان می‌دهد: `post_json()` روی `31/32` است پس شمرده نمی‌شود.

**گیت‌های اجرای CI، هر پنج مورد success:** `PHP syntax (php -l)`، `PHPUnit (unit + coverage)`، `Zibal sandbox smoke (request -> verify -> inquiry)`، `PHPStan (level 6)`، `PHP_CodeSniffer`.

## T-020 — پوششِ باقی‌ماندهٔ C-01: دو `functions.php`، سه `patterns/*.php` و هر دو entrypoint

**چرا این دسته اهمیت دارد:** هیچ‌کدام از این‌ها به یک بررسیِ ایستا دیده نمی‌شوند. اگر `load_theme_textdomain` حذف شود، همهٔ متن‌های فارسی انگلیسی نمایش داده می‌شوند و هیچ assertion جایی شکست نمی‌خورد. اگر یکی از شش `add_theme_support()` از حلقه بیفتد، همان feature خاموش می‌شود. اگر استایل‌شیتِ child دیگر `bamero-style` را dependency خودش نداند، ترتیبِ CSS به‌جایِ تضمین، به ترتیبِ queue وابسته می‌شود. اگر child با priority 10 enqueue شود (نه 20)، overrideهایش **بی‌صدا** دیگر برندهٔ cascade نمی‌شوند و همهٔ assertionهای دیگرِ همان فایل سبز می‌مانند. و اگر یک pattern با تابعِ اشتباهِ escape ترجمه کند، برای همین رشته‌های فارسی **دقیقاً یکسان** رندر می‌شود — یعنی مقایسهٔ خروجی اصلاً نمی‌تواند ببیند. `AGENTS.md` §7 آخری را غیرقابل‌مذاکره کرده.

**دو فایل تست جدید:** `tests/Unit/ThemeBootstrapTest.php` (۱۰ تست) و `tests/Unit/PluginEntrypointRuntimeTest.php` (۳ تست).

**Input:** سوئیت کامل، `php vendor/bin/phpunit --no-coverage`
**Action:** اجرای ۱۵۰ تست
**Expected:** `OK`
**Actual:** `OK (150 tests, 845 assertions)`
**Evidence:** خروجی مستقیم PHPUnit؛ پرشِ assertion از **۷۷۰ به ۸۴۵ (+۷۵)** و از **۱۳۷ به ۱۵۰ تست (+۱۳)**.

**گیت‌های محلی، هر پنج مورد:**

| گیت | نتیجه |
|---|---|
| `phpunit --no-coverage` | `OK (150 tests, 845 assertions)` |
| `phpcs` | `exit=0`، ۰ خطا و ۰ هشدار |
| `phpstan analyse` (سطح ۶) | `[OK] No errors` |
| `php -l` روی `wp-content` + `tests` + `bin` | `exit=0` |
| `composer validate` | `./composer.json is valid` |

**دو استراتژیِ متضادِ بارگذاری، و اینکه تست‌ها چطور با آن کنار می‌آیند:** `bamero-zibal.php` هیچ کلاس/تابع/ثابتی declare نمی‌کند، پس می‌توان بعد از `WpStubs::reset()` دوباره `require`اش کرد — تنها راهِ ثبت دوبارهٔ hookها برای تست بعدی. هر دو `functions.php`ِ تم **تابعِ سراسری** declare می‌کنند، پس `require` دوم با `Cannot redeclare bamero_theme_setup()` fatal می‌شود؛ آن‌ها یک‌بار در `setUpBeforeClass()` بارگذاری می‌شوند و `setUp()` عمداً `WpStubs::reset()` را صدا نمی‌زند (چون دقیقاً همان registrationهایی را پاک می‌کند که تست‌ها آتش می‌زنند) و فقط آرایه‌هایِ ثبتِ خروجی را خالی می‌کند.

**قراردادِ ترتیب به‌صورتِ زوجِ واحد assert می‌شود، نه دو واقعیتِ جدا:** `assertSame` روی هر دو آرایه با هم — `bamero_enqueue_styles` با priority 10 و `bamero_child_enqueue_styles` با priority 20. جداگانه assert کردن سبز می‌ماند اگر جابه‌جا شوند، در حالی که WordPress 10 را قبل از 20 اجرا می‌کند. نسخه‌ها هم با دو header **متفاوت** (`1.2.3` در برابر `4.5.6`) و بعد با بازنویسیِ هر دو به `7.7.7` / `8.8.8` assert شده‌اند — همین است که ثابت می‌کند مقدار زنده از `WP_Theme::get( 'Version' )` خوانده می‌شود، نه اینکه با یک ثابت اتفاقی جور درمی‌آید.

**فیلترِ gateway دقیقاً یک‌بار آتش می‌خورد، عمداً:** دوباره آتش زدنِ `plugins_loaded` فیلتر را دوبار ثبت می‌کند و `apply_filters` آن‌وقت `ZibalGateway` را **دو بار** append می‌کند. پس بررسیِ deferral، بررسیِ include، ثبتِ فیلتر و semanticsِ append همه در **یک تست** با یک بار آتش زدن assert شده‌اند. آن تست با `assertFalse( class_exists( ZibalGateway::class, false ) )` شروع می‌شود: autoloadِ Composer همان‌قدر خوشحال کلاس را پیدا می‌کند که خطِ `require_once` از لیست حذف شده باشد، پس «کلاس وجود دارد» چیزی ثابت نمی‌کند مگر اینکه یک لحظه قبل **معلوم** نبوده باشد. بعد `get_included_files()` ثابت می‌کند حلقه واقعاً اجرا شده — این آرایه فقط فایل‌هایی را دارد که PHP در همین پروسه واقعاً include کرده.

**سه سقفِ دائمی، مستند و عمداً حذف‌نشده:**
1. بدنهٔ `if ( ! class_exists( ThemeMetadata::class ) ) { require_once … }` در هر دو `functions.php` (`L15`) — غیرقابل‌دسترس چون Composer با PSR-4 خودش `Bamero\Theme\ThemeMetadata` را load می‌کند و شرط همیشه false است؛ همان طبقه‌ای که `curl_init()` در CurlTransport دارد.
2. `return;` داخلِ `plugins_loaded` در `bamero-zibal.php` (`L37`، خروجِ زودهنگامِ نبودِ WooCommerce) — غیرقابل‌دسترس چون `tests/Support/wp-stubs.php` کلاس `WC_Payment_Gateway` را declare کرده؛ حذفِ آن double با fatal شدنِ `ZibalGateway extends \WC_Payment_Gateway` تمام می‌شود.
3. هر guardِ `defined( 'ABSPATH' ) || exit;` — فقط با **ندانستنِ** `ABSPATH` قابل‌اجراست، یعنی کشتنِ PHPUnit با `exit=0` (G-01، T-008).

**تشخیصِ پوششِ محلی این بار هم اجرا شد و **قابلِ اعتماد نبود** — پنهان نشده، نوشته شد، و به‌عنوانِ دلیل استفاده نشد:** خطوطِ اجرانشدهٔ `wp-content` عددِ **۱۳۹ → ۱۱۲** را نشان داد و هر سه `patterns/*.php` کامل از فهرست خارج شدند، اما این عدد قابلِ انتشار به‌عنوانِ دلیل نیست و سه دلیلِ مستقل دارد — هر سه بازتولید شده‌اند:

1. `phpdbg_end_oplog()` در اجرای کاملِ ۱۵۰تایی برای `bamero-zibal.php` **کلیدِ خطِ خراب** برگرداند (`538976288`، `1864397676`، … — قطعه‌های ۴بایتیِ ASCII با بایت‌چینیِ کوچک) کنارِ یک زیرمجموعهٔ درست.
2. **یک فایلِ واحد بسته به نحوهٔ اجرا فرق می‌کند:** `bamero-commerce.php` در اجرای کامل `L23` را اجراشده می‌بیند ولی وقتی فقط `PluginEntrypointRuntimeTest` فیلتر می‌شود **هیچ** خطی ثبت نمی‌کند؛ و `HposCompatibilityTest` **به‌تنهایی** خطوط `L27`/`L28` را ثبت می‌کند که اجرای کامل ثبت نمی‌کند.
3. یک بازتولیدِ حداقلی بیرون از مخزن ثابت کرد `defined( 'ABSPATH' ) || exit;` را **هرگز** حتی با اجرا شدن ثبت نمی‌کند، و داخلِ هر دو closureِ `add_action`ِ entrypoint هم در اجرایِ تک‌تستی ثبت نمی‌شود — با اینکه رد شدنِ `WpStubs::$filters === array( 'woocommerce_payment_gateways' )` خودش ثابت می‌کند آن بدنه اجرا شده.

**نتیجه، طوری نوشته می‌شود که بعداً قابلِ سوءبرداشت نباشد: oplog در این مخزن دلیل نیست.** دلیلِ واقعیِ این PR همان سوئیتِ اجراشده به‌همراهِ پانزده جهش و pcovِ CI است؛ oplog سرنخی است که حالا سه‌بار نادرست بودنش نشان داده شده.

**پانزده جهش، همه کشته شدند، همه بازگردانی و بایت‌به‌بایت تأیید شدند** (`cmp`؛ و `git status` بعد از هر کدام فقط همین فایل‌های بچ را نشان داد). چهاردهتاش `phpunit exit=1` با نامِ تستِ جدید؛ پانزدهمی `exit=255`.

| # | جهش | کشته‌شده توسط |
|---|---|---|
| ۱ | حذفِ `load_theme_textdomain()` | `test_after_setup_theme_loads_the_textdomain_and_registers_every_support` |
| ۲ | حذفِ `add_theme_support()` در حلقه | `test_after_setup_theme_loads_the_textdomain_and_registers_every_support` |
| ۳ | enqueueِ parent با priority 20 | `test_child_enqueues_after_the_parent_so_its_overrides_win` |
| ۴ | `style.css`ِ parent از مسیرِ stylesheet | `test_parent_stylesheet_is_enqueued_with_the_parent_version` |
| ۵ | handleِ اشتباهِ استایلِ parent | `test_parent_stylesheet_is_enqueued_with_the_parent_version` |
| ۶ | حذفِ dependencyِ parent در child | `test_child_stylesheet_is_enqueued_with_the_parent_as_a_dependency` |
| ۷ | enqueueِ child با priority پیش‌فرض 10 | `test_child_enqueues_after_the_parent_so_its_overrides_win` |
| ۸ | `style.css`ِ child از مسیرِ template | `test_child_stylesheet_is_enqueued_with_the_parent_as_a_dependency` |
| ۹ | patternِ `404`: `esc_html__` → `esc_attr__` | `test_block_patterns_translate_through_the_right_escaping_function` |
| ۱۰ | patternِ `no-results`: text domain → `bamero-child` | `test_block_patterns_translate_through_the_right_escaping_function` |
| ۱۱ | تغییرِ نامِ hookِ فیلترِ gateway | `test_plugins_loaded_loads_every_include_and_registers_the_gateway_filter` |
| ۱۲ | جایگزینیِ gateways به‌جایِ append | `test_plugins_loaded_loads_every_include_and_registers_the_gateway_filter` |
| ۱۳ | حذفِ `ZibalGateway.php` از لیستِ include | **دو تستِ `PluginBootstrapTest`** + `test_plugins_loaded_loads_every_include_and_registers_the_gateway_filter` |
| ۱۴ | حذفِ بدنهٔ حلقهٔ include | `test_plugins_loaded_loads_every_include_and_registers_the_gateway_filter` |
| ۱۵ | `require_once` به `require` در commerce | `exit=255`، `Fatal error: Cannot redeclare class Bamero\Commerce\RialConverter` |

جهش ۱۳ تنها موردی است که **سه** تست آن را می‌کشند — دو تستِ ایستای `PluginBootstrapTest` که متعلق به این PR نیستند. یعنی نیمهٔ runtime و نیمهٔ ایستایِ قراردادِ لیستِ include حالا مستقل از هم شکست می‌خورند. جهش ۱۵ تستی را با نام نمی‌کشد چون تجدیدِ تعریفِ کلاس fatal است؛ `exit=255` سیگنالِ درست همان است، و همین است که ادعایِ خودِ entrypoint («`require_once` دو مسیر را idempotent نگه می‌دارد») را قابلِ تست می‌کند به‌جایِ اینکه فقط در نثر ادعا شده باشد.

**عددِ نهاییِ پوشش از CI خوانده شد، نه پیش‌بینی شد** — روی این ماشین درایورِ پوشش نیست، پس فقط pcovِ CI می‌تواند عددِ صادقانه چاپ کند. **PR #24، دو اجرای مستقلِ `pull_request` به نام‌های `47284246405` و `47286099290` — هر دو ۵/۵ success و هر دو خروجیِ بایت‌به‌بایتِ یکسان** (دومی فقط amendِ مستنداتِ اولی است، پس یکسان بودنِ خروجی خودش چکی است مبنی بر اینکه چیزِ رفتاری جابه‌جا نشده). شمارهٔ دقیقِ اجرایِ هِدکامیت در بدنهٔ خودِ PR #24 آمده، چون squash هر SHAٔ میانی را ناخوانا می‌کند.

| | قبل (`main` `82068ab`، اجرای `47273674230`) | بعد (PR #24، اجرای `47284246405`) |
|---|---|---|
| Summary — Lines | `83.91% (365/435)` | **`96.53% (417/432)`** |
| Summary — Methods | `89.74% (35/39)` | `89.74% (35/39)` |
| Summary — Classes | `70.00% (7/10)` | `70.00% (7/10)` |
| خطوطِ پوشش‌نیافته | **۷۰** | **۱۵** |
| suite | `OK (137 tests, 770 assertions)` | `OK (150 tests, 845 assertions)` |

**اثباتِ حسابیِ اینکه ۵۲ خطِ تازه کجا نشسته:** جدولِ per-classِ هر دو اجرا **بایت‌به‌بایت یکسان** است — ده کلاس جمع‌شان `۳۵۹` خط است که `۳۵۲`تایشان پوشیده، در هر دو بار. پس کلِ اختلاف در باقی‌ماندهٔ non-class می‌نشیند: پوششِ non-class از `۱۳` به `۶۵` رسیده (یعنی `+۵۲`) و همان فایل‌هایی است که این بچ به آن‌ها دست زده. `git diff --stat 82068ab..HEAD -- wp-content` خالی است — چون این PR فقط به `tests/` و `docs/` دست می‌زند.

**`UNKNOWN`: مخرج ۴۳۵ → ۴۳۲ شد در حالی که درختِ production بایت‌به‌بایت ثابت است.** باقی‌ماندهٔ non-class از گزارش (`summary − ده کلاسِ فهرست‌شده`) `۷۶` خط قبل و `۷۳` خط بعد می‌شود، در حالی که `ParsingFileAnalyser` برای همین هفت فایل **۷۶** و برای کل `wp-content` **۴۳۶** می‌شمارد — همان اختلافِ pcov در برابر php-parser که برای `bamero-zibal.php` ثبت شده، حالا چهار خط و بدونِ تغییرِ منبع. هیچ فایلِ production، نه `phpunit.xml.dist`، نه filter و نه تنظیمات phpcs/phpstan بینِ این دو اجرا عوض نشده، پس علت از داخلِ این مخزن قابلِ شناسایی نیست. **عدد `۴۱۷/۴۳۲` دقیقاً همان‌طور که pcov چاپ کرده گزارش می‌شود و دستکاری یا نرمال‌سازی نشده** — هر کار دیگری اختراعِ عددی است که `AGENTS.md` §6 ممنوع کرده. این نتیجه را تضعیف نمی‌کند: سودِ ۵۵خطی (و دقیقاً ۵۲ خطِ پوشیدهٔ تازه) از *خطوطِ پوشیده* حساب می‌شود که فقط بالا رفته، و پانزده جهشِ بالا همان چیزی است که ثابت می‌کند assertionهای جدید گاز می‌گیرند.

**باقی‌ماندهٔ C-01 بعد از PR #24:** چیز جدیدی باز نمانده — سقف‌های بالا و آنچه pcovِ CI روی شاخه‌های غیرقابل‌دسترسِ `bamero-zibal.php` گزارش کند.

**⚠ اصلاح شده — پرانتزِ بالا نادرست بود، در هر دو بخشش.** ادعای «ناهنجاری برای همین PR هم رخ داد و `gh workflow run` همان جایگزین است» با اندازه‌گیریِ مستقیم باطل می‌شود:

- **ناهنجاری برای PR #24 رخ نداد.** شاخهٔ `c01-theme-entrypoints` سه اجرای `pull_request` دارد، روی هر سه head: `47284246405` (`233ed00`)، `47286099290` (`d113729`) و `47286623702` (`72f1e36` = head نهایی، با ۵ چک). خروجی: `gh api 'repos/mojimoji17/Bamero/actions/runs?branch=c01-theme-entrypoints'`.
- **`gh workflow run` برای این PR هرگز استفاده نشد.** فهرستِ کاملِ اجراهای `workflow_dispatch` در مخزن یازده مورد است و هیچ‌کدام روی این شاخه نیستند (شاخه‌های `coverage-c01`، `phpcs-full-wordpress`، `theme-font-bundle`، `test-hpos-declare-coverage`، `security-m02-sanitize-gateway-options` و `main`).

**چرا این اصلاحِ چهارمی است:** T-022 سه ادعا (T-015، T-018، T-019) را اصلاح کرد و همین جملهٔ T-020 را نگشت — در حالی که **خودِ T-02۲ هم داده‌اش را داشت و هم جمله‌ای که با آن می‌جنگید:** جدولِ T-022 برای `#24` می‌نویسد `72f1e36` ← **5** چک، و بندِ «Evidence»ِ T-022 می‌گوید «خودِ `#24` … اجرای مستقلِ `pull_request` داشت». یعنی نقص در *کاوشِ ادعاها* بود نه در داده؛ پس این بار هر دو اصلاح با هم ثبت می‌شوند: شمارِ اجرای `#24` در T-022 هم «دو» بود و **سه** تاست (`47284246405`، `47286099290`، `47286623702`). درس: دادهٔ درستِ یک اصلاح، به‌تنهایی ادعایِ باقی‌مانده‌ای را که با آن ناسازگار است پیدا نمی‌کند — باید ادعاها را هم گشت، نه فقط داده‌ها را.

## T-021 — الزامِ کفِ پوشش (بندِ باقی‌ماندهٔ C-01)

**چرا این بند اصلاً باز مانده بود:** `RELEASE-GATES.md` می‌نوشت «coverage اندازه‌گیری می‌شود ولی هیچ threshold‌ای اجرا نمی‌شود — چون هیچ baseline صادقی برای اجرا کردن وجود ندارد». این جمله درست بود تا وقتی چهار اجرای CI دقیقاً یک عدد چاپ کردند: `Lines 96.53% (417/432)` در اجراهای `47284246405`، `47286099290`، `47286623702` (PR #24) و `47286918592` (main). چهار اندازه‌گیریِ یکسان یعنی baseline، نه امید — پس دیگر بهانه‌ای برای باز ماندن نبود.

**چه چیزی اجرا می‌شود و چه چیزی عمداً نه:** `bin/check-coverage-floor.php` بلوکِ `Summary:`ِ فایلِ `phpunit.out` را می‌خواند و اگر زیرِ **95.00%** باشد jobِ PHPUnit را قرمز می‌کند. فقط `Lines` اجرا می‌شود. `Methods` (`89.74%`) و `Classes` (`70.00%`) اجرا نمی‌شوند و این غفلت نیست: `WcAuditLogger::log()` با `Methods 0.00%` و `Lines 75.00%` نمایش داده می‌شود چون `Report/Text.php:225` یک method را فقط با پوششِ دقیقاً 100% حساب می‌کند، و خطِ پوشش‌نیافتهٔ داخلش یکی از سقف‌های دائمیِ بالاست. گذاشتنِ gate روی `Methods` یعنی gate روی یک سقف — همان اشتباهِ حذفِ کد برای بالا بردنِ عدد.

**چرا 95.00 و نه عددی نزدیک‌تر:** مبنا 96.53% است پس کف 1.53 پایین‌تر می‌نشیند، و این حاشیه تنبلی نیست — همان `UNKNOWN`ِ ثبت‌شده بالا است. خودِ مخرج از ۴۳۵ به ۴۳۲ رفت **بدونِ هیچ تغییرِ منبع**، و روی T=432 هر خط 0.23 امتیاز می‌ارزد؛ کفی داخلِ این نویز بدونِ دلیل قرمز می‌شود و gate‌ای که بی‌دلیل غر می‌زند ازِ بی‌ gate بدتر است. حاشیه حدودِ شش خط را جذب می‌کند و هنوز همان تغییری را می‌کشد که برایش ساخته شده: حذفِ یک مسیرِ کاملِ کد از سوئیت (خودِ `CurlTransport` 31 خط، حدودِ 7 امتیاز). **بعد از حل شدنِ `UNKNOWN`ِ مخرج سفت‌ترش کن؛ هرگز برای سبز کردنِ یک buildِ قرمز شل‌ترش نکن.**

**روی ورودیِ خالی هم شکست می‌خورد، عمداً:** فایلی که خوانده نمی‌شود، `Summary:` ندارد، یا صفر خطِ اجرانشده دارد → exit 1. checkerی که وقتی چیزی برای اندازه‌گیری نیست سبز برمی‌گردد دقیقاً همان false green است که guardِ بنرِ PHPUnit دو خط بالاتر در همان workflow جلویش را می‌گیرد.

**خودِ entry point تست شده، چون guardِ خاموش دیده نمی‌شود:** اسکریپت فقط وقتی اجرا می‌شود که `realpath( $argv[0] ) === __FILE__` (همان الگوی `bin/make-pot.php`)؛ اگر این شرط هرگز true نمی‌شد، فایل بدونِ هیچ بررسی‌ای exit 0 می‌داد و CI برای همیشه سبز می‌ماند. پس تست آن را به‌عنوان **پروسهٔ واقعی** (`proc_open`) سه بار اجرا می‌کند — گزارشِ بالای کف، گزارشِ زیر کف، و بدونِ آرگومان — و exitهای 0، 1، 1 را assert می‌کند. تستِ واحدِ خودِ parser این حالتِ خرابی را هرگز نمی‌دید.

**و خطِ خودِ workflow هم assert می‌شود:** `test_ci_invokes_the_floor_check_after_the_false_green_guard()` فایل `.github/workflows/ci.yml` را می‌خواند، وجودِ فراخوانی را الزامی می‌کند و اینکه **بعدِ** guardِ false-green بیاید — پس حذفِ gate از CI سوئیت را قرمز می‌کند، نه اینکه بی‌صدا همین شکافِ تازه‌بسته‌شده را دوباره باز کند.

**Input:** `php vendor/bin/phpunit --no-coverage`
**Action:** اجرای سوئیت
**Expected:** `OK`
**Actual:** `OK (158 tests, 871 assertions)`
**Evidence:** خروجی مستقیم PHPUnit؛ پرش از **150 تست / 845 assertion** به **158 / 871** (+8 تست، +26 assertion).

**گیت‌های محلی، هر پنج مورد:**

| گیت | نتیجه |
|---|---|
| `phpunit --no-coverage` | `OK (158 tests, 871 assertions)` |
| `phpcs` | `exit=0`، ۰ خطا و ۰ هشدار |
| `phpstan analyse` (سطح ۶) | `[OK] No errors` |
| `php -l` روی `wp-content` + `tests` + `bin` | `exit=0` |
| `composer validate` | `./composer.json is valid` |

**هفت جهش، همه کشته شدند، همه بازگردانی و بایت‌به‌بایت تأیید شدند** (هارنس بعد از هر کدام فایل را دوباره می‌خواند و مقایسه می‌کند؛ `git status` فقط فایل‌های همین بچ را نشان داد). هر هفت‌تا `phpunit exit=1` با نامِ تست:

| # | جهش | کشته‌شده توسط |
|---|---|---|
| ۱ | حذفِ `php bin/check-coverage-floor.php phpunit.out` از `ci.yml` | `test_ci_invokes_the_floor_check_after_the_false_green_guard` |
| ۲ | حذفِ guardِ `grep` از `ci.yml` | `test_ci_invokes_the_floor_check_after_the_false_green_guard` |
| ۳ | کفِ `95.0` → `99.0` | `test_the_floor_is_the_documented_value` + تستِ CLI |
| ۴ | دروازهٔ `Summary:` به نامِ یک کلاس اشاره کرد → parser عددِ `31/32` را می‌خواند | `test_the_summary_figure_is_read_and_not_a_per_class_one` + دو تستِ دیگر |
| ۵ | verdictِ زیرِ کف `0` برمی‌گرداند | `test_the_verdict_passes_at_or_above_the_floor_and_fails_below_it` + تستِ CLI |
| ۶ | شاخهٔ «گزارش موجود نیست» `0` برمی‌گرداند | `test_a_missing_or_unparsable_report_fails_instead_of_passing` |
| ۷ | guardِ entry point هرگز fire نمی‌شود (`&& false`) | `test_the_cli_entry_point_fires_and_returns_the_right_codes` |

جهش ۴ همان چیزی است که ثابت می‌کند parser **بلوکِ Summary** را می‌خواند نه اولین `Lines:`ِ موجود: با جابه‌جاییِ دروازه به `Bamero\Zibal\CurlTransport`، checker با خوشحالی `96.88% (31/32)` گزارش می‌کند و روی یک کلاسِ واحد gate می‌گذاشت. جهش ۷ همان چیزی است که وجودِ خودِ guard را مشاهده‌پذیر می‌کند.

**دو دستورِ خودِ workflow روی یک گزارشِ واقعیِ CI اجرا شد، نه روی نمونهٔ ساختگی:** بنرِ `OK (…)` و بلوکِ پوشش از لاگِ اجرای `47286918592` استخراج شد، `grep`ِ false-green اجرا شد، و checker چاپ کرد `Coverage: 96.53% (417/432), floor 95.00% - passed.` با **exit 0**. همان فایل با `417/432` که به `407/432` تغییر کرد چاپ کرد `…FAILED, coverage fell below the floor.` با **exit 1**، و مسیرِ ناموجود چاپ کرد `no report at … Refusing to pass without a measurement.` با **exit 1**.

**`UNKNOWN`:** مخرجِ pcov (۴۳۵ → ۴۳۲ بدونِ تغییرِ منبع) همچنان باز است و دلیلِ همین است که کف روی 95.00 نشسته نه 96.00.

## T-022 — اصلاحِ رکوردِ ناهنجاریِ `pull_request` (سه ادعا، دو تا نادرست)

**چرا اینجا است و نه یک ID جدید در `RELEASE-GATES.md`:** `C-12` درسِ این مخزن است که ID پشتیبانی‌نشده ساختنی نیست. این کار فقط رکوردِ شواهد را اصلاح می‌کند؛ `T-`ها شمارهٔ گواهی‌اند و `T-022` دنبالهٔ طبیعیِ `T-021` است. هیچ بک‌لاگ جدیدی ساخته نشد.

**Input:** سه ادعا ثبت‌شده بود: (۱) T-015 — «`pull_request` برای PR #19 هیچ اجرایی نساخت … رویدادهای خودِ GitHub هم هیچ رویدادی برای #19 را ثبت نمی‌کند»؛ (۲) T-018 — «`pull_request` event برای PRهای جدید در این مخزن run نمی‌سازد»؛ (۳) T-019 — «چرا `pull_request` برای PRهای #19 تا #21 اجرا نشد ولی برای #22 و #23 اجرا شد».

**Action:** برای هر هشت PR از `#18` تا `#25`: `gh pr view <n> --json number,headRefName,headRefOid,mergedAt,statusCheckRollup`، و سپس برای **head نهاییِ هر کدام** `gh api repos/mojimoji17/Bamero/actions/runs?head_sha=<SHA کامل>&per_page=50`. به‌علاوه فهرست کامل همهٔ اجراهای `pull_request` (`?event=pull_request&per_page=100`) و اجرای هر سه head شاخهٔ PR #19.

**Expected:** اگر ادعاها درست باشند، `#20` و `#21` نباید اجرای `pull_request` داشته باشند.

**Actual:** **ادعا ۲ و ۳ نادرست بودند.** جدول عیناً از خروجی `gh`:

| PR | head نهایی | اجرای `pull_request` روی همان SHA | چک‌های متصل به PR |
|---|---|---|---|
| #18 | `76de1aa` | `46923489149` | **5** |
| **#19** | **`eba88cf`** | **ندارد** — فقط `workflow_dispatch` `46931375274` | **0** |
| #20 | `694be5a` | `47020924976` | **5** |
| #21 | `14b1ffc` | `47026359679` | **5** |
| #22 | `ae8a6b0` | `47036151253` | **5** |
| #23 | `368a556` | `47273528412` | **5** |
| #24 | `72f1e36` | `47286623702` | **5** |
| #25 | `86e2b37` | `47506708241` | **5** |

**سه نتیجه، هر سه از خروجی مستقیم، نه از حافظه:**

**۱ — ناهنجاری دقیقاً «یک head» است، نه «سه PR» و نه «این مخزن».** فقط head نهایی `#19` اجرای `pull_request` ندارد. ادعاهای «PRهای جدید» (T-018) و «#19 تا #21» (T-019) هر دو اصلاح شدند؛ ادعای T-015 که محدود به خودِ #19 بود **درست ماند**، فقط دامنه‌اش از «این مخزن» به «این head» تنگ‌تر شد.

**۲ — «نبودنِ اجرا» سه منشأ متفاوت داشت، و هر سه اندازه‌گیری شد نه استنباط.** ساختِ اجرای `pull_request` را با `gh pr view --json createdAt` در برابر `created_at` خودِ اجرا مقایسه کردم، و زمانِ دسترسیِ خودم (`workflow_dispatch`) را به‌عنوان «لحظهٔ بررسی»:

| شاخه / PR | ساختِ PR | ساختِ اجرای `pull_request` | دسترسیِ من (`workflow_dispatch`) |
|---|---|---|---|
| #20 `test-hpos-declare-coverage` | `02:35:20` | `02:35:25` (**۵ ثانیه بعد**) | `02:35:31` — **۶ ثانیه *بعد از* ساختهٔ اجرا** |
| #21 `theme-font-bundle` (head دوم) | `03:14:12` (head اول) | `03:16:24` | `03:16:21` — **۳ ثانیه *قبل از* ساختهٔ اجرا** |
| #22 `phpcs-full-wordpress` | `04:33:32` | `04:33:36` (**۴ ثانیه بعد**) | `04:33:57` — **۲۱ ثانیه *بعد از* ساختهٔ اجرا** |
| #25 `c01-coverage-floor` | `09:55:18` | `09:55:22` (**۴ ثانیه بعد**) | — |
| #26 (همین PR) | `10:18:28` | `10:18:32` (**۴ ثانیه بعد**) | — |

سه نتیجه، که یکی از آن‌ها **اصلاحِ نوشتهٔ خودِ همین T است**:

- **(a)** ساختِ اجرای `pull_request` عادتاً **۴ تا ۵ ثانیه** بعد از ساختِ PR می‌آید. پس عبارتِ پیشینِ «ساخت با تأخیر انجام می‌شود» — که از فاصلهٔ دسترسیِ من استنباط شده بود — **حذف شد**؛ تأخیرِ دقیقه‌ای اندازه‌گیری نشده بود و با این داده هم نادرست است.
- **(b)** در **#21** اجرای `pull_request` **۳ ثانیه بعدِ** دسترسیِ من ساخته شد؛ پس در لحظهٔ بررسی واقعاً وجود نداشت — «هنوز ساخته نشده بود» در آن یک مورد درست است.
- **(c)** در **#20 و #22** اما اجرا **قبل از** دسترسیِ من ساخته شده بود (۶ و ۲۱ ثانیه قبل) — یعنی نتیجهٔ «اجرا ندارد» حتی در لحظهٔ بررسی هم غلط بوده، نه فقط در ثبتِ بعدی.

**درسِ عملی، ثبت می‌شود:** پنجره ثانیه‌ای است؛ یک بررسیِ تنها قابلِ اتکا نیست و `gh workflow run` نباید جایگزینِ یک بررسیِ دوم شود. همین است که `UNKNOWN`ِ بعدی را از یک مسابقهٔ زمانی به یک ناهنجاریِ واقعی تبدیل می‌کند.

**۳ — شاخهٔ #19 دو اجرای `pull_request` برای head های *قدیمی‌تر* دارد، هر دو *بعد از* merge.** `aac8ef1` → `46932119133` ساعت `17:10:12` و `c120f20` → `46932333533` ساعت `17:12:11`، در حالی که PR ساعت `17:07:13` merge و شاخه حذف شد. پس رویدادِ `pull_request` برای آن دو head **بعد از** merge هم رسیده — همین است که فرضیهٔ سادهٔ «حذفِ شاخه جلوی ساخت را گرفت» را برای head نهایی نامعتبر می‌کند.

**`UNKNOWN` باقی‌مانده:** چرا head نهایی `eba88cf` هیچ اجرای `pull_request` نساخت، در حالی که head های قدیمی‌ترِ همان شاخه بعد از merge هم ساخته شدند. فرضیهٔ «ساختِ اجرا از فاصلهٔ push تا merge در `17:07:13` بیشتر طول کشید» با اندازه‌گیریِ بند (a) و با دادهٔ خودِ همان شاخه ناسازگار است: ساخت عادتاً **۴ تا ۵ ثانیه** است، پس این فرضیه فقط وقتی جایی برایش می‌ماند که push و merge چند ثانیه بیشتر فاصله نداشته باشند — و حتی آن‌وقت هم اجرای دو head قدیمی‌ترِ همان شاخه **بعد از** merge ساخته شده‌اند، که خودش نقضش می‌کند. پس تأیید نشده و به‌صورت `UNKNOWN` می‌ماند. **بدونِ نتیجه‌گیری بیش از اندازه:** هر علتی که داشته باشد، فقط این یک head را گرفته است.

**پیامدِ H-03 — مهم‌ترین بخشِ این T:** PR **#19** (تغییر امنیتیِ پرداخت، M-02) با **`statusCheckRollup` خالی** وارد `main` شد: GitHub هیچ چکی به PR متصل نکرد و هیچ چکی هم لازم نبود. اجرای دستی `46931375274` روی همان SHA سبز بود، اما `workflow_dispatch` چیزی به PR گزارش نمی‌دهد — پس رکوردِ خودِ GitHub از این merge می‌گوید «هیچ چکی اجرا نشد». این دقیقاً همان H-03 است، حالا **با یک موردِ رخ‌داده** به‌جای یک تنظیمِ غلطِ صرف. هر هفت PR دیگر ۵ چکِ متصل دارند.

**Evidence:** خروجی مستقیم `gh pr view --json …` و `gh api …/actions/runs?head_sha=…` برای هر هشت PR و هر پنج SHA؛ جدول‌های بالا عیناً از همان خروجی‌اند. جایگزینِ `gh workflow run CI --ref <branch>` همچنان معتبر است و برای PRهایی که اجرای `pull_request` دارند هم بی‌خطر است — خودِ `#24` **سه** اجرای مستقلِ `pull_request` داشت (`47284246405`، `47286099290`، `47286623702`).

**⚠ تکمیلِ بعداً — کاوشِ ادعاها ناقص بود و یک ادعای نادرستِ چهارم را جا انداخت.** این T سه ادعا را گشت (T-015، T-018، T-019) و جملهٔ پرانتزیِ **T-020** را ندید — جمله‌ای که می‌گفت ناهنجاری برای PR #24 هم رخ داده و `gh workflow run` جایگزینش بود. هر دو بخشِ آن نادرست است و در همین فایل، بندِ «Evidence» بالا و جدولِ `#24`، خودشان با آن می‌جنگیدند. اصلاحِ کامل در T-020 ثبت شده. **درس:** دادهٔ درستِ یک اصلاح، ادعایِ باقی‌مانده‌ای را که با همان داده ناسازگار است پیدا نمی‌کند — باید ادعاها را هم گشت.

**بازگردانی:** این T فقط سند است؛ هیچ فایلِ کدی تغییر نکرده (`git diff --stat` روی `wp-content` خالی است).

## T-023 — شکافِ guardِ یکپارچگیِ اسناد: `docs/RUNBOOK.md` پوششِ داده نشده بود

**چطور پیدا شد (بازبینیِ قاعدهٔ ۱، نه حدس):** بعد از merge شدن PR #28، `docs/RUNBOOK.md` به‌عنوان سندِ جدیدِ Gate 6 اضافه شد و `README.md` به آن لینک داد. اما `DocsIntegrityTest` یک **لیستِ hardcoded** از هشت سند داشت و `docs/RUNBOOK.md` داخلش نبود — یعنی **حذفِ فایل، سوئیت را سبز نگه می‌داشت** و README به هیچ‌جا اشاره می‌کرد. دقیقاً همان نقصی که docblockِ خودِ کلاس می‌گفت برایش ساخته شده: «a renamed or deleted document fails the suite instead of quietly becoming a broken link». تستِ hardcoded نمی‌تواند سندِ *بعدی* را ببیند، برای همین راه‌حل لیست را بیشتر نکرد — **مسیرها را از خودِ سند استخراج می‌کند.**

**دو تستِ جدید، دو جهتِ مکمل:**

1. `test_local_paths_named_in_entrypoint_documents_exist()` — هر توکنِ backticked در `README.md` و `CONTRIBUTING.md` که **شامل `/` باشد و پسوندِ شناخته‌شده داشته باشد**، به‌عنوان مسیرِ نسبی خوانده می‌شود و باید وجود داشته باشد. توکن‌های بدونِ `/` عمداً حذف می‌شوند: `composer.json` و `config.platform.php` و `ZibalGateway.php` یک کلیدِ composer و نامِ فایل در متن‌اند نه مسیر از ریشه — assert کردن روی آن‌ها guard را برای دلایلی بی‌ربط به لینکِ خراب قرمز می‌کرد.
2. `test_every_document_in_docs_is_reachable_from_an_entrypoint()` — جهتِ برعکس: هر `docs/*.md` باید از یکی از `README.md` / `CONTRIBUTING.md` / `CHANGELOG.md` نام‌برده شود. فایلی که هیچ‌کس به آن لینک ندهد، یا فایلی است که کسی نمی‌خواند، یا نتیجهٔ rename‌ای است که فقط یک طرفِ لینکش را به‌روز کرده‌اند.

**Input:** `php vendor/bin/phpunit --no-coverage`
**Action:** اجرای سوئیت
**Expected:** `OK`
**Actual:** `OK (160 tests, 899 assertions)`
**Evidence:** خروجی مستقیم PHPUnit؛ پرش از **158 تست / 871 assertion** به **160 / 899** (+2 تست، +28 assertion).

**گیت‌های محلی، هر پنج مورد:**

| گیت | نتیجه |
|---|---|
| `phpunit --no-coverage` | `OK (160 tests, 899 assertions)` |
| `phpcs` | `exit=0`، ۰ خطا و ۰ هشدار |
| `phpstan analyse` (سطح ۶) | `[OK] No errors` |
| `php -l` روی `wp-content` + `tests` + `bin` | `exit=0` |
| `composer validate` | `./composer.json is valid` |

**سه جهش، هر کدام دقیقاً تستِ خودش را کشت، همه بازگردانی شدند:**

| جهش | Input | Expected | Actual | Evidence |
|---|---|---|---|---|
| **M1** حذفِ `docs/RUNBOOK.md` | `rm docs/RUNBOOK.md` | شکست با نامِ سند | `exit=1`، **دو شکست**: `test_documents_referenced_by_contributing_exist_and_are_non_empty` («CONTRIBUTING.md relies on docs/RUNBOOK.md, which does not exist.») و `test_local_paths_named_in_entrypoint_documents_exist` («README.md names \`docs/RUNBOOK.md\`, which does not exist») | خروجی کاملِ PHPUnit |
| **M2** لینکِ خراب در README (موردی که لیستِ hardcoded هرگز نمی‌دید) | `sed` روی README: \`docs/RUNBOOK.md\` → \`docs/NOT-A-DOC.md\` | شکست با نامِ مسیر | `exit=1`، **یک شکست**: `test_local_paths_named_in_entrypoint_documents_exist` («README.md names \`docs/NOT-A-DOC.md\`, which does not exist») | خروجی کاملِ PHPUnit |
| **M3** سندِ یتیم | ساختِ `docs/zz-orphan.md` بدونِ هیچ لینکی | شکست با نامِ سند | `exit=1`، **یک شکست**: `test_every_document_in_docs_is_reachable_from_an_entrypoint` («docs/zz-orphan.md is cited by no entrypoint document») | خروجی کاملِ PHPUnit |

**بازگردانی، پس از هر سه جهش:** `OK (160 tests, 899 assertions)` و `git status --porcelain` فقط ` M tests/Unit/DocsIntegrityTest.php` را نشان داد — یعنی هیچ جهشی در درخت باقی نمانده.

**چیزی که ادعا نمی‌شود:** این guard جایِ reviewِ انسانی را نمی‌گیرد. اگر کسی همزمان هم فایل را حذف کند و هم همهٔ لینک‌هایش را، لیستِ `$required` تنها چیزی است که جلویش می‌ایستد — و به‌همین دلیل `docs/RUNBOOK.md` به آن لیست هم اضافه شد، نه فقط به تستِ استخراجی.

**بازبینیِ منفیِ همین اجرا (ثبت می‌شود، چون خالی بودن هم شواهد است):** ادعاهای «سقف‌های دائمی» با اندازه‌گیری دوباره **تأیید شدند و هیچ‌کدام نادرست نبود** — `ZibalGateway` پنج `exit;` دقیقاً روی خطوط `228/240/255/260/311`، `CurlTransport` استثنا روی `59`، `WcAuditLogger::log()` بازگشتِ زودهنگام روی `42`، هر دو `functions.php` روی خط `15`، و `bamero-zibal.php` روی `37`. چون PR #22 (باز کردن phpcs) همین فایل‌ها را ویرایش کرده بود، این عددها خط‌به‌خط بازشمرده شدند نه به‌خاطر سپرده‌شده.

**بازگردانی:** تست‌های تازه فقط `tests/Unit/DocsIntegrityTest.php` را تغییر می‌دهند؛ `git diff --stat` روی `wp-content` خالی است.

## T-024 — بازاندازه‌گیریِ ادعاهای به‌ظاهرِ حالِ `RELEASE-GATES.md` (شش عدد کهنه، و یک heading که کارِ اشتباه می‌کرد)

**چرا (قاعدهٔ ۱):** T-023 نشان داد ادعاهای *سندی* می‌توانند با وجودِ دادهٔ درست در همان مخزن کهنه بمانند. پس ادعاهای عددیِ خودِ backlog هم بازخوانی شدند — نه با حافظه، بلکه با جدولِ per-classِ یک اجرای واقعیِ CI.

**Input:** خروجیِ `gh run view 47512670551 --log` (PR #30، head `47d73fd`)، بلوکِ `Summary:` و جدولِ per-class.
**Action:** مقایسهٔ ردیف‌به‌ردیفِ «Still uncovered»ِ `docs/RELEASE-GATES.md` با همان جدول.
**Expected:** اگر جمله حالِ را توصیف می‌کند، اعدادش باید با اجرای امروز یکی باشد.
**Actual:** **هر شش عددِ کلاسیِ آن جمله کهنه بود** — و فقط دوتایشان نشانِ superseded داشتند.
**Evidence:** جدولِ زیر عیناً از همان لاگ؛ فایل با `git diff` اصلاح شد.

| کلاس / معیار | ادعای قدیمی | اندازه‌گیری‌شده در `47512670551` | حکم |
|---|---|---|---|
| `RialConverter` Methods | `50.00% (1/2)` | `100.00% (2/2)` | کهنه (PR #23) |
| `ThemeMetadata` Methods | `66.67% (2/3)` | `100.00% (3/3)` | کهنه (PR #23) |
| `ZibalGateway` Methods | `80.00% (4/5)` | `71.43% (5/7)` | کهنه **و گمراه‌کننده** — مخرج از ۵ به ۷ رفته، یعنی کلاس دو method گرفته، نه اینکه پوشش افت کرده باشد. *کدام PR اضافه کرده اثبات نشده، پس انتسابی ادعا نمی‌شود.* |
| `ZibalGateway` Lines | `95.00% (76/80)` | `95.05% (96/101)` | کهنه — ۲۱ خط به کلاس اضافه شده |
| `CurlTransport` Lines | `0%`، «غایب از جدول» | `96.88% (31/32)` | کهنه، قبلاً با نشانِ PR #23 علامت‌خورده |
| `WcAuditLogger` Lines | `0%`، «غایب از جدول» | `75.00% (3/4)` | کهنه، قبلاً با نشانِ PR #23 علامت‌خورده |

**درسِ ثبت‌شده:** نشانِ supersession باید **هر ادعایی را که بازنشسته می‌کند نام ببرد.** نشانِ قدیمی دو عدد از شش تا را نام برده بود اما طوری نوشته شده بود که انگار کلِ جمله را پوشش می‌دهد؛ چهار عدد دیگر سال‌ها به‌صورتِ واقعیتِ حال خوانده می‌شدند. (هر دو `functions.php` واقعاً هنوز غایب‌اند — کلاس نیستند؛ آن بخشِ جمله هرگز غلط نبود.)

**heading — دومین ادعا، ساختاری:** `### Still open (executable without a human)` می‌گفت زیرِ این عنوان کاری هست که بدونِ انسان شدنی است. بازبینیِ تک‌تکِ موارد نشان داد **هیچ‌کدام شدنی نیست**: M-02 نیاز به دانستنِ production یا staging دارد (`UNKNOWN`)، M-06 تغییرِ پرداختِ §5 است (تأییدِ owner)، M-07 تصمیمِ محصول است (owner)، L-11 به runtimeِ staging نیاز دارد، C-10/C-11 به runtime، `.mo` سه دلیلِ بالا، و G-01/C-01/ADR-001 بسته شده‌اند. به‌جای حذفِ عنوان (که سازوکارِ پذیرشِ آیتم را از بین می‌برد)، یک **وضعیتِ تاریخ‌دار** زیرش اضافه شد که می‌گوید الان هیچ‌کدام شدنی نیست و عنوان را به‌عنوانِ *معیارِ پذیرش* نگه می‌دارد، نه توصیفِ وضعِ حاضر.

**`.mo` — اندازه‌گیری شد، نه بسته شد:** `bin/make-pot.php` پنج string با **msgidِ فارسی** می‌سازد (`صفحه پیدا نشد`، `جستجو`، `موردی یافت نشد.` و دو مورد دیگر، همه از `patterns/*.php`). فارسی همان زبانی است که فروشگاه باید نشان دهد، پس پیش‌فرضِ بدونِ ترجمه **درست** است و WordPress برای نمایشِ msgid به catalog نیاز ندارد. سه واقعیتِ دیگر هم چک شد: **هیچ `.po`/`.mo`‌ای در مخزن نیست** (`find` خروجی خالی)، **`msgfmt` نصب نیست**، و `load_theme_textdomain()` به پوشه‌ای اشاره می‌کند که وجود دارد. پس چیزی برای کامپایل و ابزاری برای کامپایلش نیست. **UNKNOWN:** اصلاً زبانِ دومی خواسته می‌شود یا نه — اگر owner فروشگاهِ دوزبانه بخواهد، آن پروژهٔ ترجمه است و به `msgfmt` (یا نویسندهٔ خالصِ PHP برای `.mo`) نیاز دارد. **بسته نشد، فقط اندازه‌گیری و ثبت شد** چون تصمیمِ مالک است.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای سوئیت · **Expected:** `OK` · **Actual:** `OK (160 tests, 899 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

**گیت‌های محلی، هر پنج مورد:**

| گیت | نتیجه |
|---|---|
| `phpunit --no-coverage` | `OK (160 tests, 899 assertions)` |
| `phpcs` | `exit=0` |
| `phpstan analyse` (سطح ۶) | `[OK] No errors` |
| `php -l` روی `wp-content` + `tests` + `bin` | `exit=0` |
| `composer validate` | `./composer.json is valid` |

**بازگردانی:** فقط `docs/RELEASE-GATES.md` و `docs/TEST-EVIDENCE.md` تغییر می‌کنند؛ `git diff --stat` روی `wp-content` خالی است.

## T-025 — `SECURITY.md` دو بسته‌شدن عقب بود + README ادعای اندازه‌گیریِ ناموجود می‌کرد

**پیدا شد با بازخوانیِ ادعاهای حالِ سه سندِ بالاسری (README، SECURITY، CONTRIBUTING)، نه با حدس.** چهار ادعای قابلِ بررسی در `SECURITY.md` با کد چک شد و **همهٔ چهار تا درست بودند** (`$wpdb` صفر، `echo`/`print` صفر، `register_rest_route` صفر، `wp_nonce`/`current_user_can` صفر) — مشکل جای دیگری بود: **فهرستِ «Known security gaps» دو موردِ بسته‌شده را هنوز به‌عنوان باز می‌نوشت.**

| ادعای `SECURITY.md` | وضعیتِ واقعی (اندازه‌گیری‌شده) |
|---|---|
| **M-01 — no rate limiting on the payment callback endpoint** | **نادرست.** `RateLimiter` تزریق می‌شود و `CALLBACK_IP_MAX = 60` / `CALLBACK_ORDER_MAX = 20` روی `ZibalGateway` تعریف‌اند (خطوط ۶۱ و ۶۹). در PR #18 بسته شد. |
| **M-02 — `merchant` option is not sanitized** | **نادرست برای نیمهٔ اول.** خط ۱۲۸: `sanitize_text_field( (string) $this->get_option( 'merchant', 'zibal' ) )`. نیمهٔ sanitization در PR #19 بسته شد؛ فقط نیمهٔ sandbox-default باز است. |
| README: **P95 «measured via WooCommerce > Status > Logs»** | **نادرست.** هیچ فراخوانیِ زمان‌سنجی در **کدِ اجرا** نیست (صفر `microtime(` و صفر `hrtime(` زیرِ `wp-content/`) و لاگ‌های WooCommerce هم پاسخ نمی‌دهند. هدف است، نه اندازه‌گیری. *(تصحیحِ همین سلول در **T-030**: جملهٔ قبلیِ اینجا می‌گفت «هیچ کدِ زمان‌سنجی‌ای در مخزن نیست» که **با `grep` رد می‌شد** — `tests/Unit/CurlTransportTest.php` دو بار `microtime(` دارد؛ آن یک حلقهٔ deadline در تست است که هیچ‌جا ثبت نمی‌شود، پس ادعای *«کدِ اجرا»* درست است ولی ادعای *«مخزن»* نه.)* |

**Input:** `grep` روی `wp-content` برای چهار ادعای «Verified properties» + `grep -n` روی `ZibalGateway.php` برای `RateLimiter`/`CALLBACK_*` و `sanitize_text_field` + بازخوانی `README.md`.
**Action:** مقایسهٔ هر ادعای حالِ سند با کد.
**Expected:** اگر سند حال را توصیف می‌کند، کد باید همان را نشان دهد.
**Actual:** چهار ادعای «verified» درست بودند؛ سه ادعا (دو در SECURITY، یک در README) نادرست بودند.
**Evidence:** خروجی‌های `grep` بالا و جدول.

**چه چیزی عوض شد:** دو موردِ بسته‌شده از فهرستِ gaps حذف و به «Verified properties / Zibal payment security» منتقل شدند — همراه با محدودیت‌های صادقانه‌شان (مرزِ تقریبیِ هم‌روندی، پنجرهٔ ثابت به‌جای لغزنده، بودجه‌ها per-site و ثابت به‌جای `apply_filters`، و `UNKNOWN`ِ وجودِ reverse proxy). **H-04** هم اضافه شد چون بندِ مقدمه می‌گفت «این‌ها open itemهای `RELEASE-GATES.md`‌اند» و H-04 یکی از آن‌ها بود. README به‌جای ادعای اندازه‌گیری، صریحاً نوشت که اندازه‌گیری ممکن نیست و به `RUNBOOK` §6 اشاره کرد.

**گاردِ جدید — این بار مشتق، نه فهرستِ دوم:** `test_security_gap_list_agrees_with_the_backlog()` بخشِ gaps را از `SECURITY.md` می‌خواند (فقط خطوطِ `- `؛ خطوطِ `>` تفسیر دربارهٔ فهرست‌اند نه عضوی از آن، و خطوطِ تداومِ چندخطی هم به همان bullet الحاق می‌شوند)، هر شناسه را درآورده و با `docs/RELEASE-GATES.md` مقایسه می‌کند:

- شناسه باید **وجود داشته باشد** (شناسهٔ ساختگی یا غلط‌املا شکست می‌خورد)؛
- اگر backlog آن را `~~ID~~` (بسته) علامت زده باشد، bulletِ `SECURITY.md` باید بگوید بسته‌شدن **جزئی** بوده (`half|only|part|remainder|remaining|still open`) — چون `M-02` واقعاً همین‌طور است.

**محدودیتِ صادقانهٔ گارد:** تناقضِ بینِ دو سند را می‌گیرد، نه bulletی که دروغکی «still open» بگوید درباره‌ای که خودِ backlog هم باز می‌داند — هیچ سندی نمی‌تواند خودش را برای آن بررسی کند.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای سوئیت · **Expected:** `OK` · **Actual:** `OK (161 tests, 912 assertions)` · **Evidence:** خروجی مستقیم PHPUnit (از `160/899` به `161/912`).

**گیت‌های محلی، هر پنج مورد:** `phpunit` `OK (161 tests, 912 assertions)` · `phpcs` `exit=0` · `phpstan` `[OK] No errors` · `php -l` `exit=0` · `composer validate` معتبر.

**سه جهش، هر کدام با نامِ تست کشته شد، همه بازگردانی شدند** (با `php`، چون `perl` روی این ماشین نصب نیست — اجرای اولِ هارنس بی‌اثر بود و گزارش نشد):

| جهش | Input | Expected | Actual | Evidence |
|---|---|---|---|---|
| **M1** بازگرداندنِ همان bulletِ نادرستِ اصلی (`- **M-01** — no rate limiting...`) | درج قبل از bulletِ M-02 | شکست | `Failures: 1` — `Failed asserting that '- **M-01** — no rate limiting on the payment callback endpoint.' matches PCRE pattern "/\b(half\|only\|part…)/i"` | خروجی PHPUnit |
| **M2** اختراعِ شناسهٔ `Z-99` | درج قبل از bulletِ M-02 | شکست | `Failures: 1` — `assertStringContainsString('Z-99', backlog)` | خروجی PHPUnit |
| **M3** ارائهٔ M-02 به‌عنوانِ کاملاً باز (حذفِ هر اشارهٔ به جزئی بودن) | جایگزینیِ کلِ bullet | شکست | `Failures: 1` — `Failed asserting that '- **M-02** — merchant option defaults to the sandbox value.' matches PCRE pattern …` | خروجی PHPUnit |

**M1 همان نقصِ اصلی است** — دقیقاً همان جمله‌ای که `SECURITY.md` می‌نوشت و این گارد امروز نمی‌گذارد. **بازگردانی:** `OK (161 tests, 912 assertions)` و `git status --porcelain` فقط `README.md`، `SECURITY.md` و `tests/Unit/DocsIntegrityTest.php` را نشان داد.

**بازگردانی:** `wp-content` دست‌نخورده است (`git diff --stat -- wp-content` خالی).

## T-026 — `CONTRIBUTING.md` چهار ادعای حالِ کهنه داشت، و سه گاردِ مشتقِ جدید

**چرا (قاعدهٔ ۱):** T-024 و T-025 نشان دادند که ادعاهای *حالِ* سند با کد جلوتر می‌روند. حالا آخرین سندِ بالاسریِ بازبینی‌نشده — `CONTRIBUTING.md` — هم‌ین‌طور بازخوانی شد.

**Input:** `grep`/`sed` روی `CONTRIBUTING.md` + `phpcs.xml.dist:49` + `composer.json` + `git log --diff-filter=A` + فهرستِ `docs/*.md`.
**Action:** مقابلهٔ هر ادعای حالِ سند با آنچه فایلِ مقابلش می‌گوید.
**Expected:** اگر سند حال را توصیف می‌کند، فایلِ مقابل باید همان را بگوید.
**Actual:** **چهار ادعا کهنه بود**؛ هر چهارتا با یک grep یا یک `git log` رد می‌شدند.
**Evidence:** جدولِ زیر.

| # | `CONTRIBUTING.md` می‌گفت | واقعیت (اندازه‌گیری‌شده) | کِی کهنه شد |
|---|---|---|---|
| ۱ | `composer check` = **«the same gates CI runs»** | **نادرست.** CI جداگانه `bin/check-coverage-floor.php` را اجرا می‌کند (کفِ `95.00%` روی `Lines`) و خروجیِ PHPUnit را برای یک خلاصهٔ واقعیِ `OK (N tests, N assertions)` grep می‌کند. هیچ‌کدام از `composer check` دیدنی نیست — و روی این ماشین **هیچ coverage driver محلی نیست**، پس `composer test` اصلاً گزارشِ پوشش نمی‌دهد و کف فقط در CI دیده می‌شود. | PR #25 (کف) |
| ۲ | `phpcs.xml.dist` **«focused on»** قوانینِ §7 | **نادرست از PR #22.** `phpcs.xml.dist:49` حالا `<rule ref="WordPress"/>` دارد — یعنی کلِ Core + Docs + Extra. خودِ ruleset در کامنتِ HISTORY همین را می‌نویسد؛ فقط دستورالعملِ مشارکت‌کننده به‌روز نشد. | PR #22 |
| ۳ | `declare_compatibility` را **«no test covers this»** می‌خواند | **نادرست از PR #20.** `tests/Unit/HposCompatibilityTest.php` (`cfb5a47`) زمان‌بندی (به `before_woocommerce_init` bind شده، نه در لود)، دقیقاً سه آرگومان، و پرچمِ `true` را با `assertSame` می‌سنجد. *پیش از* PR #20 این جمله درست بود — `woocommerce-stubs` قانونِ autoload ندارد، پس `class_exists( FeaturesUtil::class )` در فرآیند PHPUnit **false** است و حذفِ فراخوانی هیچ assertion را عوض نمی‌کرد. | PR #20 |
| ۴ | **«Three documents»** و جدولِ چهار-ردیفیِ ناقص | `docs/` حالا **چهار** فایل دارد؛ `docs/RUNBOOK.md` (PR #28) در جدول نبود — در حالی که `README.md:13` به آن لینک می‌داد و گاردِ orphanِ PR #30 هم به‌خاطر همان لینک رد می‌شد. | PR #28 |

**نکتهٔ روشی (دو بار تکرار شد، هر دو بار ثبت شد):** هارنسِ جهشِ اولِ `M3` سوزنِ جایگزینیِ `"analyse":` را **دو بار** پیدا کرد (`scripts` و یک بلوکِ descriptions)، پس `exit(3)` زد و **هیچ جهشی اعمال نشد** — همان ایرادِ `perl`ِ نصب‌نبوده در T-025. آن `OK` بی‌معنا بود و **گزارش نشد**؛ هارنس با سوزنِ کاملِ خط بازنویسی و فقط اجرای دوم نقل شد.

**سه گاردِ جدید — هر کدام فایلِ مقابل را می‌خواند، نه فهرستِ دوم:**

1. `test_contributing_table_lists_every_document_in_docs()` — هر `docs/*.md` باید ردیفِ جدولِ `| \`docs/NAME\` |` داشته باشد. از `glob('docs/*.md')` مشتق می‌شود، پس سندِ بعدیِ اضافه‌شده خودکار پوشش دارد. **محدودیتِ صادقانه:** وجودِ ردیف را می‌سنجد، نه درستیِ متنِ آن ردیف.
2. `test_contributing_gate_block_matches_composer_scripts()` — **دوطرفه:** هر scriptِ `composer.json` باید مستند باشد، و هر `composer <name>`ِ مستند باید script باشد یا یکی از built-inهای نام‌برده (`install`، `validate` — به‌صورتِ صریح و با دلیل فهرست شده‌اند تا افزودنِ چهارمی ویرایشِ عمدی و با review باشد).
3. `test_contributing_description_of_the_coding_standard_matches_the_ruleset()` — **هم‌ارزی، نه یک‌طرفه:** «`<rule ref="WordPress"/>` در ruleset هست» ⟺ «CONTRIBUTING می‌گوید full WordPress standard». در هر دو جهت شکست می‌خورد؛ اگر ruleset دوباره باریک شود و CONTRIBUTING هنوز «full» بگوید، همان نقصِ آینه‌ای است.

**نکتهٔ روشیِ گارد ۲:** تلاشِ اول بلوکِ fencedِ «Individual gates» را می‌خواند و `composer check` را «مستندنشده» گزارش کرد — چون `check` در پاراگرافِ *بالای* همان بلوک است. **گارد غلط بود، نه سند.** خواندن به کلِ بخشِ `## Getting set up` تا `### The coding standard` اصلاح شد و همان اشکال در پیامِ خطا ثبت شد.

**چهار جهش، هر کدام دقیقاً گاردِ خودش را کشت، همه بازگردانی شدند:**

| جهش | Input | Expected | Actual | Evidence |
|---|---|---|---|---|
| **M1** حذفِ ردیفِ `docs/RUNBOOK.md` از جدول | فایلِ CONTRIBUTING | شکست | `Failures: 1` — `Failed asserting that an array contains 'docs/RUNBOOK.md'.` | خروجی PHPUnit |
| **M2** مستند کردنِ گاردِ غیرموجود (`composer nosuchscript`) | جایگزینیِ خطِ `composer analyse` | شکست | `Failures: 1` — `Failed asserting that an array contains 'analyse'.` | خروجی PHPUnit |
| **M3** افزودنِ scriptِ بدونِ مستندات به `composer.json` | درجِ `"undocumented"` قبل از `"analyse"` | شکست | `Failures: 1` — `Failed asserting that an array contains 'undocumented'.` | خروجی PHPUnit (اجرای دوم) |
| **M4** بازگرداندنِ عبارتِ «focused on» به CONTRIBUTING در حالی که ruleset کامل است | جایگزینیِ عبارت | شکست | `Failures: 1` — `Failed asserting that false is identical to true.` | خروجی PHPUnit |

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای سوئیت · **Expected:** `OK` · **Actual:** `OK (164 tests, 950 assertions)` · **Evidence:** خروجی مستقیم PHPUnit (از `161/912` به `164/950`).

**گیت‌های محلی، هر پنج مورد:** `phpunit` `OK (164 tests, 950 assertions)` · `phpcs` `exit=0` · `phpstan` `[OK] No errors` · `php -l` `exit=0` · `composer validate` معتبر.

**بازگردانی:** `wp-content` دست‌نخورده است؛ پس از بازگردانیِ هر چهار جهش، `git status --porcelain` فقط `CONTRIBUTING.md` و `tests/Unit/DocsIntegrityTest.php` را نشان داد.

## T-027 — دستورهای WP-CLI در سه سند **غلط** بودند (۷ بار `wc cot` + یک زیردستورِ ناموجود)

**چرا (قاعدهٔ ۱ + قاعدهٔ ۶):** این دستورها در **مسیرِ rollback و پاسخِ حادثه** نوشته شده‌اند. اگر غلط باشند، اپراتور دقیقاً در لحظه‌ای که فشار دارد شکست می‌خورد. پس به‌جای حدس، **منبعِ رسمی** خوانده شد (`AGENTS.md` §1: بدون منبعِ غیررسمی برای تصمیمِ API/امنیت).

**Input:** `webfetch` از `raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/wc-cli/wc-cli-commands/wc-hpos.md`، `…/docs/features/orders/high-performance-order-storage/cli-tools.md`، و `developer.wordpress.org/cli/commands/plugin/` + `gh api search/code` برای یافتنِ همان فایل‌ها.
**Action:** مقابلهٔ هر `wp …`ِ نقل‌شده در `README.md`، `docs/RELEASE-GATES.md` و `docs/RUNBOOK.md` با فهرستِ رسمی.
**Expected:** دستورِ نقل‌شده در مرجعِ رسمی وجود داشته باشد و کاری را بکند که جمله می‌گوید.
**Actual:** **دو دستور غلط، در مجموعِ ۸ بار.**
**Evidence:** جدولِ زیر + `docs/WOO-CLI-RESEARCH.md` (اسنپ‌شاتِ منبع، با URL و تاریخ).

| # | کجا | همان‌طور که نوشته شده بود | حکم | دستورِ درست |
|---|---|---|---|---|
| ۱ | `README.md` ×۱، `RELEASE-GATES` ×۲، `RUNBOOK` ×۴ — **۷ بار** | `wp wc cot sync --status` | **دو ایرادِ مستقل:** (الف) فضایِ نامِ `wc cot` **منسوخ** شده — نقلِ قولِ رسمی: *"The older `wc cot` namespace is deprecated. Use `wc hpos` instead…"* (ب) `--status` **پرچمِ `sync` نیست** — تنها پرچمِ مستندشدهٔ `sync` برابرِ `--batch-size` (پیش‌فرض ۵۰۰) است | `wp wc hpos status` (گزارش) / `wp wc hpos count_unmigrated` (شمارش) |
| ۲ | `RUNBOOK.md` §8 | `wp plugin disable bamero-zibal` | **چنین زیردستوری وجود ندارد.** فهرستِ رسمیِ `wp plugin`: `activate`, `auto-updates`, `check-update`, `deactivate`, `delete`, `download`, `get`, `install`, `install-dependencies`, `is-active`, `is-installed`, `list`, `path`, `search`, `status`, `toggle`, `uninstall`, `update`, `upgrade`, `verify-checksums` — نه `disable` | `wp plugin deactivate bamero-zibal` |

**چرا موردِ ۱ مهم‌تر از یک غلطِ تایپی است:** `wc hpos sync` یک دستورِ **تغییردهنده** است — دادهٔ سفارش بین datastoreها را migrate می‌کند. در هر هفت جا، نیتِ جمله **«بررسی کردن»** بوده («expect *No pending orders*»). یک روشِ rollback که برای انجامِ یک *خواندن* دستورِ *نوشتن* برمی‌دارد، خطایِ طبقه‌ای است — و دقیقاً در مسیرِ rollbackِ Gate 7 نشسته بود.

**نکتهٔ روشی (سومین بار، باز هم ثبت شد):** هارنسِ جهشِ **M4** برای بارِ اول سوزنِ `wp wc hpos count_unmigrated\n` را **دو بار** پیدا کرد (خطِ ۶۶ عبارتِ `$ wp wc hpos …` را هم دارد)، پس `exit(3)` زد و **هیچ جهشی اعمال نشد** — آن `OK` بی‌معنا بود و **گزارش نشد**. هارنس با سوزنِ شاملِ newlineِ ابتدای خط بازنویسی و فقط اجرای دوم نقل شد. (پیش‌ترها: `perl`ِ نصب‌نبوده در T-025، و سوزنِ نامuniqueٔ `"analyse":` در T-026.)

**گاردِ جدید — حقیقتِ بیرونی باید ابتدا به مخزن بیاید:** این فرمان‌ها در هیچ فایلِ این مخزن قابلِ استخراج نیستند، پس الگویِ «از فایلِ مقابلِ دیگر مشتق کن» اینجا کار نمی‌کند. پاسخِ همین است که `WOO-TEMPLATES-RESEARCH.md` برای نامِ قالب‌ها انجام داده بود: **`docs/WOO-CLI-RESEARCH.md`** ساخته شد — اسنپ‌شاتِ رسمی با URL، تاریخِ بازیابی، جدولِ وردی، و بخشِ UNKNOWNها — و گارد `test_wp_cli_commands_cited_in_documents_exist_officially()` **همان بلوک را به‌عنوان allow-list می‌خواند.**

- **تطبیق پیشوندی** است، نه برابریِ مطلق: `wp plugin deactivate bamero-zibal` با ورودیِ `wp plugin deactivate` توجیه می‌شود، و `wp wc hpos diff 100127` با `wp wc hpos diff`.
- **خودِ سندِ پژوهشی مستثنی است** — کارِ او این است که نامِ فرمان‌های منسوخ را برای هشدار بیاورد؛ اسکنِ خودش باعث می‌شد دقیقاً به‌خاطرِ درستیِ کارش شکست بخورد.
- **حتماً case-sensitive:** تلاشِ اول با `/i` بود و عبارتِ نثریِ **«WP runtime»** را به‌عنوانِ فرمانِ غلط گرفت — جمله‌ای که اصلاً فرمان نیست. `wp`ِ کوچکِ واقعی تنها چیزی است که باید match شود.
- **محدودیتِ صادقانه (در docblock و در سندِ UNKNOWN ثبت شد):** فقط `wp …` و فقط namespaceهای اسنپ‌شات‌شده بررسی می‌شوند؛ غلطِ تایپی در هر namespaceِ دیگری خارج از دامنه است.

**چهار جهش، هر کدام گاردِ خودش را کشت، همه بازگردانی شدند:**

| جهش | Input | Expected | Actual | Evidence |
|---|---|---|---|---|
| **M1** بازگرداندنِ `wp wc cot sync --status` در README | جایگزینیِ عبارت | شکست | `Failures: 1` — `README.md cites \`wp wc cot sync --status\` …` | خروجی PHPUnit |
| **M2** بازگرداندنِ `wp plugin disable` در RUNBOOK | جایگزینیِ عبارت | شکست | `Failures: 1` — `RUNBOOK.md cites \`wp plugin disable bamero-zibal\` …` | خروجی PHPUnit |
| **M3** سندِ **جدید** در ریشه با زیردستورِ ساختگی (`ROOT-NOTES34.md` → `wp wc hpos frobnicate`) | ایجادِ فایل | شکست | `Failures: 1` — `ROOT-NOTES34.md cites \`wp wc hpos frobnicate\` …` | خروجی PHPUnit |
| **M4** حذفِ یک ورودی از allow-list در حالی که سند هنوز نقلش می‌کند | حذفِ خط | شکست | `Failures: 1` — `README.md cites \`wp wc hpos count_unmigrated\` …` | خروجی PHPUnit (اجرای دوم) |

**M3 مهم‌ترین‌شان است:** فایلِ تازه‌ساخته را هم گرفت، یعنی اسکن از **فهرستِ فایل‌ها مشتق است** نه از یک لیستِ hardcode.

**یافتهٔ چهارم — خودِ گارد علیهِ سندِ خودش شلیک کرد (و درست بود):** پس از نوشتنِ T-027، سوئیت قرمز شد، چون `docs/TEST-EVIDENCE.md` حالا خودِ آن دستورهای غلط را نقل می‌کرد — دقیقاً کاری که یک سندِ شواهد باید بکند. همین برای `CHANGELOG.md` (که توضیحِ اصلاح است) و `docs/WOO-CLI-RESEARCH.md` (که باید نامِ فرمانِ منسوخ را برای هشدار بیاورد) صادق است. پس **سه فایل با یک دلیلِ واحد مستثنی شدند: گذشته را نقل می‌کنند، نه دستور می‌دهند.** استثنا به‌صورتِ **denylist** نوشته شد نه allowlist — پس هر سندِ جدیدی **به‌صورتِ پیش‌فرض اسکن می‌شود** و M3 همین را اثبات می‌کند. محدودیتش صریحاً در docblock ثبت شده: فرمانی که *فقط* در یکی از این سه فایل باشد بررسی نمی‌شود — و هیچ‌کدامشان سندی نیست که کسی فرمان را از آن اجرا کند.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای سوئیت · **Expected:** `OK` · **Actual:** `OK (165 tests, 1013 assertions)` · **Evidence:** خروجی مستقیم PHPUnit (از `164/950` به `165/1013`).

**گیت‌های محلی، هر پنج مورد:** `phpunit` `OK (165 tests, 1013 assertions)` · `phpcs` `exit=0` · `phpstan` `[OK] No errors` · `php -l` `exit=0` · `composer validate` معتبر.

**چهار جهش دوباره روی همان کدِ نهایی اجرا شدند** (پس از افزودنِ استثناها)، و هر چهار تا باز هم شکست خوردند.

**دو ادعای دیگرِ README هم همین‌جا اصلاح شدند (هم‌خانواده با T-024):**
- **`Add-to-cart error rate < 0.5%`** — قابلِ اندازه‌گیری نیست، و دلیلش از P95 هم قوی‌تر است: در `wp-content/` **اصلاً کدِ add-to-cart وجود ندارد** (`grep` برای `add_to_cart`/`woocommerce_add_to_cart` خروجیِ صفر می‌دهد)، چون فروشگاه روی هستهٔ WooCommerce اجرا می‌شود و این مخزن آن را instrument نکرده است. شمارنده‌ای وجود ندارد که بخوانیم — **هدف است، نه اندازه‌گیری.**
- **`HPOS authoritative tables confirmed active`** — **بیش‌ازحد ادعا می‌کرد.** آنچه اینجا واقعاً بررسی می‌شود، *اعلامِ (declaration)* پلاگین است نه *وضعیتِ فروشگاه*: `HposCompatibilityTest` (PR #20) ثابت می‌کند entrypoint فراخوانی را به `before_woocommerce_init` با آرگومان‌های درست bind می‌کند — ویژگیِ کد است و در CI اجرا می‌شود. اینکه جدول‌ها روی یک نصبِ مشخص واقعاً authoritative‌اند، **واقعیتِ runtime و `UNKNOWN` از این ماشین** است — یکی از چک‌لیست‌های Deployment Gate (`wp wc hpos status` → `HPOS enabled?: yes`)، نه چیزی که یک buildِ سبز بتواند تأیید کند.

**بازگردانی:** `wp-content` دست‌نخورده است؛ پس از بازگردانیِ هر چهار جهش `git status --porcelain` فقط `CONTRIBUTING.md`، `README.md`، `docs/RELEASE-GATES.md`، `docs/RUNBOOK.md` و `tests/Unit/DocsIntegrityTest.php` (+ سندِ جدیدِ ردنشده) را نشان داد.

## T-028 — بازخوانیِ ادعاهای به‌ظاهرِ حالِ چهار سند + ممیزیِ امنیتیِ مخزن (شش یافته، پنج گاردِ مشتق)

**چرا (قاعدهٔ ۱ + قاعدهٔ ۶):** T-024 تا T-027 نشان دادند که ادعاهای *سندی* با وجودِ دادهٔ درست در همان مخزن کهنه می‌مانند. این بار چهار سندی که هنوز **کامل** بازخوانی نشده بودند (`docs/RUNBOOK.md`، سربرگِ `docs/RELEASE-GATES.md`، `CHANGELOG.md`، `SECURITY.md`) خوانده شدند — و هم‌زمان یک ممیزیِ امنیتیِ قابلِ تکرار روی خودِ مخزن اجرا شد.

**Input:** متنِ چهار سند + `git rev-list --objects --all` + `composer audit` + `gh api repos/mojimoji17/Bamero` (فقطِ خواندن).
**Action:** مقابلهٔ هر ادعای حالِ هر سند با کد/داده/منبعِ رسمی؛ اجرای اسکنِ رمزِ عبور روی همهٔ blobهای تاریخچه.
**Expected:** هر ادعایی یا درست باشد، یا اصلاح شود؛ هیچ رمزی در تاریخچه نباشد.
**Actual:** **شش ادعا نادرست یا گمراه‌کننده پیدا و اصلاح شد؛ اسکنِ رمز صفر مورد.**
**Evidence:** جدولِ زیر + جدولِ جهش‌ها + گیت‌های محلیِ پایین‌تر + `php vendor/bin/phpunit`.

### یافته‌های سندی

| # | کجا | ادعای قدیمی | چرا نادرست بود (اندازه‌گیری) | اصلاح |
|---|---|---|---|---|
| ۱ | `docs/RUNBOOK.md` §Related documents | `T-001 … T-022` | `docs/TEST-EVIDENCE.md` تا **T-027** رسیده بود — خواننده پنج بخشِ آخرِ شواهد را نمی‌دید | دامنه به `T-001 … T-028`؛ **گارد ۱** هر دو طرف را از خودِ فایل‌ها مشتق می‌کند |
| ۲ | `docs/RUNBOOK.md` §3 | `composer check # = lint + phpcs + phpstan + phpunit` سپس `CI runs the same five jobs` | چیدمانِ کنارِ هم می‌گفت `composer check` **همان** چیزی است که CI می‌راند — در حالی که `composer check` **چهار** گیت دارد و CI **پنج job** به‌علاوهٔ دو شرطِ دست‌نیافتنی (کفِ پوشش و grepِ false-green). `CONTRIBUTING.md` دقیقاً همین هشدار را داشت؛ RUNBOOK نداشت | بلوکِ هشدارِ صریح اضافه شد؛ **گارد ۲** حالا هر سندی را که `composer check` را توصیه می‌کند مجبور به نام‌بردنِ `bin/check-coverage-floor.php` می‌کند و هر درصدِ نقل‌شده برای کف را با `COVERAGE_FLOOR_PERCENT` مقایسه می‌کند |
| ۳ | `docs/RELEASE-GATES.md` سربرگ | `Gates 5–6 not started` + `Last audited: df64413 (2026-12-01)` | خودِ همان فایل (§4، بندِ Integration) می‌نویسد `C-11 runbook delivered ✅ … (PR #28)` — پس Gate 6 «شروع‌نشده» نیست؛ و **Gate 7 اصلاً در سربرگ نبود** (۸ گیت در جدول هست، ۷ تا در سربرگ) | سربرگ: Gate 5 «شروع‌نشده»، Gate 6 «نیمه‌شروع — Runbook در PR #28 تحویل شد، exit criteria برآورده نشده»، Gate 7 «شروع‌نشده»؛ خطِ `Last audited` به «مبنای ممیزی» تبدیل شد و به آخرین T ارجاع داد. **گارد ۳** دو مجموعهٔ گیتِ جدول و سربرگ را دوسویه مقایسه می‌کند |
| ۴ | `CHANGELOG.md` یادداشتِ versioning | `grouped by PR in reverse chronological order` | **اندازه‌گیری، نه حدس** (با `php -r` که گلولهٔ چندخطی را هم جمع می‌زند): `Security` = `18,19,12,13,12` · `Added` = `25,21,16,14,15,…` · `Fixed` = `15,4,4,4,4,10,5` — **۳ بخش از ۵** خلافِ وعدۀ خودِ فایل بودند (`Changed` و `Removed` درست بودند) | ترتیبِ هر سه بخش اصلاح شد (`19,18,13,12` · `25,21,16,15,14,…` · `15,10,5,4,4,4,4`)؛ **گارد ۴** هر بخش را جداگانه و با خواندنِ **بلوکِ کاملِ گلوله** (نه فقطِ خطِ اول) بررسی می‌کند، چون در همین فایل `(PR #15)` روی خطِ دومِ گلوله نوشته شده |
| ۵ | `CHANGELOG.md` همان یادداشت، نیمۀ دوم | `**every** change is listed under Unreleased` | `git log --first-parent --format=%s main` در برابرِ `grep -o 'PR #[0-9]\+' CHANGELOG.md`: **۵ PRِ ادغام‌شده اصلاً در فایل نبودند** — `#1`، `#3` (baselineِ تمِ RTL/child)، `#6`، `#7`، `#8` (سه بروزرسانیِ dependabot). وعدۀ «هر تغییر» برایِ ۵ مورد نقض بود | پنج بندِ غایب اضافه شد (`#3` در `Added`، `#6/#7/#8/#1` در `Changed`، `#27` و `#35` هم قبلاً جا مانده بودند و با همین اندازه‌گیری پیدا و اضافه شدند)؛ حالا `comm -23` بینِ دو فهرست **خالی** است. **این نیمۀ «کامل بودن» را گارد نمی‌بندد** — دلیلش در docblockِ گارد ۴ نوشته شده (در CI شاخهٔ `main` ممکن است موجود نباشد و خودِ HEAD هم شمارهٔ PRِ همان PR را دارد) |
| ۶ | `SECURITY.md` «Verified properties of **this codebase**» | `**No HTML output.**` + «کدِ *آینده* اولین کسی خواهد بود که چاپ کند» | دامنهٔ خودِ سند («payment plugin **and theme**») شاملِ تم است، و تم **همین حالا** در پنج فایلِ `wp-content/themes/bamero/patterns/*.php` چاپ می‌کند (`echo esc_html__` / `echo esc_attr__`). خروجی‌ها همگی escape شده‌اند و `ThemeBootstrapTest` آن را ثابت می‌کند (T-02۰) — ولی «هیچ خروجی HTML نیست» دربارهٔ کدِ موجود **جعلی** بود، همان نقصِ L-05 در جهتِ معکوس | جمله به «خروجی HTML — با توجه به context escape می‌شود، و در تم وجود دارد» تبدیل شد؛ مسیرِ دقیق، نامِ تابعِ escape و نامِ تستِ تأییدکننده نوشته شد. **گارد ۵** هر شاخه‌ای که `echo` دارد را از کد استخراج و می‌خواهد `SECURITY.md` نامش را ببرد |

**نکتهٔ روشی (قاعدهٔ ۶ — هر شش مورد با خروجی اثبات شدند، نه با استدلال):** یافته‌های ۴ و ۵ با یک اسکریپتِ `php -r` روی خودِ `CHANGELOG.md` و با `comm -23` روی خروجیِ `git log` شمرده شدند؛ یافتهٔ ۶ با `grep -rn "echo \|print " wp-content --include=*.php` (۵ خط، در سه فایلِ `patterns/`)؛ یافتهٔ ۳ با شمارشِ ردیف‌های جدولِ §3 در برابرِ سربرگ؛ یافتهٔ ۱ با `grep -o "^## T-[0-9]\{3\}"` که `T-001` تا `T-027` را، بدونِ حفره، برگرداند.

### ممیزیِ امنیتیِ مخزن (تاریخِ اجرا: 2026-12-06)

| بررسی | Input | Actual | Evidence |
|---|---|---|---|
| رمز/credential در **کلِ تاریخچه** | `git rev-list --objects --all` → ۵۱۴ blob، ۲۴۹ blobِ متنی، ۸ الگو (انتسابِ credential، کلیدِ PEM، `AKIA…`، `gh[pousr]_…`، JWT، basic-auth در URL، `DB_PASSWORD`، `merchant` غیرsandbox) | **۰ مورد** | `php secret-scan.php` (اسکریپتِ اجراشده؛ خروجی: `text blobs scanned: 249` / `pattern hits: 0`) |
| فایلِ رمزگذاریشدهٔ ردشده | `git ls-files` + `git log --all --diff-filter=A --name-only` با الگوی `.env|wp-config|.pem|.key|.p12|id_rsa|credential` | **هیچ** (۹۵ فایلِ ردشده، هیچ‌کدام موارب نیستند) | خروجیِ مستقیمِ دو فرمان |
| آسیب‌پذیریِ وابستگی | `composer audit --no-interaction` | `No security vulnerability advisories found.` | خروجیِ مستقیم |
| تنظیماتِ امنیتیِ مخزن (فقطِ خواندن) | `gh api repos/mojimoji17/Bamero`، `…/branches/main/protection`، `…/rulesets` | `secret_scanning: enabled` · `secret_scanning_push_protection: enabled` · **`dependabot_security_updates: disabled`** · protection: `required_approving_review_count=0`، **بدونِ `required_status_checks`**، `enforce_admins=false`، `required_linear_history=true`، `allow_force_pushes=false`، `allow_deletions=false` · ruleset `28347359` مربوط به **tag** است (`non_fast_forward` + `required_signatures`)، نه به شاخه · code scanning default-setup: `not-configured` | خروجیِ مستقیمِ `gh api` |

**دو موردِ آخر یافتهٔ نو نیستند، بلکه تأییدِ زندهٔ `H-03`/`H-04` و یادداشتِ `.github/dependabot.yml`** — آن یادداشت از قبل می‌گفت «GitHub's *security* updates for this repo are still disabled at the repository-settings level»، و این اجرا همان را تأیید کرد. **هر سه پشتِ تصمیمِ مالک است و در همین PR تغییر داده نشدند** (`AGENTS.md` §9؛ `docs/RELEASE-GATES.md` بخش *Requires owner decision*).

**نکتهٔ روشی — چرا اسکنِ رمز «صفر» را گزارش می‌کنم نه «امن»:** ابندانِ استانداردِ بازار (`gitleaks`، `trufflehog`، `git-secrets`) روی این ماشین **نصب نیستند** (بررسی شد: هر چهار `missing`). پس آنچه اجرا شد الگویِ دست‌سازِ همین مخزن است و **محدودیتش صریحاً همین‌جاست:** الگویی که ننوشته‌ام را نمی‌بیند. آنچه این نقص را جبران می‌کند، دو کنترلِ بیرونی است که خودشان فعال‌اند — `secret_scanning` و `secret_scanning_push_protection` روی این مخزن، به‌گزارشِ همین `gh api` بالا.

### پنج گاردِ جدید (هر پنج **مشتق**‌اند، نه فهرستِ hardcode)

| گارد | از کجا مشتق می‌شود | چه چیزی را می‌بندد |
|---|---|---|
| ۱ `test_runbook_evidence_range_ends_at_the_newest_evidence_id` | حداکثرِ `## T-NNN` در `docs/TEST-EVIDENCE.md` + خودِ دامنهٔ RUNBOOK | دامنهٔ کهنه (یافتهٔ ۱)؛ ضمناً پیوسته‌بودنِ T-001..T-max را هم می‌خواهد، پس حذفِ یک بخشِ شواهد هم قرمز می‌شود |
| ۲ `test_documents_that_mention_the_local_gate_disclose_the_ci_only_floor` | `COVERAGE_FLOOR_PERCENT` داخلِ `bin/check-coverage-floor.php` + فهرستِ همهٔ `.md`ها | ادعای ضمنیِ `composer check` == CI (یافتهٔ ۲) و هر درصدِ کفِ کهنه در هر سندی |
| ۳ `test_release_gates_status_line_names_every_gate_in_the_gate_table` | ردیف‌های جدولِ §3 ↔ خطِ `Status:` (هر دو طرف) | سربرگِ ناقص یا گیتِ خیالی (یافتهٔ ۳) |
| ۴ `test_changelog_sections_are_in_reverse_chronological_order` | خودِ `CHANGELOG.md`، هر `###` جداگانه، با جمع‌زدنِ **بلوکِ کاملِ گلوله** | وعدۀ خودِ فایل (یافتهٔ ۴)؛ گلوله‌های بدونِ شمارهٔ PR جا می‌افتند چون موقعیتِ نقض‌شدنی ندارند |
| ۵ `test_security_md_names_every_place_php_actually_prints` | `echo`های واقعیِ زیرِ `wp-content/`، به‌صورتِ **شاخه‌به‌شاخه** | ادعای مطلقِ «خروجی ندارد» وقتی خروجی هست (یافتهٔ ۶)؛ اگر هیچ‌جا چاپ نکند، چیزی برای نام‌بردن نیست و گارد خالی می‌ماند — این در docblock ثبت است |

### جهش‌ها (شش مورد، هر کدام **دقیقاً یک بار** اعمال شد)

قاعدهٔ روشی: جهشی که اعمال نشود شواهد نیست. هر بار `grep -F -c` شمارشِ الگو را قبل از اجرا گرفت (همه = `1`)، یک جایگزینیِ دقیق انجام شد، کلِ سوئیت اجرا شد، خطاها ثبت شد، سپس فایل از پشتیبان برگردانده شد.

| جهش | الگوی جایگزین‌شده | خروجی (تستِ قرمز) |
|---|---|---|
| M1 | `docs/RUNBOOK.md`: `T-001 … T-028` → `T-001 … T-027` | `test_runbook_evidence_range_ends_at_the_newest_evidence_id` — `27 is identical to 28` · `Tests: 170, Failures: 1` |
| M2 | `CHANGELOG.md`: بندِ `M-02 … (PR #19)` → `(PR #11)` (ترتیبِ `Security` را می‌شکند) | `test_changelog_sections_are_in_reverse_chronological_order` — `found 11, 18, 13, 12, 12, 12` · `Failures: 1` |
| M3 | `docs/RELEASE-GATES.md`: ` · Gate 7 not started` → حذف | `test_release_gates_status_line_names_every_gate_in_the_gate_table` — `does not mention gate(s) 7` · `Failures: 1` |
| M4 | `SECURITY.md`: `wp-content/themes/bamero/patterns` → `wp-content/themes` | `test_security_md_names_every_place_php_actually_prints` — `PHP prints under wp-content/themes/bamero/patterns but SECURITY.md does not name that directory` · `Failures: 1` |
| M5a | `docs/RUNBOOK.md`: `fails the job below 95.00%` → `94.00%` | `test_documents_that_mention_the_local_gate_disclose_the_ci_only_floor` — `quotes a coverage floor of 94.00 percent but … declares 95.00` · `Failures: 1` |
| M5b | سندِ تازهٔ `docs/TEMP-MUT.md` که فقط `composer check` را توصیه می‌کند | همان گارد ۲ قرمز شد (`never names bin/check-coverage-floor.php`) — **به‌علاوه** دو گاردِ قبلیِ موجود: `test_every_document_in_docs_is_reachable_from_an_entrypoint` و `test_contributing_table_lists_every_document_in_docs` · `Failures: 3` |

خروجیِ کاملِ هر شش مورد: `mut36.log` (همان فایلی که این اجرا را نوشته). پس از بازگردانیِ هر شش جهش، `git status --porcelain` فقط همان شش فایلِ ویرایش‌شده را نشان داد و سوئیت `OK (170 tests, 1096 assertions)` شد.

**یک شکستِ واقعیِ خودِ گارد، ثبت‌شده چون اتفاق افتاد (قاعدهٔ ۶):** پس از نوشتنِ همین بند، گاردِ ۲ روی **خودِ همین سند** قرمز شد — سلولِ شاهدِ M5a درست همان الگویی را می‌ساخت که گارد جست‌وجو می‌کند: واژۀ `floor` و بلافاصله بعدش عددِ کفِ پوشش با علامتِ درصد. راه‌حلِ انتخاب‌شده **واضح‌کردنِ عبارتِ شاهد** بود نه شل‌کردنِ گارد: عددِ آن سلول به شکلِ `94.00 percent` نوشته شد و دلیلِ آن همین‌جاست. نقصِ الگو در یک سندِ شواهد، به‌ازایِ اینکه گارد بتواند کِج‌شدنِ واقعیِ یک سندِ راهنما را بگیرد، قیمتِ قابلِ قبولی است — و اگر روزی سندِ راهنما واقعاً چنین بنویسد، همین گارد با همین پیام قرمز می‌شود (M5a دقیقاً همین را ثابت کرد).

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای سوئیت · **Expected:** پنج گاردِ نو در برابرِ ادعاهای اصلاح‌شده سبز باشند · **Actual:** `OK (170 tests, 1096 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی، نه با دیدنِ آخرین سه خط):** `phpunit` `OK (170 tests, 1096 assertions)` · `phpcs` `exit=0` · `phpstan` `exit=0` بدونِ خروجی · `php -l` `exit=0` · `composer validate` `exit=0`.

**یک اشتباهِ اندازه‌گیریِ خودم، ثبت‌شده (قاعدهٔ ۶):** اولین اجرای محلیِ `phpcs` را با `tail -3` خواندم و چون فقط سه خطِ آخر (خالی/Time/Memory) دیده می‌شد، **۳ WARNINGِ واقعی** رویِ همین فایلِ تست را ندیدم و «سبز» گزارش کردم. CI همان اجرا را **قرمز** کرد (`Run PHP_CodeSniffer` → `FOUND 0 ERRORS AND 3 WARNINGS`، `Generic.Formatting.MultipleStatementAlignment` روی خطوط ۹۱۲–۹۱۴، `exit code 2`) — یعنی **گاردِ CI دقیقاً همان کاری را کرد که باید: جلویِ ادعایِ سبزِ ناقص را گرفت.** با `phpcbf` اصلاح شد (۳ مورد fixed، ۰ باقی‌مانده) و هر پنج گیت دوباره با `exit` واقعی اجرا شدند. درس: **خروجیِ ابزار را با `tail` خلاصه نکن؛ `exit` را بخوان.**

**بازگردانی:** `wp-content` دست‌نخورده است (`git diff --stat -- wp-content` خالی)؛ بازگردانیِ این PR با `git revert` روی squash آن.

## T-029 — اثباتِ قیمت‌گذاریِ سمتِ سرور + ثبتِ شکافِ تطبیقِ مبلغِ پرداخت (دو گاردِ دوسویه، چهار جهش)

**چرا (قاعدهٔ ۶ + خواستهٔ هدف):** هدف می‌گوید «قیمت، تخفیف، مالیات و اعتبارِ پرداخت باید از سمتِ سرور اعمال شود». این ادعا یا **اندازه‌گیری** می‌شود یا نباید نوشته شود. هم‌زمان، خواندنِ دوبارهٔ `handle_callback()` یک **شکافِ واقعیِ پرداخت** را نشان داد که تا امروز در هیچ سندی نبود: مبلغِ تسویه‌شده هرگز با مبلغِ سفارش مقایسه نمی‌شود.

**Input:** `grep -rn '\$_POST\|\$_REQUEST\|\$_GET\|\$_COOKIE\|\$_FILES' wp-content` · خواندنِ `WooOrderGatewayAdapter.php`، `RialConverter.php`، `PaymentProcessor.php` · `php vendor/bin/phpunit --filter 'RialConverter|WooOrderGatewayAdapter|PaymentProcessor'` · `webfetch` به مستنداتِ زیبال (ناموفق).
**Action:** مقابلهٔ هر ادعای *سمتِ سرور بودنِ قیمت* با کد؛ ثبتِ شکافِ تطبیقِ مبلغ در دو سند + دو گاردِ دوسویه.
**Expected:** (الف) هیچ ورودیِ کلاینتی به مبلغِ Zibal نرسد و این با خروجی اثبات شود؛ (ب) شکافِ تطبیقِ مبلغ — که پشتِ تأییدِ `AGENTS.md` §5 است — **ثبت** شود نه پیاده‌سازی.
**Actual:** (الف) تأیید شد؛ (ب) در `docs/RELEASE-GATES.md` (بخش *Requires owner decision*) و `SECURITY.md` (بخش *Known security gaps*) ثبت شد؛ هیچ تغییری در کدِ پرداخت ایجاد نشد.
**Evidence:** جدولِ زیر + جدولِ جهش‌ها + `php vendor/bin/phpunit`.

### الف) قیمت/تخفیف/مالیات — اندازه‌گیری روی کد (2026-12-06)

| بررسی | Input | Actual | نتیجه |
|---|---|---|---|
| خواندنِ ورودیِ request در کلِ `wp-content/` | `grep -rn '\$_POST\|\$_REQUEST\|\$_GET\|\$_COOKIE\|\$_FILES' wp-content` | **فقط ۳ مورد، همه در `ZibalGateway.php`:** `$_GET['order_id']` و `$_GET['trackId']` (هر دو `absint( wp_unslash( … ) )`) و `$_SERVER['REMOTE_ADDR']` (`sanitize_text_field( wp_unslash( … ) )`، عمداً نه `X-Forwarded-For`) | `$_POST`/`$_REQUEST`/`$_COOKIE`/`$_FILES` = **صفر** → هیچ قیمت/تخفیف/مالیاتِ کلاینتی وجود ندارد که بخواهد اعمال شود |
| منبعِ مبلغِ تراکنش | `WooOrderGatewayAdapter::get_order_summary()` | `'amount' => $order->get_total()` و `'currency' => $order->get_currency()` — خواندنِ **سروری** از خودِ سفارش | سمتِ سرور ✅ |
| اعتبارِ مبلغ قبل از ساختِ درخواست | `RialConverter::to_rial()` | `Unsupported currency` برای هر چیز جز IRR/IRT · `Amount must be numeric` · `Amount must be greater than zero` · برگشتِ نامعتبرِ تبدیل‌شده هم exception | یک مبلغِ خراب اصلاً نمی‌تواند به درخواستِ Zibal تبدیل شود |
| مسیرِ پرداخت | `PaymentProcessor::start_payment()` | `RialConverter::to_rial( $order['amount'], $order['currency'] )` — همان سفارش، نه request | سمتِ سرور ✅ |
| سوئیتِ مرتبط | `php vendor/bin/phpunit --filter 'RialConverter\|WooOrderGatewayAdapter\|PaymentProcessor'` | `OK (35 tests, 73 assertions)` | خروجیِ مستقیم |

**نتیجه:** قیمت، تخفیف و مالیات **همین حالا از سمتِ سرور اعمال می‌شوند** — توسطِ همین مخزن و WooCommerce core. پس «اعمالِ سمتِ سرورِ قیمت» یک کارِ باز نیست؛ یک **ویژگیِ اثبات‌شده** است و حالا با گاردِ زیر نگه‌داشته می‌شود.

### ب) شکافِ ثبت‌شده: تطبیقِ مبلغِ verify

**اندازه‌گیری روی کد (نه استدلال):** بدنهٔ `handle_callback()` از `function handle_callback` تا انتهای فایل = ۱۶۴۶ نویسه · `verify_succeeded` صدا زده می‌شود: **بله** · `refNumber` خوانده می‌شود: **بله** · کلید `amount` از پاسخ: **خیر** (`mentions_amount_key=NO`).

یعنی سفارش وقتی «پرداخت‌شده» علامت می‌خورد که *تراکنش* توسط Zibal تأیید شده باشد (`result` 100/201)، و مبلغی که Zibal تسویه کرده هیچ‌جا با `$order->get_total()` مقایسه نمی‌شود. **طبق `AGENTS.md` §5 این یک تغییرِ پرداختی است → تأییدِ مالک لازم دارد، پس ثبت شد و اجرا نشد.** (همان رویه‌ای که برای M-06 رعایت شد.)

**صادقانه دربارهٔ شدتِ خطر (برای اینکه بزرگ‌نمایی نشود):** مبلغِ فرستاده‌شده به Zibal در `start_payment()` از سفارشِ سروری ثابت می‌شود، `trackId` کالبک را به همان سفارش گره می‌زند، و `verify` سروربه‌سرور است. پس این ** defence in depth ** در برابرِ تراکنشِ تسویه‌شده به مبلغِ *دیگری* است، نه یک درِ باز.

**`UNKNOWN` — و چرا `webfetch` انجام نشد:** آیا پاسخِ *موفقِ* `/v1/verify` اصلاً فیلد `amount` دارد؟ تنها پاسخ‌های واقعیِ ثبت‌شده در این مخزن یک **inquiry** است (`amount: 150000` دارد — T-003) و یک **verifyِ ناموفق** (`{"message":"transaction failed","result":202}` — T-002). تلاش برای خواندنِ مستنداتِ رسمی زیبال همین اجرا انجام شد و **شکست خورد**: `webfetch https://help.zibal.ir/api/verify` → `Request timed out`؛ `websearch` → `HTTP 402`. طبقِ قاعدهٔ «بدونِ منبعِ معتبر، بدونِ عملیات»، **هیچ ادعایی دربارهٔ شکلِ پاسخِ موفق نوشته نشد** و همان `UNKNOWN` ماند. برای مشاهدهٔ آن پاسخ، یک تراکنشِ پرداخت‌شده لازم است که خودش نیازمندِ مجوزِ مالک است.

### دو گاردِ جدید (هر دو **دوسویه**)

| گارد | از کجا مشتق می‌شود | جهتِ اول | جهتِ دوم |
|---|---|---|---|
| `test_amount_reconciliation_gap_is_disclosed_while_the_code_does_not_reconcile` | خواندنِ `amount` **از پاسخِ verify** داخلِ بدنهٔ `handle_callback()` (`$response['amount']` یا `response_int( $response, 'amount' )`) — نه صرفِ وجودِ واژۀ `amount`، چون `$order['amount']` مبلغِ خودِ سفارش است | کد مقایسه ندارد → هر دو سند باید شکاف را داشته باشند | کد مقایسه گرفت → هر دو سند باید ادّعای «هرگز مقایسه نمی‌کند» را حذف کنند |
| `test_security_md_superglobal_absence_claim_matches_the_code` | وجودِ `$_POST`/`$_REQUEST` در هر فایلِ PHP زیرِ `wp-content/` | نخواندنِ هیچ‌کدام → جملهٔ «reads **no** …» باید باشد | خواندنِ هر کدام → همان جمله باید **حذف** شود، چون مطلقِ «هیچ» دیگر درست نیست |

### چهار جهش (هر کدام **دقیقاً یک بار** اعمال شد — شمارشِ الگو قبل از اجرا)

| جهش | خروجی |
|---|---|
| M6 — اضافه‌کردنِ `$settled = $response["amount"] ?? null;` به `handle_callback()` (کد مقایسه را «شبیه‌سازی» می‌کند) | `test_amount_reconciliation_gap_is_disclosed_while_the_code_does_not_reconcile` قرمز: `does not contain "**Amount not reconciled on verify**"` — یعنی **گارد به جهتِ دوم برگشت** و ادّعای کهنه را گرفت · `Failures: 1` |
| M7 — تغییرِ نشانگرِ `**Amount not reconciled on verify**` در `SECURITY.md` | همان گارد قرمز با پیامِ خودش: `handle_callback() decides on verify_succeeded() alone … SECURITY.md must carry this gap` · `Failures: 1` |
| M8 — حذفِ عبارتِ `reads **no** \`$_POST\`/\`$_REQUEST\` at all` از `SECURITY.md` | `test_security_md_superglobal_absence_claim_matches_the_code` قرمز: `Nothing under wp-content reads $_POST or $_REQUEST … SECURITY.md must state it while it is true` · `Failures: 1` |
| M9 — افزودنِ یک خواندنِ واقعیِ `$_POST` به `wp-content/themes/bamero/functions.php` | همان گارد **به جهتِ دوم برگشت** و قرمز شد: `Something under wp-content now reads $_POST or $_REQUEST, so SECURITY.md's "reads no $_POST/$_REQUEST at all" is false` · `Failures: 1` |
| M10 — برگرداندنِ اشاره‌گرِ «most recent pass» در `docs/RELEASE-GATES.md` از `T-029` به `T-028` (همان نقصِ که همین PR پیدا و رفعش کرد) | `test_runbook_evidence_range_ends_at_the_newest_evidence_id` قرمز با پیامِ خودش: `docs/RELEASE-GATES.md points at "the most recent pass" T-028, but docs/TEST-EVIDENCE.md now runs to T-029` · `Failures: 1` — یعنی **اشاره‌گرِ کهنه دیگر بی‌صدا نمی‌ماند** |

خروجیِ کامل: `mut37.log` و `mut37b.log`. پس از بازگردانیِ هر چهار جهش، `git status --porcelain` فقط `SECURITY.md`، `docs/RELEASE-GATES.md` و `tests/Unit/DocsIntegrityTest.php` را نشان داد و سوئیت `OK (172 tests, 1131 assertions)` شد.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای سوئیت · **Expected:** دو گاردِ نو در برابرِ وضعیتِ اصلاح‌شده سبز باشند · **Actual:** `OK (172 tests, 1131 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی):** `phpunit` `OK (172 tests, 1131 assertions)` · `phpcs` `exit=0` (سه هشدارِ هم‌ترازیِ اول با `phpcbf` اصلاح شد) · `phpstan` `exit=0` · `php -l` `exit=0` · `composer validate` `exit=0`.

**بازگردانی:** `git revert` روی squash این PR. کدِ پرداخت (`wp-content/plugins/bamero-zibal/`) در این PR **اصلاً تغییر نکرده** — فقط سند + تست.

## T-030 — بازخوانی ادعاهای README: یک ادعای نادرستِ با `grep` ردشدنی + یک نقل‌قولِ کهنه

**پیدا شد با بازخوانیِ ادعاهای حالِ `README.md` (قانون ۱: بازبینیِ همهٔ ادعاها پیش از هر ادعای «تمام شد»)، نه با حدس.**

**Input:** خواندنِ کاملِ `README.md` (۵۵ خط) + `git grep -n -I -E "microtime|hrtime" -- ':(exclude)*.md' ':(exclude)vendor'` + `grep -rn "microtime(\|hrtime(" wp-content` + `grep -rn "add_to_cart" wp-content` + استخراجِ خودکارِ هر نقل‌قولِ `README.md` از همهٔ فایل‌های Markdown.
**Action:** مقابلهٔ هر ادعای حالِ README با کد؛ مقابلهٔ هر نقل‌قولِ مستندات با خودِ README.
**Expected:** (الف) هر ادعایی که با `grep` قابلِ ردِ کردن باشد یا اصلاح شود یا حذف؛ (ب) هیچ سندی نقل‌قولی از README نیاورد که README دیگر ندارد.
**Actual:** **دو نقص پیدا و هر دو اصلاح شد؛ یک جهشِ نامعتبر هم پیدا و رد شد** (جدول‌های زیر).
**Evidence:** جدول‌های زیر + `mut38.log` + `mut38b.log` + `php vendor/bin/phpunit`.

### نقص ۱ — ادعای «هیچ `microtime` در مخزن نیست» با `grep` رد می‌شد

`README.md` در آن تاریخ چنین می‌نوشت: «no timing instrumentation anywhere in the repository (no `microtime`, `hrtime` …)» — و `docs/RUNBOOK.md` همان را بازتاب می‌داد: *«a search of the codebase finds **no timing code at all** (no `microtime`/`hrtime` …)»* و `docs/TEST-EVIDENCE.md` (T-025) هم: *«هیچ کدِ زمان‌سنجی‌ای در مخزن نیست»*.

> **گاردِ خودِ همین بخش را گرفت — دقیقاً مثل T-028، و همان راه‌حل:** جملهٔ بالا در نسخهٔ اول با `*…*` کنارِ `` `README.md` `` نوشته شده بود، و گاردِ نقل‌قول همان را به‌عنوانِ نقل‌قولِ *حالِ* README خواند و قرمز شد — درست، چون README دیگر آن جمله را ندارد. **راه‌حل، تضعیفِ گارد نبود** (نه افزودنِ معافیت برای `TEST-EVIDENCE.md`، نه گذاشتنِ استثنا برای واژهٔ «تاریخی»): متنِ شواهد بازنویسی شد تا از `*…*` کنارِ ارجاع استفاده نکند، و گارد همان‌طور سخت‌گیر باقی ماند. درسِ T-028 اینجا دوباره تأیید شد: **اگر گارد روی متنِ خودِ شواهدت خورد، متنِ شواهد را اصلاح کن، نه گارد را.**

| بررسی | Input | Actual |
|---|---|---|
| `microtime`/`hrtime` بیرونِ مستندات | `git grep -n -I "microtime" -- ':(exclude)*.md' ':(exclude)vendor'` | **۲ خط، هر دو در `tests/Unit/CurlTransportTest.php` (خطوط ۳۵۰ و ۳۵۲)** — یک حلقهٔ `deadline` برای متوقف‌کردنِ یک transportِ کندِ جعلی · `hrtime` = **۰** |
| `microtime(`/`hrtime(` در کدِ اجرا | `grep -rn "microtime(\|hrtime(" wp-content` | **هیچ** → ادعای *«کدِ اجرا»* درست است |

**اصلاح (حذف نکردن، تنگ‌کردن):** ادعا به چیزی تبدیل شد که `grep` پشتش می‌ایستد — صفر `microtime(` و صفر `hrtime(` **زیرِ `wp-content/`**، همراهِ اشارهٔ صریح به اینکه تنها `microtime`ِ مخزن یک حلقهٔ deadline در تست است و هیچ‌جا ثبت نمی‌شود. سه جا اصلاح شد: `README.md`، `docs/RUNBOOK.md` §6، و سلولِ T-025 در `docs/TEST-EVIDENCE.md` (با اشارهٔ صریح به همین تصحیح، برای اینکه سندِ شواهد خودش را هم پنهان نکند).

**درس:** ادعایِ مطلقِ «هیچ‌کجا» با یک `grep` کافی قابلِ رد است — و اگر رد شود، **حذفِ ادعا غلط است؛ تنگ‌کردنش درست.** نقصِ اصلیِ این شاخه دقیقاً همین بود.

### نقص ۲ — RUNBOOK نقل‌قولی از README می‌آورد که README دیگر ندارد

`docs/RUNBOOK.md` به‌صورتِ حال‌ت می‌نوشت: *«`README.md` sets **Checkout P95 < 3s (measured via WooCommerce > Status > Logs)**»* — در حالی که README در **T-025** اصلاح شده و حالا می‌گوید **«not measurable from this code today»**. یعنی دو سند **متضاد** بودند و سندِ مقصر همانی بود که واکنش‌دهنده موقعِ حادثه می‌خوانَد.

| بررسی | Input | Actual |
|---|---|---|
| استخراجِ همهٔ نقل‌قول‌های README | عبارتِ `README.md` + بازهٔ italic در همهٔ `.md`ها، با flattenِ فاصله‌ها | **۲ نقل‌قول:** `Checkout P95 < 3s (measured via WooCommerce > Status > Logs)` → **contained=NO** · `Database backup verified restorable` → contained=YES |
| آیا README هنوز «measured via» دارد؟ | `grep -c "measured via" README.md` | **۰** |

**اصلاح:** RUNBOOK حالا بدونِ نقل‌قولِ کهنه، همان چیزی را می‌گوید که README می‌گوید، و برای نشان‌دادنِ اینکه ادعای تنگ‌شده واقعاً اندازه‌گیری شده، شواهدِ `grep` را هم کنارش می‌نویسد.

### دو گاردِ جدید (هر دو **دوسویه**)

| گارد | از کجا مشتق می‌شود | جهتِ اول | جهتِ دوم |
|---|---|---|---|
| `test_a_document_that_quotes_readme_quotes_wording_readme_actually_contains` | هر بازهٔ italicِ چسبیده به یک ارجاعِ `` `README.md` `` در **هر** فایل Markdown (لیستِ مقدس ندارد — فایلِ مقابل خوانده می‌شود)، با flattenِ فاصله‌ها تا نقل‌قولِ چندخطی هم بخوانَد | نقل‌قول باید در README باشد | و حداقل یک نقل‌قول باید پیدا شود — وگرنه گارد مرده است و باید دوباره از نو مشتق شود |
| `test_readme_timing_absence_claim_matches_the_runtime_code` | شمردنِ `microtime(` + `hrtime(` در هر فایلِ PHP زیرِ `wp-content/`، **و** کلیدهای مدت‌دارِ نسبت‌داده‌شده (`'duration' =>`، `'elapsed' =>`، `'took' =>`، `'latency' =>`، `'response_time' =>`) — یک comment که می‌گوید «بدون duration» اصلاً نمی‌تواند با `'duration' =>` بخورد، پس فقط فیلدِ واقعی گارد را تحریک می‌کند | صفر زمان‌سنجی → README باید ادعا را داشته باشد | زمان‌سنجی پیدا شد → README باید همان جمله را **حذف** کند، چون دیگر درست نیست |

### جهش‌ها — چهار موردِ معتبر، هر کدام **دقیقاً یک بار** اعمال شد

| جهش | خروجی |
|---|---|
| M11 — تغییرِ عبارتِ `not measurable from this code today` در `README.md` (کد همچنان زمان‌سنجی ندارد) | `test_readme_timing_absence_claim_matches_the_runtime_code` قرمز با پیامِ خودش · `Failures: 1` |
| M12 — افزودنِ یک `microtime(true)` واقعی به `wp-content/themes/bamero/functions.php` (گارد **به جهتِ دوم برگشت**) | همان گارد قرمز: `…README's "not measurable from this code today" is no longer true` · `Failures: 1` |
| M13b — تغییرِ خودِ نقل‌قولِ italic به متنی که README ندارد | `test_a_document_that_quotes_readme_quotes_wording_readme_actually_contains` قرمز با پیامِ خودش: `docs/RUNBOOK.md quotes README.md with wording README.md does not contain: "…restored in a drill"` · `Failures: 1` |
| M14 — حذفِ آخرین نقل‌قولِ README از RUNBOOK | همان گارد، نیمهٔ ساختاریِ خودش قرمز: `No document quotes README.md any more … Failed asserting that 0 is greater than 0` · `Failures: 1` |

**جهشِ ردشده و چرا رد شد (M13، پیش از M13b):** عبارتِ `Database backup verified restorable` **دو بار** در `RUNBOOK.md` هست — یکی نقل‌قولِ italic که گارد می‌خوانَد، دیگری سطرِ جدولِ Deployment Gate (خط ۶۸) که گارد **نمی‌خوانَد**. جهشِ اولیه با شمارشِ «دقیقاً یک بار» قبول شد ولی به سطرِ جدولِ خورده بود، نه به نقل‌قول → خروجی `phpunit_exit=0`. **این جهش مدرک نیست و مدرک حساب نشد.** درسِ تازه: **«الگو دقیقاً یک بار اعمال شود» لازم است ولی کافی نیست — الگو باید روی همان رخدادی بخورد که گارد می‌خوانَد.** M13b با needleِ حاویِ خودِ شکستِ خط (`*Database backup verified\n  restorable*`) اجرا شد، شمارشِ `needle=1` گرفت، و گارد قرمز شد.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرایِ سوئیت پس از هر چهار اصلاح · **Expected:** سبز · **Actual:** `OK (174 tests, 1185 assertions)` · **Evidence:** خروجیِ مستقیم PHPUnit.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی):** `phpunit` `OK (174 tests, 1185 assertions)` · `phpcs` `exit=0` · `phpstan` `exit=0` · `php -l` `exit=0` · `composer validate` `exit=0`.

**بازگردانی:** `git revert` روی squash این PR. **کدِ اجرا (`wp-content/`) در این PR اصلاً تغییر نکرده** — فقط سند + تست.

## T-031 — وابستگی‌ها هیچ‌جا بررسی نمی‌شدند؛ حالا CI شکست می‌دهد (شمارهٔ ۶)

**چرا (قاعدهٔ ۶ + هدفِ «مدیریتِ وابستگی و آسیب‌پذیری»):** `composer audit` فقط یک دستورِ دستی بود و **هیچ اجرای خودکاری نداشت**؛ `dependabot_security_updates` هم در سطحِ مخزن **غیرفعال** است (H-03، تصمیمِ مالک). یعنی یک بستهٔ آسیب‌پذیر می‌توانست بی‌نهایت در `composer.lock` بماند بدونِ اینکه کسی خبردار شود. این تنها حلقهٔ قابلِ بستنِ بدونِ انسان بود.

**Input:** `composer audit` محلی · `composer help audit` · `webfetch https://getcomposer.org/doc/03-cli.md` · پروبِ ایزوله در پوشهٔ موقت با فقط `composer.json` + `composer.lock` (بدون `vendor/`).
**Action:** اثباتِ **هر دو جهتِ** قراردادِ exit code پیش از اضافه‌کردنِ job به CI، سپس افزودنِ job + دو گارد + چهار جهش.
**Expected:** (الف) فرمان روی قفلِ تمیز exit 0 بدهد؛ (ب) روی قفلِ دارایِ آسیب‌پذیری exit 1 بدهد — وگرنه یک کنترلِ امنیتی اضافه می‌کردم که هرگز دیده‌نشده قرمز شود.
**Actual:** **هر دو جهت اجرا و تأیید شد**؛ job + دو گارد + چهار جهش اضافه شد.
**Evidence:** جدول‌های زیر + `mut39.log`.

### الف) قراردادِ exit code — از منبعِ رسمی، سپس با اجرا

| بررسی | Input | Actual |
|---|---|---|
| قراردادِ مستندشده | `webfetch https://getcomposer.org/doc/03-cli.md` (بخش `audit`) | نقلِ قولِ تحتِ‌اللفظی: *"returns the following exit codes based on the findings: **0 No issues; 1 Found packages matching dependency policies** or failed due to missing required packages."* |
| جهتِ سبز (قفلِ تمیز) | پروب: فقط `composer.json` + `composer.lock`، **بدونِ `vendor/`** → `composer audit --locked --no-interaction` | `No security vulnerability advisories found.` · **`audit_exit=0`** — یعنی `--locked` بدونِ هیچ مرحلهٔ install کار می‌کند، پس job در CI نه cache می‌خواهد نه `composer install` |
| جهتِ قرمز (قفلِ آلوده) | `composer update guzzlehttp/guzzle --no-install --no-blocking` (بستهٔ 6.5.5 با ۱۴ advisory) سپس همان فرمان | **`audit_exit=1`** همراهِ `Found 18 security vulnerability advisories affecting 2 packages` (`guzzlehttp/guzzle` + `guzzlehttp/psr7`، از جمله CVE-2022-31090/31091) |
| پاک‌سازی | `rm -rf` پروب | پوشهٔ موقت حذف شد؛ **`composer.json` و `composer.lock` مخزن دست‌نخورده‌اند** |

**کشفیِ جانبی که ثبت می‌شود:** همین تلاش نشان داد Composer **2.11.3** به‌صورتِ پیش‌فرض **advisory blocking** دارد — `composer require guzzlehttp/guzzle:6.5.5` بدونِ `--no-blocking` اصلاً resolve نشد و پیام داد که بسته *«affected by security advisories»* است. یعنی یک لایهٔ حفاظتیِ از قبلِ فعال هم وجود دارد (مانعِ *ورود*ِ بستهٔ آلوده به قفل)، و jobِ جدید لایهٔ *گزارش* روی قفلِ موجود است.

### ب) job + دو گارد + چهار جهش

jobِ جدید در `.github/workflows/ci.yml`: `Composer dependency audit (composer audit)` با `composer audit --locked --no-interaction`.

**عمداً `--ignore-unreachable` گذاشته نشد.** آن فرمان وقتی دیتابیس advisory در دسترس نباشد رد می‌شود — یعنی **یک کنترلِ امنیتی که نمی‌تواند قرمز شود، چیزی هم گزارش نمی‌کند**. حالتِ fail-closed انتخاب شد: قطعِ شبکه = قرمز، نه سبزِ دروغین.

| گارد | از کجا مشتق می‌شود | جهتِ اول | جهتِ دوم |
|---|---|---|---|
| `test_ci_workflow_runs_a_dependency_audit` | خواندنِ YAMLِ `ci.yml` و یافتنِ هر `run` حاویِ `composer audit` | بدونِ invocation → قرمز | invocation باید **بدونِ** `--ignore-unreachable` و `--ignore-severity` باشد (denylist، نه allowlist — گزینهٔ جدیدِ فرمان بی‌صدا مجاز نمی‌شود) |
| `test_runbook_job_claims_match_the_workflow` | شمارشِ jobهای `ci.yml` + نامِ `name:` هایشان؛ سپس خواندنِ هر ادعای «N jobs» و جدولِ CI در `docs/RUNBOOK.md` | هر ادعایِ عددی باید با شمارشِ واقعی برابر باشد | جدول باید **دقیقاً همان** jobها را داشته باشد (نه فقط تعدادشان درست) — شش سطرِ شش شغلِ غلط هم قابلِ قبول نیست. فلشِ `→` در برابرِ `->` نرمال می‌شود. `CHANGELOG` و `TEST-EVIDENCE` **عمداً مستثنی**‌اند چون حالِ گذشته را ثبت می‌کنند و بازنویسیِ تاریخ عیب است، نه درمان |

**چهار جهش (هر کدام دقیقاً یک بار — شمارشِ الگو پیش از اجرا):**

| جهش | خروجی |
|---|---|
| M15 — حذفِ invocation: `run: composer audit …` → `run: composer validate …` | `test_ci_workflow_runs_a_dependency_audit` قرمز: `No CI job runs composer audit, so nothing checks composer.lock against security advisories …` · `Failures: 1` |
| M16 — افزودنِ `--ignore-unreachable` به همان فرمان | همان گارد قرمز با پیامِ خودش: `runs composer audit with --ignore-unreachable. That flag makes the audit pass when it cannot reach the advisory database … a green run would then mean 'not checked', not 'clean'` · `Failures: 1` |
| M17 — `CI runs those six jobs` → `five` در `docs/RUNBOOK.md` | `test_runbook_job_claims_match_the_workflow` قرمز با پیامِ خودش: `says CI runs five job(s) but .github/workflows/ci.yml declares 6 …` · `Failures: 1` |
| M18 — سطرِ جدول: `` `PHPStan (level 6)` `` → `` `PHPStan (level 5)` `` | همان گارد، نیمهٔ جدولِ خودش قرمز: `CI job table does not list the jobs .github/workflows/ci.yml runs` · `Failures: 1` |

خروجیِ کامل: `mut39.log`. پس از بازگردانیِ هر چهار جهش، `git status --porcelain` فقط چهار فایلِ موردنظر را نشان داد و سوئیت `OK (176 tests, 1248 assertions)` شد.

### مرزِ صادقانهٔ این کنترل (برای اینکه بزرگ نشود)

jobِ جدید فقط **وابستگی‌های Composer** را پوشش می‌دهد. WordPress core، افزونه‌ها و قالب‌هایِ این مخزن **با Composer مدیریت نمی‌شوند**، پس هیچ‌کدام اسکن نمی‌شوند — ابزارِ لازم (WPVulnDB/Wordfence یا معادل) در این مخزن نیست و نصبِ آن یک عملیاتِ بدونِ مرجعِ تأییدشده است. **`UNKNOWN`:** آیا چنین اسکنی برای این پروژه خواسته می‌شود.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای سوئیت · **Expected:** سبز · **Actual:** `OK (176 tests, 1248 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی):** `phpunit` `OK (176 tests, 1248 assertions)` · `phpcs` `exit=0` (۱۳ هشدارِ هم‌ترازیِ آرایه با `phpcbf` اصلاح شد) · `phpstan` `exit=0` · `php -l` `exit=0` · `composer validate` `exit=0`.

**بازگردانی:** `git revert` روی squash این PR. **هیچ کدِ اجرا (`wp-content/`) تغییر نکرده** — فقط workflow + سند + تست.

## T-032 — دو `UNKNOWN` دربارهٔ شکلِ پاسخِ زیبال، از خودِ زیبال پاسخ گرفته شد

**تاریخ:** 2026-12-07 · **PR:** #40 · **هیچ کدِ اجرایی (`wp-content/`) تغییر نکرد** — فقط سند + تست.

### a) مشکلِ ثبت‌شده

دو پرسش به‌عنوانِ `UNKNOWN` در سندِ امنیتی و بک‌لاگ نوشته شده بود، و هر دو دربارهٔ **شکلِ پاسخِ APIِ زیبال** بودند — چیزی که در این مخزن اصلاً وجود ندارد:

| # | پرسش | کجا ثبت بود |
|---|---|---|
| 1 | آیا پاسخِ *موفقِ* `/v1/verify` اصلاً فیلدِ `amount` دارد؟ | `SECURITY.md` (Known security gaps) و `docs/RELEASE-GATES.md` (Requires owner decision) |
| 2 | آیا callback زیبال واقعاً `trackId` می‌آورد؟ | `SECURITY.md` (Known security gaps) |

دلیلِ ثبتشان هم درست بود: تنها پاسخ‌های واقعیِ این مخزن یک inquiry و یک verifyِ **ناموفق** بوده (`docs/TEST-EVIDENCE.md` T-001…T-003)، و verifyِ موفق بدونِ تراکنشِ پرداخت‌شده ممکن نیست.

### b) چرا منبع، افزونهٔ WordPress.org است (نتایجِ منفیِ اول)

پیش از این fallback، مستنداتِ خودِ زیبال امتحان شد و **هیچ‌کدام سندی برنگرداند**:

| endpoint | نتیجه در 2026-12-07 |
|---|---|
| `https://docs.zibal.ir/` | از این ماشین resolve نمی‌شود |
| `https://help.zibal.ir/` | HTTP **504** (Cloudflare)، چندبار تکرار شد |
| `https://web.archive.org/…/help.zibal.ir/` | HTTP **429** (rate limited) |
| جست‌وجوی وب | در این محیط در دسترس نیست (HTTP 402) |

ثبتِ خرابی‌ها مهم است: سندِ پژوهشی که فقط موفقیت‌هایش را نشان می‌دهد، پنهان می‌کند که استنادِ چقدر نازک بوده.

### c) اصالتِ منبع (تکرارپذیر)

- **پاسخ API:** `https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slug]=zibal-payment-gateway-for-woocommerce`
- **فیلدها:** `slug` = `zibal-payment-gateway-for-woocommerce` · `version` = `2.1` · `author` = `zibal` (پروفایل `https://profiles.wordpress.org/zibal/`) · `contributors` = `mzamanzadah`, `zibal` · `active_installs` = `9000` · `last_updated` = `2026-09-01 7:42am GMT` · `download_link` = `https://downloads.wordpress.org/plugin/zibal-payment-gateway-for-woocommerce.2.1.zip`
- **هشِ فایل:** `sha256 = 6dce86abfaabf7dc3c3293493ad6974deb201a566f765f85ee9687f9d0d59e2a` — دو دانلودِ مستقل از همان URL در 2026-12-07 با `sha256sum` (هر دو `exit=0`) **یکی** بودند.
- **هدرِ افزونه (`index.php`):** `Version: 2.1` · `Author: Zibal` · `Author URI: https://zibal.ir`.

### d) شواهدِ عینی (نقلِ قول، با شمارهٔ خط)

| پرسش | فایل/خط در ZIP | نقلِ قول |
|---|---|---|
| callback چه می‌آورد؟ | `class-wc-gateway-zibal.php` 646–652 | `$CallbackURL = add_query_arg( array( 'wc_order' => $order_id, 'key' => $order->get_order_key(), ), WC()->api_request_url('WC_Gateway_Zibal') );` — یعنی `callbackUrl` ارسالی **نه `trackId` دارد و نه `success`** |
| پس از بازگشت چه می‌خواند؟ | خط 729 | `$trackId = isset($_GET['trackId']) ? $this->sanitize_reference($this->unslash_request_value($_GET['trackId']), 64) : '';` |
| verifyِ موفق | خط 840 | `} elseif (isset($result->result, $result->amount) && '100' === (string) $result->result && $this->amounts_equal($result->amount, $Amount)) {` — یعنی **بدونِ `amount` هیچ شاخه‌ای کامل نمی‌شود** |
| شاخهٔ مغایرت | خط 885 | `isset($result->amount) ? (string) $result->amount : 'نامشخص',` |
| با چه چیزی مقایسه می‌شود؟ | خط 607 → 683 → 811 | `$Amount = $this->get_zibal_amount($order);` سپس `(int) $Amount` ذخیره می‌شود، و در مسیرِ بازگشت `$Amount = $stored_amount;` — یعنی مقایسه با **مبلغِ ذخیره‌شدهٔ تراکنش**، نه مقدارِ سمتِ کلاینت |

**پاسخ ۱:** فیلدِ `amount` در پاسخِ موفق از یک *حدس* به یک *استنادِ نقل‌قول‌شده* از خودِ زیبال تبدیل شد. **نیمهٔ دوم عمداً `UNKNOWN` ماند:** این مخزن هنوز هیچ پاسخِ موفقِ verify را ثبت نکرده (T-003 و T-002 به‌جامانده) و پرداختِ واقعی مجاز نشده — پس «وجودِ فیلد» پاسخ گرفته شد، «شکلِ کاملِ پاسخِ موفق» نه.

**پاسخ ۲:** `trackId` را خودِ افزونهٔ رسمی زیبال موقعِ بازگشت می‌خواند، در حالی که `callbackUrl` خودش آن را نداشته — پس Zibalِ redirect اضافه می‌کند. گاردِ این مخزن (`$_GET['trackId']` در `ZibalGateway::handle_wc_callback()`) همان پارامتری را می‌خواند که افزونهٔ رسمی می‌خواند.

### e) چه چیزی عوض **نشد** (عمداً)

`PaymentProcessor::handle_callback()` همچنان فقط روی `ZibalClient::verify_succeeded()` تصمیم می‌گیرد و مبلغِ تسویه‌شده را با جمعِ سفارش مقایسه نمی‌کند. این یک تغییرِ **payment-integration** در `AGENTS.md` §5 است و تصمیمش با صاحبِ پروژه است؛ هم در `docs/RELEASE-GATES.md` (Requires owner decision) و هم در `SECURITY.md` (Known security gaps) سرِ جایش مانده. **این سند فقط یک حدسِ دربارهٔ شکلِ API را با یک نقلِ قولِ استنادپذیر عوض کرد، نه رفتارِ کد را.**

### f) چهار گاردِ جدید (هر کدام دوجهته، مشتق از طرفِ مقابل)

| گارد | از کجا مشتق می‌شود | جهتِ اول | جهتِ دوم |
|---|---|---|---|
| `test_zibal_research_records_the_same_reproducible_source_as_the_evidence_log` | خواندنِ URLِ دانلود و تک‌هشِ ۶۴ کاراکتری در هر دو فایل، سپس برابریِ دو هش با هم | حذفِ هش از سندِ پژوهشی → قرمز (دقیقاً یک هش لازم است) | هشِ دو فایل باید **یکی** باشد — برابر نبودن یعنی دستِ کم یکی از دو فایل دربارهٔ فایلِ دیگری حرف می‌زند |
| `test_security_md_callback_trackid_claim_tracks_the_vendored_evidence` | دو نقلِ قولِ `$_GET['trackId']` و `'wc_order' => $order_id` در سندِ پژوهشی | نبودِ هر دو → `SECURITY.md` باید دوباره `UNKNOWN` را برگرداند (بدونِ سند، پاسخِ بی‌منبع بدتر از گپِ صادقانه است) | بودنِ هر دو → `SECURITY.md` نباید جملهٔ `UNKNOWN` را داشته باشد و **باید** به `docs/ZIBAL-RESEARCH.md` اشاره کند |
| `test_verify_amount_unknowns_track_the_vendored_evidence` | دو نقلِ قولِ `isset($result->result, $result->amount)` و `amounts_equal($result->amount, $Amount)` در سندِ پژوهشی | نبودِ هر دو → هر دو سند (`SECURITY.md` **و** `docs/RELEASE-GATES.md`) باید `UNKNOWN` را برگردانند | بودنِ هر دو → هیچ‌کدام نباید `UNKNOWN` را داشته باشند و هر دو باید به سندِ پژوهشی اشاره کنند. عمداً گاردِ جداگانه از گاردِ `trackId`، چون جمله‌ها و فایل‌های متفاوتی را می‌خوانند |
| `test_contributing_document_count_matches_the_docs_directory` | `count(glob(docs/*.md))` در برابرِ کلمهٔ عددیِ جملهٔ اولِ بخشِ مستنداتِ `CONTRIBUTING.md` | کلمهٔ نادرست → قرمز (`says Five … but docs/ holds 6`) | جملهٔ حذف/بازنویسی‌شده → قرمز (ساختاری که گارد می‌خواند عوض شده) |

### g) هفت جهش (هر کدام دقیقاً یک بار — الگو پیش از اجرا شمرده شد؛ ادامهٔ M18 در PR #39)

| جهش | خروجی |
|---|---|
| M19 — در `docs/ZIBAL-RESEARCH.md`: `'wc_order' => $order_id` → `$customer_id` (نیمهٔ دومِ شاهدِ گاردِ `trackId`) | `test_security_md_callback_trackid_claim_tracks_the_vendored_evidence` قرمز با پیامِ خودش: `no longer carries both verbatim quotes … SECURITY.md has to record the UNKNOWN again` · `Failures: 1` |
| M20 — در `SECURITY.md`: برگرداندنِ جملهٔ `Whether the Zibal callback URL actually carries \`trackId\` is **UNKNOWN**` | همان گارد، جهتِ دوم قرمز: `still quotes Zibal's own $_GET['trackId'] read … must stop recording it as an UNKNOWN` · `Failures: 1` |
| M21 — در `docs/ZIBAL-RESEARCH.md`: `isset($result->result, $result->amount)` → `isset($result->result)` (نیمهٔ اولِ شاهدِ گاردِ مبلغ) | `test_verify_amount_unknowns_track_the_vendored_evidence` قرمز با پیامِ خودش: `no longer carries both verbatim quotes … SECURITY.md must record the verify-amount UNKNOWN again` · `Failures: 1` |
| M22 — در `docs/RELEASE-GATES.md`: برگرداندنِ `UNKNOWN: whether the response carries an \`amount\` field at all.` | همان گارد، جهتِ دوم قرمز: `still records the verify-amount field as an UNKNOWN … a stale UNKNOWN in the owner-decision section misdirects the approval being asked for` · `Failures: 1` |
| M23 — در `CONTRIBUTING.md`: `Six documents` → `Five documents` | `test_contributing_document_count_matches_the_docs_directory` قرمز با پیامِ خودش: `says Five document(s) … but docs/ holds 6` · `Failures: 1` |
| M24 — در `docs/ZIBAL-RESEARCH.md`: حذفِ کاملِ هشِ `6dce86ab…d0d59e2a` | `test_zibal_research_records_the_same_reproducible_source_as_the_evidence_log` قرمز با پیامِ خودش: `must record exactly one 64-hex artifact digest …` · `Failures: 1` |
| M25 — در `docs/ZIBAL-RESEARCH.md`: جایگزینیِ هش با یک مقدارِ ۶۴ کاراکتریِ دیگر (دو فایل باید ناسازگار شوند) | همان گارد، جهتِ دوم قرمز: `The research document and the evidence log record different digests … at least one set of line numbers is wrong` · `Failures: 1` |

**درسِ تکراریِ این اجرا (همان درسِ T-030):** دو anchor که داخلِ رشتهٔ `php -r` با `php -r` در پوسته نوشته شده بود **اصلاً اعمال نشدند** — پشتِ `php -r` داخلِ دابل‌کوتیشنِ پوسته، backtick به command substitution تبدیل می‌شود و داخلِ رشتهٔ دابل‌کوتیشنِ PHP هم `\`` عمداً backslash را نگه می‌دارد؛ نتیجه anchorی بود که هیچ‌جا match نمی‌شد. **یک جهشِ اعمال‌نشده مدرک نیست**، پس anchorها به یک فایلِ PHPِ بیرون از مخزن منتقل شدند (`count` پیش از هر ویرایش ثبت می‌شود) و دوباره اجرا شدند. خروجی کامل: `mut40.log`. پس از بازگردانی، `git status --porcelain` فقط همان شش فایلِ تغییریافته و یک فایلِ نو را نشان داد.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** اجرای کاملِ سوئیت روی همین درخت · **Expected:** سبز · **Actual:** `OK (180 tests, 1289 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی، پس از آخرین ویرایش):** `phpunit` `OK (180 tests, 1289 assertions)` · `phpcs` `exit=0` · `phpstan` `exit=0` (`[OK] No errors`) · `php -l` روی ۴۹ فایلِ `wp-content`+`tests`+`bin` → `lint_fail=0` · `composer validate` `exit=0` (`./composer.json is valid`).

**بازگردانی:** `git revert` روی squash این PR. **هیچ کدِ اجرا (`wp-content/`) تغییر نکرده** — فقط سند + تست.

## T-033 — بازخوانیِ ادعاهای `SECURITY.md`: یک شمارهٔ نادرست + یک انتسابِ غلطِ فراخوانی

**تاریخ:** 2026-12-07 · **PR:** #41 · **هیچ کدِ اجرایی (`wp-content/`) تغییر نکرد** — فقط سند + تست.

### a) مشکلِ ثبت‌شده

بازخوانیِ خط‌به‌خطِ `SECURITY.md` در برابرِ کد — خودِ سند ادعا می‌کند «Every claim in this file is now checked rather than remembered» — دو ادعای نادرست پیدا کرد:

| # | ادعای ثبت‌شده در `SECURITY.md` | واقعیتِ اندازه‌گیری‌شده |
|---|---|---|
| 1 | «the theme … does print HTML, in the **five** `wp-content/themes/bamero/patterns/*.php` files» | آن دایرکتوری **۳** فایل دارد (`404.php`, `no-results.php`, `no-search-results.php`) و هر سه چاپ می‌کنند — مجموعاً ۶ فراخوانیِ `echo` (`esc_html__` ۴ بار، `esc_attr__` ۲ بار) |
| 2 | «The charged amount is read from the order (`$order->get_total()`) **inside `PaymentProcessor::start_payment()`**» و دوباره «from `$order->get_total()` in **`start_payment()`**» | تنها جایی که `$order->get_total()` را دارد `WooOrderGatewayAdapter::get_order_summary()` است (خط ۴۶)؛ در کلِ `wp-content/` دقیقاً **۱** بار آمده. `PaymentProcessor::start_payment()` فقط `$order['amount']` را از خلاصه‌ای می‌خواند که همان port برگردانده |

**چرا این دو تا الان پیدا نشده بودند:** گاردِ شماره ۱ فقط *دایرکتوریِ* چاپ‌کننده را در سند چک می‌کند (`test_security_md_names_every_place_php_actually_prints`) و هیچ‌جا تعداد فایل‌ها را نمی‌شمارد؛ و ادعای شماره ۲ هیچ گاردی نداشت. هر دو خواصِ امنیتی (فرارویِ سروری، هیچ‌وقت از request) به‌طورِ مستقل درست بودند — به همین دلیل انتسابِ غلط ماندگار شد و خطرناک هم نبود؛ ولی خواننده‌ای که بخواهد راستی‌آزمایی کند «مبلغِ شارژشده از کجا خوانده می‌شود؟» به تابعِ اشتباه می‌رفت.

**نکتهٔ مهم:** `docs/RELEASE-GATES.md` و سطرِ T-029 در همین فایل درست می‌نویسند (`WooOrderGatewayAdapter::get_order_summary()` reads `$order->get_total()`) — یعنی `SECURITY.md` **تنها** سندِ نادرست بود و اصلاح، همسوسازی با بقیهٔ مخزن است نه تغییرِ رفتار.

### b) اندازه‌گیری (Input / Action / Expected / Actual / Evidence)

**Input:** `grep -rn 'get_total()' wp-content/` · `ls wp-content/themes/bamero/patterns/` · `grep -o 'echo [a-z_]*' …patterns/*.php`
**Action:** اجرای هر سه روی همین درختِ `main` (قبل از هر ویرایشی)
**Expected:** شمارش‌ها با ادعاهای سند برابر باشند
**Actual:** `get_total_in_wpcontent=1` (فقط `WooOrderGatewayAdapter.php:46`) · `files=3` · `total=6` فراخوانیِ `echo`
**Evidence:** خروجی مستقیم grep/ls؛ `git status --porcelain` قبل از ویرایش خالی بود (HEAD `59b065c`)

### c) اصلاح انجام‌شده

- `SECURITY.md`: انتسابِ مبلغ به `WooOrderGatewayAdapter::get_order_summary()` (و اینکه همان به `PaymentProcessor::start_payment()` به‌صورتِ `$order['amount']` می‌رسد) — در هر دو جایی که تکرار شده بود؛ و «five» → «three».
- دو گاردِ **دوطرفهٔ** نو در `tests/Unit/DocsIntegrityTest.php`:
  - `test_security_md_pattern_file_count_matches_the_filesystem` — شماره و مسیر را از **جملهٔ خودِ سند** می‌خواند و فقط فایل‌هایِ *چاپ‌کننده* را در همان مسیر می‌شمارد (یک فایلِ چهارمِ بی‌`echo` این گارد را قرمز نمی‌کند، چون جمله را نقض نمی‌کند).
  - `test_security_md_attributes_the_order_total_read_to_the_function_that_makes_it` — تنها فایلِ حاویِ `$order->get_total()` را در `wp-content/` پیدا می‌کند، کلاس و متودِ همان فراخوانی را **از خودِ کد** استخراج می‌کند، و می‌خواهد (۱) هر دو ذکرِ `$order->get_total()` در `SECURITY.md` همان `Class::method()` را در ۲۲۰ کاراکترِ بعد بیاورد و (۲) سطرِ `منبعِ مبلغِ تراکنش` در T-029 همان را نام ببرد. یعنی کد، سندِ امنیتی و لاگِ شواهد باید هر سه یک تابع را نام ببرند.

**Input:** `php vendor/bin/phpunit --no-coverage --filter 'test_security_md_pattern…|test_security_md_attributes…'` · **Action:** اجرای پایهٔ هر دو گارد روی درختِ اصلاح‌شده · **Expected:** سبز · **Actual:** `OK (2 tests, 38 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

### d) شش جهش (هر کدام دقیقاً یک بار — الگو پیش از اجرا شمرده شد؛ ادامهٔ M25 در PR #40)

| جهش | خروجی |
|---|---|
| M26 — در `SECURITY.md`: `in the three …patterns/*.php files` → `five` | `test_security_md_pattern_file_count_matches_the_filesystem` قرمز با پیامِ خودش: `says the theme prints in the five … but 3 file(s) there actually print` · `Failures: 1` |
| M27 — روی سیستم‌فایل: ساختِ فایلِ چهارمِ چاپ‌کننده در `themes/bamero/patterns/` | همان گارد، جهتِ دوم: `says … in the three … but 4 file(s) there actually print` · `Failures: 1` |
| M28 — در `SECURITY.md`: انتسابِ فراخوانیِ مبلغ در بولتِ قیمت‌گذاری → `inside PaymentProcessor::start_payment()` | `test_security_md_attributes_the_order_total_read_to_the_function_that_makes_it` قرمز با پیامِ خودش: `mentions $order->get_total() here without naming WooOrderGatewayAdapter::get_order_summary()` · `Failures: 1` |
| M29 — در `docs/TEST-EVIDENCE.md`: سطرِ T-029 «منبعِ مبلغِ تراکنش» → `PaymentProcessor::start_payment()` | همان گارد، جهتِ دوم: `names PaymentProcessor::start_payment() as the source of the transaction amount while the code reads it in WooOrderGatewayAdapter::get_order_summary()` · `Failures: 1` |
| M30 — در کد: `'amount' => $order->get_total()` → `$order->get_subtotal()` در `WooOrderGatewayAdapter.php` | همان گارد، جهتِ سوم (سمتِ کد): `must be read from exactly one place under wp-content …` · `Failures: 1` |
| M31 — در `SECURITY.md`: دومین ذکرِ `$order->get_total()` (بخشِ عدمِ تطبیقِ مبلغ) → `in start_payment()` | همان گارد، اثباتِ اینکه **هر ذکر جداگانه** چک می‌شود نه فقط اولی: همان پیامِ `without naming …` · `Failures: 1` |

خروجی کامل: `mut41.log`. هر شش الگو پیش از اجرا `count=1` شمرده شد (پنج‌تایِ دارایِ backtick از فایلِ `mut41_patch.php` در بیرونِ مخزن اجرا شدند — درسِ `php -r` داخلِ رشتهٔ نقلِقولِ دوگانه، همان T-030/T-032). پس از بازگردانی، `git status --porcelain` فقط `M SECURITY.md` و `M tests/Unit/DocsIntegrityTest.php` را نشان داد و فایلِ موقتِ `patterns/zz-mut41.php` حذف شد.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی، پس از آخرین ویرایش):** `phpunit` `OK (182 tests, 1327 assertions)` · `phpcs` `exit=0` · `phpstan` `exit=0` (`[OK] No errors`) · `php -l` روی ۴۹ فایلِ `wp-content`+`tests`+`bin` → `lint_files=49 lint_fail=0` · `composer validate --strict --no-check-publish` `exit=0` (`./composer.json is valid`). `git status --porcelain wp-content` خالی است — **هیچ کدِ اجرایی تغییر نکرده.**

**بازگردانی:** `git revert` روی squash این PR. **هیچ کدِ اجرا (`wp-content/`) تغییر نکرده** — فقط سند + تست.

## T-034 — ادعای انحصاریِ «تنها `microtime`» در دو سند، با `grep` رد می‌شود

**تاریخ:** 2026-12-07 · **PR:** #42 · **هیچ کدِ اجرایی تغییر نکرد** — فقط سند + تست.

### a) مشکلِ ثبت‌شده

یکی از همان کلاسِ نقصِ T-033 (ادعای شمارشی/انحصاری که در برابرِ مخزن درست نیست)، این بار در **دو** سند:

| سند | ادعا |
|---|---|
| `README.md` | «The **only** `microtime` in this repository is a deadline loop in `tests/Unit/CurlTransportTest.php`» |
| `docs/RUNBOOK.md` | «The **one** `microtime` in this repository is a test's deadline loop (`tests/Unit/CurlTransportTest.php`)» |

**اندازه‌گیری:** `grep -rn "microtime(\|hrtime(" --include='*.php' . | grep -v /vendor/` → **۵ خط در دو فایل**: `tests/Unit/CurlTransportTest.php` (۲ فراخوانیِ واقعی، خطوط ۳۵۰/۳۵۲) و `tests/Unit/DocsIntegrityTest.php` (۳ بار: دو بار در docblockِ خودِ گاردِ زمان‌سنجی، یک بار رشتهٔ literalی که همان گارد با `substr_count` می‌شمارد).

یک خواننده که برای راستی‌آزماییِ این جمله `grep` بزند **دو فایل** می‌بیند و نمی‌فهمد کدام جمله دروغ می‌گوید — دقیقاً همان چیزی که در T-033 برای «five patterns» رخ داد.

**نکتهٔ مهم دربارهٔ شدت:** خودِ ادعا دربارهٔ *فراخوانی‌ها* درست بود — `CurlTransportTest` تنها جایی است که واقعاً زمان‌سنجی می‌شود، و `DocsIntegrityTest` هیچ زمانی را ثبت نمی‌کند. پس اصلاح گفت «`microtime(` **call**» و فایلِ دیگری را که `grep` برمی‌گرداند هم نام برد؛ یک خصوصیتِ درست حذف نشد، فقط ادعایِ انحصاریِِِِِ که متنی بود اصلاح شد.

**چرا تا الان پیدا نشده بود:** گاردِ موجودِ `test_readme_timing_absence_claim_matches_the_runtime_code` فقط *صفر بودنِ زمان‌سنجی در `wp-content/`* و جملهٔ «not measurable from this code today» را چک می‌کند؛ هیچ‌جا گفتهٔ «تنها … در این مخزن» را نمی‌سنجد.

### b) اندازه‌گیری (Input / Action / Expected / Actual / Evidence)

**Input:** `grep -rn "microtime(\|hrtime(" --include='*.php' . | grep -v '/vendor/'`
**Action:** اجرای grep روی `main` (`937ea4a`) قبل از هر ویرایشی
**Expected:** تعداد فایل‌ها با ادعای «تنها» برابر باشد
**Actual:** ۵ خط در ۲ فایل (۲ فراخوانی در `CurlTransportTest` + ۳ اشارهٔ متنی در `DocsIntegrityTest`)
**Evidence:** خروجی مستقیم grep؛ `git status --porcelain` قبل از ویرایش خالی بود

### c) اصلاح انجام‌شده

- `README.md`: «only `microtime`» → «only `microtime(` **call**» + ذکرِ اینکه `grep` فایلِ `tests/Unit/DocsIntegrityTest.php` را هم برمی‌گرداند و آن فقط همان متن را می‌شمارد.
- `docs/RUNBOOK.md`: همان اصلاح در بخشِ ۶ (Observability).
- گاردِ نوی دوطرفه و **برگرفته از خودِ مخزن**: `test_timing_exclusivity_claims_name_every_file_that_mentions_the_timing_call` — هر فایلِ PHP در مخزن (به‌جز `vendor/` و دایرکتوری‌های نقطه‌ای) که `microtime(` یا `hrtime(` داشته باشد باید **در هر دو سند نام‌گذاری شود**. یعنی افزودنِ یک زمان‌سنجیِ واقعی در آینده، هر دو جمله را وادار به بازنویسی می‌کند تا انحصاری و نادرست نمانند — دقیقاً همان مسیری که این دو جمله طی کردند.

**Input:** `php vendor/bin/phpunit --no-coverage --filter test_timing_exclusivity…` · **Action:** اجرای پایهٔ گارد روی درختِ اصلاح‌شده · **Expected:** سبز · **Actual:** `OK (1 test, 58 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

### d) چهار جهش (هر کدام دقیقاً یک بار — الگو پیش از اجرا شمرده شد؛ ادامهٔ M31 در PR #41)

| جهش | خروجی |
|---|---|
| M32 — در `README.md`: `tests/Unit/DocsIntegrityTest.php` → `CurlTransportTest` (سند دیگر فایلِ خودِ grep را نام نمی‌برد) | `test_timing_exclusivity_claims_name_every_file_that_mentions_the_timing_call` قرمز با پیامِ خودش: `README.md claims to say where the only timing call … returns tests/Unit/DocsIntegrityTest.php and this document never names it` · `Failures: 1` |
| M33 — در `docs/RUNBOOK.md`: همان جایگزینی | همان گارد، سندِ دوم: `docs/RUNBOOK.md claims … never names it` · `Failures: 1` |
| M34 — روی سیستم‌فایل: ساختِ `tests/Unit/zz-mut42.php` حاویِ `microtime( true )` | همان گارد، جهتِ مخزن: `… returns tests/Unit/zz-mut42.php and this document never names it` · `Failures: 1` |
| M35 — در `README.md`: `CurlTransportTest` → `SomeOtherTest` (سند فایلی را نام می‌برد که اصلاً فراخوانی ندارد) | همان گارد: `… returns tests/Unit/CurlTransportTest.php and this document never names it` · `Failures: 1` |

خروجی کامل: `mut42.log`. هر چهار الگو (هر ستشان دارایِ backtick بود، به‌جز M34) پیش از اجرا `count=1` شمرده شد و سه‌تایِ متنی از `mut42_patch.php` در بیرونِ مخزن اجرا شدند. پس از بازگردانی `git status --porcelain` فقط `M README.md`، `M docs/RUNBOOK.md`، `M tests/Unit/DocsIntegrityTest.php` را نشان داد.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی، پس از آخرین ویرایش):** `phpunit` `OK (183 tests, 1386 assertions)` · `phpcs` `exit=0` · `phpstan` `exit=0` (`[OK] No errors`) · `php -l` روی ۴۹ فایل → `lint_files=49 lint_fail=0` · `composer validate --strict --no-check-publish` `exit=0` · `git status --porcelain wp-content` خالی — **هیچ کدِ اجرایی تغییر نکرده.**

**یک شکستِ واقعی در همین PR، ثبت‌شده نه پنهان‌شده:** پس از نوشتنِ bulletِ مربوطه در `CHANGELOG.md`، گاردِ `test_a_document_that_quotes_readme_quotes_wording_readme_actually_contains` قرمز شد — `CHANGELOG.md` متنِ *قدیمیِ* README را داخلِ میل‌قوس کنارِ `README.md` نقل کرده بود، در حالی که README همان متن را عوض کرده بود (دقیقاً همان نقصِ T-025 که همین گارد برای همان ساخته شده). با بازنویسیِ bullet به‌صورتِ نقلِقولِ غیرِ میل‌قوسی و برابر با متنِ فعلیِ README برطرف شد؛ سوئیت بعد از آن `OK (183 tests, 1386 assertions)`.

**بازگردانی:** `git revert` روی squash این PR. **هیچ کدِ اجرا تغییر نکرده** — فقط سند + تست.

## T-035 — سه ادعای غیابِ امنیتیِ `SECURITY.md` اجراشدنی شدند

**تاریخ:** 2026-12-07 · **PR:** #43 · **هیچ کدِ اجرایی تغییر نکرد** — فقط تست (+ سند در صورت نیاز).

### a) مشکلِ ثبت‌شده

`SECURITY.md` در بخش «Verified properties of this codebase» سه ادعای غیابیِ مطلق به زمانِ حال می‌گفت:

| ادعا | وضعیتِ قبل از این PR |
|---|---|
| «The plugin contains **zero** `$wpdb` references» | درست، ولی **هیچ گاردی نداشت** |
| «The plugin registers none [REST endpoints]» | درست، ولی **هیچ گاردی نداشت** |
| «No nonce or capability checks in this plugin» | درست، ولی **هیچ گاردی نداشت** |

**اندازه‌گیری:** `grep -rn '\$wpdb' wp-content/plugins/` → `0` · `grep -rn 'register_rest_route\|rest_api_init' wp-content/plugins/` → `0` · `grep -rn 'wp_verify_nonce\|check_ajax_referer\|current_user_can' wp-content/plugins/` → `0` — هر سه درست‌اند، ولی دقیقاً همان حفرهٔ T-033 («five patterns») و T-034 («only microtime») را دارند: ادعای مطلقی که هیچ‌چیز دوباره کد را نمی‌خواند، بی‌صدا کهنه می‌شود — و در این مورد در **جهتِ امن** (ادعای غیابی وقتی چیزی ظاهر شده)، که باز هم نادرست است.

### b) اندازه‌گیری (Input / Action / Expected / Actual / Evidence)

**Input:** سه grep بالا روی `wp-content/plugins/` + `grep -rn "Esc\|..."` برای شش sniff لیست‌شده در `CONTRIBUTING.md`
**Action:** اجرای هر چهار دستور روی `main` (`b31c1e0`) پیش از هر ویرایشی
**Expected:** صفر بودنِ سه شمارش؛ وجودِ ش sniff در `phpcs -e --standard=WordPress`
**Actual:** `wpdb=0`، `rest=0`، `nonce_cap=0`؛ هر شش `OK` (شامل `PreparedSQLPlaceholders` که `CONTRIBUTING` جداگانه نام برده)
**Evidence:** خروجی مستقیم؛ `git status --porcelain` قبل از ویرایش فقط `M tests/Unit/DocsIntegrityTest.php`

### c) اصلاح انجام‌شده

گاردِ نوی دوطرفه: `test_security_md_plugin_absence_claims_match_the_plugin_code` — برای هر سه سازه، **هر دو جهت** را می‌سنجد و هر شکست پیامِ خودش را دارد:

- کد **دارای** سازه شد → ادعا باید **حذف/بازنویسی** شود (با دلیل: برای `$wpdb` این AGENTS.md §1 است که HPOS را تنها فروشگاهِ سفارش می‌داند؛ برای REST این §7 است که `permission_callback` را `__return_true` ممنوع می‌کند).
- کد **بدونِ** سازه است → ادعا باید **وجود داشته باشد** (یک خصوصیتِ امنیتیِ این کدپایه است و نباید بی‌دلیل حذف شود، وگرنه خواننده فکر می‌کند چون نقض شده برداشته شده).

دامنه: `wp-content/plugins/` چون هر سه جمله می‌گوید «The plugin»؛ خروجیِ تم را گاردِ `test_security_md_names_every_place_php_actually_prints` پوشش می‌دهد. یک assertionِ همیشگی هم هست که بخشِ `## Verified properties of this codebase` وجود دارد، تا تست هیچ‌وقت بدون assertion اجرا نشود.

**Input:** `php vendor/bin/phpunit --no-coverage --filter test_security_md_plugin_absence…` · **Action:** پایهٔ گارد روی درختِ اصلاح‌شده · **Expected:** سبز · **Actual:** `OK (1 test, 23 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

### d) شش جهش (هر کدام دقیقاً یک بار — الگو پیش از اجرا شمرده شد؛ ادامهٔ M35 در PR #42)

| جهش | خروجی |
|---|---|
| M36 — روی سیستم‌فایل: `$wpdb->get_results` داخلِ پلاگین | `SECURITY.md still claims "**No direct SQL.** … zero `$wpdb` references." but the plugin now contains 1 occurrence(s)…` · `Failures: 1` |
| M37 — در `SECURITY.md`: جملهٔ zero-`$wpdb` بازنویسی شد (کد تمیز است) | `The plugin contains no $wpdb reference, which is a security property… must keep stating it while it is true…` · `Failures: 1` |
| M38 — روی سیستم‌فایل: `register_rest_route` داخلِ پلاگین | `… still claims "**No REST endpoints.** …" but the plugin now contains 2 occurrence(s) of a REST route registration. …permission_callback must never be __return_true…` · `Failures: 1` |
| M39 — در `SECURITY.md`: جملهٔ no-REST حذف شد | `The plugin contains no REST route registration, which is a security property…` · `Failures: 1` |
| M40 — روی سیستم‌فایل: `current_user_can` داخلِ پلاگین | `… still claims "**No nonce or capability checks in this plugin.**" but the plugin now contains 1 occurrence(s)…` · `Failures: 1` |
| M41 — در `SECURITY.md`: جملهٔ no-nonce حذف شد | `The plugin contains no nonce or capability check, which is a security property…` · `Failures: 1` |

خروجی کامل: `mut43.log`. هر شش الگوی متنی (دارایِ backtick و `$`) از `mut43_patch.php` در بیرونِ مخزن اجرا شد و `count=1` گرفت.

**یک شکستِ عملیاتی در همان اجرا، ثبت‌شده نه پنهان‌شده:** نخستین اجرای harness وقتی `SECURITY.md` را جهش داد، به‌خاطرِ `$wpdb` در برچسبِ خطِ `run_guard` (زیرِ `set -u` در zsh) میانِ راه قطع شد و فایلِ `.bak` در اجرای دوم با نسخهٔ جهش‌یافته بازنویسی شد. بازیابی با `git checkout -- SECURITY.md` (فایل در HEAD دست‌نخورده بود) انجام شد و harness بازنویسی شد تا به‌جای `.bak` از `git checkout` برای بازگردانی استفاده کند — درسِ عملی: بازگردانیِ mutation باید از VCS باشد، نه از کپیِ کنارِ فایل.

پس از بازگردانیِ نهایی `git status --porcelain` فقط `M CHANGELOG.md`، `M docs/RELEASE-GATES.md`، `M docs/RUNBOOK.md`، `M docs/TEST-EVIDENCE.md`، `M tests/Unit/DocsIntegrityTest.php` را نشان داد — فایلِ موقتِ `mut43.php` حذف شده و هیچ `.bak`ای باقی نمانده.

**یک شکستِ واقعی در همین PR، ثبت‌شده نه پنهان‌شده:** اولین اجرای `phpcs` روی این فایل `exit=2` شد — دو `WARNING` از `WordPress.Arrays.MultipleStatementAlignment` روی کلیدهای آرایهٔ `$constructs` (ردیف‌های `'$wpdb reference'` و `'REST route registration'`). با `phpcbf` روی همان فایل برطرف شد (`A TOTAL OF 2 ERRORS WERE FIXED IN 1 FILE`) و همهٔ گیت‌ها دوباره از صفر اجرا شدند.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی، پس از آخرین ویرایش):** `phpunit` `OK (184 tests, 1409 assertions)` · `phpcs` `exit=0` · `phpstan` `exit=0` (`[OK] No errors`) · `php -l` روی ۴۹ فایل → `lint_files=49 lint_fail=0` · `composer validate --strict --no-check-publish` `exit=0` · `git status --porcelain wp-content` خالی — **هیچ کدِ اجرایی تغییر نکرده.** بازاجرای کاملِ harness روی درختِ نهایی: ۶/۶ جهش قرمز شد.

**بازگردانی:** `git revert` روی squash این PR. **هیچ کدِ اجرا تغییر نکرده** — فقط تست.

## T-036 — چهار ادعای شمارشیِ بدونِ گارد در اسنادِ راهنما

**تاریخ:** 2026-12-07 · **PR:** #44 · **هیچ کدِ اجرایی تغییر نکرد** — فقط تست (+ چهار جملهٔ سند که شمارهٔ خودشان را درست می‌کردند).

### a) مشکلِ ثبت‌شده

همان شکلِ T-034 و T-035، این بار روی **ادعاهایِ شمارشی** — یعنی جمله‌هایی که یک عدد می‌گویند و هیچ‌چیز دوباره آن عدد را نمی‌شمرد:

| ادعا | فایل : خط | درست بود؟ | گارد؟ |
|---|---|---|---|
| «It runs **four gates**» / «those **four** plus» / `composer check # = lint + phpcs + phpstan + phpunit` | `docs/RUNBOOK.md:86,87,83` | بله — `scripts.check` دقیقاً ۴ `@refs` | **ندارد** |
| «`README.md`'s **four steps**» / «the **four** rollback steps» | `docs/RUNBOOK.md:116,306` | بله — `## Rollback` دقیقاً ۴ مرحلهٔ شماره‌دار | **ندارد** |
| «**Two** guards exist» | `CONTRIBUTING.md:186` | بله — ۱ متد در `PluginBootstrapTest` + ۱ grep در `ci.yml` | **ندارد** |
| یادداشتِ `[citation:N]` می‌گفت نشانگرها از `AGENTS.md` **§3** می‌آیند | `SECURITY.md:13` | **نادرست** — نشانگرهای همین فایل `2,14` (از §3) **و `3,9`** (از §4) است | **ندارد** |

**اندازه‌گیری:** `composer.json → scripts.check` = `["@lint","@phpcs","@analyse","@test"]` (۴) · `awk` روی `README.md` بخش `## Rollback` → ۴ خطِ `^[0-9]+\. ` · `awk` روی `docs/RUNBOOK.md` بخش `## 4. Rollback` → ۴ · `grep -n '§' SECURITY.md` → نشانگرهای `3,9` در §4 و `2,14` در §3 · `grep -c '`PluginBootstrapTest::' CONTRIBUTING.md` → ۱.

**نکتهٔ روشیِ گارد:** در `RUNBOOK` سه شماره دو ادعا نیست — یکی از آن‌ها کامنتِ خط ۸۳ است که ابزارها را نام می‌برد نه نامِ اسکریپت‌ها (`analyse` = phpstan، `test` = phpunit)، پس گارد فقط **تعدادش** را با تعداد `@refs` مقایسه می‌کند و نام‌ها را به گاردِ موجودِ `test_contributing_gate_block_matches_composer_scripts` واگذار می‌کند — دو گارد روی یک داده، هر کدام شکستِ متفاوتی دارند.

### b) اندازه‌گیری (Input / Action / Expected / Actual / Evidence)

**Input:** چهار فایلِ بالا + `composer.json` + `PluginBootstrapTest.php` + `.github/workflows/ci.yml`
**Action:** پیش از هر ویرایشی روی `main` (`b3d023d`) شمرده شد؛ سپس چهار گاردِ نو نوشته شد
**Expected:** شمارهٔ هر ادعا = شمارهٔ مشتق‌شده از خودِ مخزن
**Actual:** چهار شمارش تأیید شد (۴/۴/۲/§3+§4)؛ گیتِ تکیِ هر گارد `OK`
**Evidence:** `git status --porcelain` پیش از ویرایش خالی؛ خروجی مستقیم PHPUnit

### c) اصلاح انجام‌شده

چهار گاردِ نو در `tests/Unit/DocsIntegrityTest.php`:

1. `test_runbook_composer_check_gate_claims_match_the_composer_script` — سه شمارهٔ `RUNBOOK` («four gates»، «the same four plus»، کامنتِ `# = …`) در برابرِ `count(scripts.check)`. هر سه با `self::fail()` صریح اگر جمله حذف شود.
2. `test_runbook_rollback_step_claims_match_the_readme` — شمارهٔ مرحله‌های `## Rollback` در README (منبع) در برابرِ دو شمارهٔ `RUNBOOK` **و** در برابرِ شمارشِ واقعیِ `## 4. Rollback` در خودِ `RUNBOOK`.
3. `test_contributing_false_green_guard_claims_match_the_repository` — نامِ متدِ نام‌برده در `CONTRIBUTING` باید در `PluginBootstrapTest` وجود داشته باشد؛ شکلِ `OK (N tests, N assertions)` باید طوری باشد که `grep -qE` خودِ `ci.yml` نمونه‌اش را بپذیرد (نمونه با `N=184` ساخته می‌شود)؛ و «Two» باید برابرِ جمعِ همان دو باشد.
4. `test_security_md_citation_note_names_the_agents_sections_that_supply_its_markers` — هر `[citation:N]`ِ `SECURITY.md` در `AGENTS.md` پیدا و بخشِ (§) صاحبش استخراج می‌شود؛ یادداشت باید **دقیقاً** همان مجموعهٔ بخش‌ها را نام ببرد. دو جهت: بخشِ صاحبِ نشانگر که نام برده نشده، و بخشی که نام برده شده ولی نشانگری ندارد.

**Input:** `php vendor/bin/phpunit --no-coverage` · **Action:** کل مجموعه روی درختِ اصلاح‌شده · **Expected:** سبز · **Actual:** `OK (188 tests, …)` پس از ثبتِ T-036 · **Evidence:** خروجی مستقیم PHPUnit.

### d) هشت جهش (هر کدام دقیقاً یک بار — الگو پیش از اجرا شمرده شد؛ ادامهٔ M41 در PR #43)

| جهش | خروجی |
|---|---|
| M42 — `RUNBOOK`: «four gates» → «five gates» | `docs/RUNBOOK.md says `composer check` runs five gates, but composer.json scripts.check has 4 @-reference(s).` · `Failures: 1` |
| M43 — `composer.json`: حذفِ `@test` از `scripts.check` | `… runs four gates, but composer.json scripts.check has 3 @-reference(s).` · `Failures: 1` |
| M44 — `RUNBOOK`: «four steps» → «three steps» | `docs/RUNBOOK.md says the rollback has three step(s), but README.md `## Rollback` lists 4.` · `Failures: 1` |
| M45 — `README.md`: حذفِ مرحلهٔ ۴ `## Rollback` | `… says the rollback has four step(s), but README.md `## Rollback` lists 3.` · `Failures: 1` |
| M46 — `CONTRIBUTING`: «Two guards» → «Three guards» | `CONTRIBUTING.md says Three guard(s) exist against the ABSPATH-exit false green, but 2 could be verified.` · `Failures: 1` |
| M47 — `PluginBootstrapTest`: تغییرِ نامِ متدِ گارد | `… names PluginBootstrapTest::test_autoloadable_includes_files_never_call_exit() … but … has no such method` · `Failures: 1` |
| M48 — `ci.yml`: حذفِ خطِ `grep -qE '^OK \(' … phpunit.out` | `.github/workflows/ci.yml has no `grep -qE ... phpunit.out` false-green check, so CONTRIBUTING.md describes a guard that does not exist.` · `Failures: 1` |
| M49 — `SECURITY.md`: بازگردانیِ یادداشت به «§3» به‌تنهایی | `SECURITY.md's citation note names AGENTS.md section(s) 3, but the markers it carries are defined in section(s) 3, 4.` · `Failures: 1` |

خروجی کامل: `mut44.log`. هر هشت الگو (سه تایشان دارایِ backtick و `$`) از `mut44_patch.php` در بیرونِ مخزن اجرا شد و پیش از اجرا `substr_count = 1` گرفت.

**دو شکستِ عملیاتی در همین اجرا، ثبت‌شده نه پنهان‌شده:**

1. **M49 بارِ اول اصلاً اعمال نشد:** نخست در پَچر از `\u00a7` (بدونِ آکولاد) استفاده کردم که در PHP رشتهٔ تحتِ الفبا نیست، پس `needle count=0` گرفت و «NOT APPLIED» نوشت — درس: یک جهشِ اعمال‌نشده شواهد نیست؛ همان `substr_count` پیش از اجرا وادار به اعتراف کرد. با `\u{a7}` درست شد و شمارشِ `count=1` گرفت.
2. **بازگردانیِ `git checkout -- SECURITY.md` یادداشتِ §3/§4 را هم پاک کرد** چون آن ویرایش **در HEAD نبود** (بخشی از همین PR بود). همین اتفاق برای `RUNBOOK` افتاد. هر سه ویرایش دوباره اعمال شدند و `git status` فقط چهار فایلِ مقصود را نشان داد. درسِ تازه‌تر از T-035: `git checkout --` برای فایلِ **بدونِ تغییرِ مقصود** امن است، برای فایلی که خودت همین حالا ویرایش‌اش کرده‌ای نه — یا اول `stash`، یا restore را به وضعیتِ پیش-جهش برگردان.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی، پس از آخرین ویرایش):** `phpunit` `OK (188 tests, …)` · `phpcs` `exit=0` · `phpstan` `exit=0` (`[OK] No errors`) · `php -l` روی ۴۹ فایل → `lint_files=49 lint_fail=0` · `composer validate --strict --no-check-publish` `exit=0` · `git status --porcelain wp-content` خالی — **هیچ کدِ اجرایی تغییر نکرده.** بازاجرای کاملِ harness روی درختِ نهایی: ۸/۸ جهش قرمز شد.

**بازگردانی:** `git revert` روی squash این PR. **هیچ کدِ اجرا تغییر نکرده** — فقط تست و چهار جملهٔ سند.

## T-037 — مبنای ADR-004 سه فایل را «منبع» خود معرفی می‌کند، اما هیچ‌چیز آن فایل‌ها را نمی‌خواند

**تاریخ:** 2026-12-07 · **PR:** #47 · **هیچ کدِ اجرایی تغییر نکرد** — فقط تست.

### a) مشکلِ ثبت‌شده

ردیف `ADR-004` در `docs/RELEASE-GATES.md:16` سه ادعا می‌کند و ستونِ «منبع» همان ردیف نامِ **سه فایل** را می‌آورد: `composer.json`، `phpstan.neon`، `phpunit.xml.dist`. هیچ تستی هیچ‌کدام را نمی‌خواند:

| ادعا | مقدارِ ادعاشده | منبعِ واقعی (اندازه‌گیری) | گاردِ قبلی |
|---|---|---|---|
| «PHP `8.2+`» | 8.2 | `composer.json → require.php` = `>=8.2` | **ندارد** |
| «PHPStan level 6» | 6 | `phpstan.neon → parameters.level` = `6` | **ندارد** |
| «with WP/WC stubs» | هر دو | `scanFiles` هر دو فایلِ stubs را دارد | **ندارد** |
| «PHPUnit `11.x`» | 11 | `require-dev.phpunit/phpunit` = `^11.5` | **ندارد** |

**اندازه‌گیری:** `level 6` در **۷ جایگاه و ۶ فایل** تکرار شده — `CONTRIBUTING.md:46` و `:196`، `docs/RUNBOOK.md:45` و `:102`، `docs/RELEASE-GATES.md:16`، `.github/PULL_REQUEST_TEMPLATE.md:49`، `.github/workflows/ci.yml:70`. تنها گاردِ موجود `test_runbook_job_claims_match_the_workflow` است که **جدولِ RUNBOOK را با `ci.yml`** مقایسه می‌کند — یعنی دو نسخهٔ کپی‌شدهٔ یک عدد که با هم موافق‌اند، در حالی که هر دو ممکن است با خودِ پیکربندی ناسازگار باشند. `grep -rn 'level' tests/` روی `phpstan.neon` → **صفر**.

**نکتهٔ روشی:** `phpstan.neon` با `Symfony\Component\Yaml\Yaml::parseFile` خوانده می‌شود (آزمایش شد: `yaml_parse=OK`، `level=6`)، پس گارد عدد را **استخراج** می‌کند نه اینکه در متنِ تست بنویسد.

### b) اندازه‌گیری (Input / Action / Expected / Actual / Evidence)

**Input:** `phpstan.neon`، `composer.json`، `docs/RELEASE-GATES.md`، `docs/RUNBOOK.md`، `CONTRIBUTING.md`، `.github/PULL_REQUEST_TEMPLATE.md`، `.github/workflows/ci.yml`
**Action:** پیش از هر ویرایشی روی `main` (`2d6a58f`) شمرده و خوانده شد؛ سپس دو گاردِ نو نوشته شد
**Expected:** هر چهار عددِ ADR-004 از فایلِ نام‌بردهٔ خودش استخراج شود
**Actual:** هر چهار تأیید شد (8.2 / 6 / هر دو stubs / 11)؛ `OK (2 tests, 57 assertions)`
**Evidence:** `git status --porcelain` پیش از ویرایش فقط `M tests/Unit/DocsIntegrityTest.php`؛ خروجی مستقیم PHPUnit

### c) اصلاح انجام‌شده

دو گاردِ نو در `tests/Unit/DocsIntegrityTest.php`:

1. `test_phpstan_configuration_claims_match_phpstan_neon` — سطحِ تحلیل و `paths` را از `phpstan.neon` استخراج می‌کند، سپس **هر ادعای `PHPStan level N`** را در همهٔ `.md`ها (به‌علاوهٔ `ci.yml`) با آن مقایسه می‌کند، و ادعای `over \`wp-content\`, \`tests\` و \`bin\`` در `CONTRIBUTING.md` را با `paths`. **استثناء دو فایلِ تاریخی است، نه فهرستِ مجاز:** `CHANGELOG.md` و `docs/TEST-EVIDENCE.md` — هر دو لاگِ گذشته‌اند و لاگِ شواهد عمداً جهشی را ثبت کرده که عددِ `level 5` چاپ کرده. هزینهٔ صادقانهٔ این استثنا: ادعایی که **فقط** در یکی از این دو فایل باشد دیده نمی‌شود.
2. `test_adr_004_baseline_claims_match_the_files_it_cites` — ردیفِ ADR-004 را می‌شکافد، چهار عدد را از `composer.json` و `phpstan.neon` استخراج می‌کند و با ادعاهای خودِ ردیف **و** با جملهٔ `Stack baseline` در `RUNBOOK` مقایسه می‌کند. **دو جهتِ نقل‌قول:** فایلی که گارد می‌خواند باید در ردیف نام برده شود، و فایلی که ردیف نام می‌برد باید وجود داشته باشد.

**Input:** `php vendor/bin/phpunit --no-coverage --filter 'test_phpstan_configuration…|test_adr_004…'` · **Action:** پایهٔ دو گارد روی درختِ اصلاح‌شده · **Expected:** سبز · **Actual:** `OK (2 tests, 57 assertions)` · **Evidence:** خروجی مستقیم PHPUnit.

### d) نُه جهش (هر کدام دقیقاً یک بار — الگو پیش از اجرا شمرده شد؛ ادامهٔ M49 در PR #46)

| جهش | خروجی |
|---|---|
| M50 — `phpstan.neon`: `level: 6` → `7` | `.github/PULL_REQUEST_TEMPLATE.md claims PHPStan runs at level 6, but phpstan.neon declares level 7.` · `Failures: 1` |
| M51 — `phpstan.neon`: حذفِ `wp-content` از `paths` | `CONTRIBUTING.md says PHPStan analyses bin, tests, wp-content but phpstan.neon declares bin, tests.` · `Failures: 1` |
| M52 — `composer.json`: `require.php` `>=8.2` → `>=8.3` | `ADR-004 says PHP 8.2+ but composer.json requires PHP 8.3.` · `Failures: 1` |
| M53 — `composer.json`: `phpunit` `^11.5` → `^12.0` | `ADR-004 says PHPUnit 11.x but composer.json requires phpunit/phpunit ^12.` · `Failures: 1` |
| M54 — `RELEASE-GATES`: ادعای ADR `PHP \`8.2+\`` → `8.3+` | `ADR-004 says PHP 8.3+ but composer.json requires PHP 8.2.` · `Failures: 1` |
| M55 — `RUNBOOK`: `Stack baseline` «PHPUnit 11» → «12» | `docs/RUNBOOK.md's stack baseline says PHPUnit 12 but composer.json requires phpunit/phpunit ^11.` · `Failures: 1` |
| M56 — `phpstan.neon`: حذفِ stubsِ WooCommerce از `scanFiles` | `ADR-004 claims the analysis runs "with WP/WC stubs" but phpstan.neon's scanFiles no longer loads the WooCommerce stubs.` · `Failures: 1` |
| M57 — `RELEASE-GATES`: حذفِ `phpstan.neon` از ستونِ منبعِ ADR-004 | `ADR-004 states a baseline that can only be derived by reading phpstan.neon, but the row does not cite it.` · `Failures: 1` |
| M58 — `ci.yml`: برچسبِ شغل `level 6` → `level 5` | `.github/workflows/ci.yml claims PHPStan runs at level 5, but phpstan.neon declares level 6.` · `Failures: 1` |

خروجی کامل: `mut48.log`. هر نُه الگو با `substr_count = 1` **پیش از اجرا** تأیید شد؛ بازیابی با `git checkout --` و چون هر پنج فایلِ هدف در HEAD دست‌نخورده بود، `git diff` پس از بازیابی برای هر پنج فایل **۰ خط** شد.

**دو شکستِ عملیاتی در همین اجرا، ثبت‌شده نه پنهان‌شده:**

1. **الگوی نخستِ گارد راه نرفت:** عبارتِ `/over (.+?) \(\`phpstan\.neon\`\)/s` با پرچم `s` از پاراگراف گذشت و ۸۱ بخشِ بی‌ربط از کلِ `CONTRIBUTING.md` را گرفت (`Tests: 2, Assertions: 57, Failures: 1` روی چیزی که اصلاً جملهٔ هدف نبود). با افزودنِ لنگرِ `PHPStan level \d+ ` و حذفِ `s` درست شد — درس: یک الگوی `.+?` تنبل بدونِ لنگرِ جمله، در یک سندِ بزرگ شکستِ کاذب می‌دهد و پیامِ خطا هیچ راهنمایی نمی‌کند.
2. **الگوی M57 دو‌بار اعمال می‌شد:** دُمای عبارتِ نقل‌قول در **ردیفِ Gate 1** هم می‌آمد (`count=2`)، پس پَچر با `exit=1` و پیامِ `NOT APPLIED` متوقف شد و **جهش اعمال نشد** — درسِ تازه‌شدهٔ T-036: نه‌تنها باید شمارش را پیش از اجرا گرفت، بلکه الگو باید **به کلِ ردیف ADR-004** لنگر بخورد (`AGENTS.md\` §2; `) نه به دُمایی که چندین ردیف مشترک است. با افزودنِ همان پیشوند، `count=1` گرفت.

**یک شکستِ ابزاری، ثبت‌شده نه پنهان‌شده:** نخستین اجرای `phpcs` روی این فایل `exit=2` شد — دو `WARNING` از `Generic.Formatting.MultipleStatementAlignment` (ردیف‌های `$wordpress` / `$woocommerce`). با `phpcbf` برطرف شد (`A TOTAL OF 2 ERRORS WERE FIXED IN 1 FILE`) و همهٔ گیت‌ها دوباره از صفر اجرا شدند. همچنین پس از ارتقای `phpstan/phpstan` به `2.4.0` (PR #45) پیامِ `Unable to load dynamic library ... phpstan_turbo-8.5.so` محلی ظاهر شد — **خرابیِ محیطِ این دستگاه است، نه مخزن:** خروجی همچنان `[OK] No errors` و `exit=0` است و CI (لینوکس x64) چنین خطایی ندارد.

**گیت‌های محلی، هر پنج مورد (با `exit` واقعی، پس از آخرین ویرایش):** `phpunit` `OK (190 tests, 1505 assertions)` · `phpcs` `exit=0` · `phpstan` `exit=0` (`[OK] No errors`) · `php -l` روی ۴۹ فایل → `lint_files=49 lint_fail=0` · `composer validate --strict --no-check-publish` `exit=0` · `git status --porcelain wp-content` خالی — **هیچ کدِ اجرایی تغییر نکرده.** بازاجرای کاملِ harness روی درختِ نهایی: ۹/۹ جهش قرمز شد.

**بازگردانی:** `git revert` روی squash این PR. **هیچ کدِ اجرا تغییر نکرده** — فقط تست.

<!-- coderabbit-ai-generated:v1 -->

<!-- coderabbit-ai-generated-section:v1:3f59ef0c0885f48db3bc1f45087b86d503259fbb2c9c16f9db24adf5db9975b5 -->

## T-038 — بررسی مسیر خرید و حساب در مرورگر

- **ورودی:** WooCommerce 11.3.1 و WordPress 7.2 در محیط محلی؛ دو محصول مجازی ساختگی با قیمت ۱۵۰٬۰۰۰ و ۲۵۰٬۰۰۰ ریال؛ قالب فرزند فعال؛ حساب مهمان؛ زیبال فعال با پذیرندهٔ آزمایشی.
- **اقدام:** باز کردن سبد، تسویه و حساب در Chromium؛ افزودن یک محصول به سبد؛ فیلتر قیمت تا ۱۶۰٬۰۰۰ ریال؛ سپس حذف فیلتر. برای تفکیک مشکل پرداخت، فهرست روش‌های پرداخت کلاسیک و رجیستری Checkout بلوکی بررسی شد.
- **انتظار:** سبد و تسویه محتوای صفحات تنظیم‌شدهٔ ووکامرس را رندر کنند، حساب فرم ورود داشته باشد، حذف فیلتر هر دو محصول را برگرداند و در تسویه گزینهٔ زیبال نمایش داده شود.
- **نتیجه:** روی نسخهٔ پایه، سبد و تسویه فرم عملیاتی نداشتند و حساب فقط پیوند ورود نشان می‌داد. با بازگرداندن بلوک محتوای صفحه، گزینهٔ ادامهٔ خرید، فرم تسویه و فرم ورود ظاهر شدند. فیلتر تا ۱۶۰٬۰۰۰ ریال یک محصول نشان داد؛ حذف فیلتر هر دو محصول را برگرداند و هشدار PHP مربوط به تراشهٔ فیلتر دیگر تکرار نشد. زیبال در فهرست کلاسیک موجود است، ولی برای Checkout بلوکی ثبت نشده و فرم تسویه پیام نبود روش پرداخت را نشان داد. تراکنشی تسویه نشد.
- **شواهد:** بازگرداندن سه قالب به نسخهٔ پایه، سه آزمون قالب را با exit=1 قرمز کرد؛ با نسخهٔ اصلاح‌شده، هر سه با ۷ assertion سبز شدند. PHPUnit کامل: ۲۱۹ آزمون و ۱۷۹۳ assertion؛ پوشش محلی ۹۸٫۳۲٪ با Xdebug؛ هر دو بستهٔ قالب اعتبار ZIP و SHA-256 را پاس کردند.
- **اثر و بازگردانی:** این اصلاح روی قالب و نمایش محتواست و کد درگاه، سیاست ورود و ساختار داده را تغییر نمی‌دهد. در صورت ادغام، بازگردانی با `git revert <squash-commit>` انجام می‌شود. رفع مانع پرداخت به تأیید مالک و سپس آزمون انتهابه‌انتها در staging نیاز دارد.

<!-- coderabbit-ai-generated:v1 -->

<!-- coderabbit-ai-generated-section:v1:6d0aae60afe884e23564eced6eaf4a20b04754c7b830113c5cbf57446aec3b0f -->

## T-039 — پرداخت Checkout بلوکی با سندباکس رسمی زیبال

- **ورودی:** همان فروشگاه محلی T-038؛ PHP 8.5.4، WordPress 7.2، WooCommerce 11.3.1؛ یک محصول مجازی ساختگی به قیمت ۱۵۰٬۰۰۰ ریال؛ پذیرندهٔ آزمایشی زیبال؛ مشتری مهمان ساختگی.
- **اقدام:** آداپتور Checkout از رجیستری ووکامرس، همان نمونهٔ درگاه کلاسیک را ثبت می‌کند و عنوان، توضیح و قابلیت‌های عمومی را برای مرورگر می‌فرستد. پس از ثبت سفارش در Chromium، گزینه‌های موفق، ناموفق و انصراف در سندباکس رسمی اجرا شدند. برگشت تراکنش موفق یک بار دیگر به محیط محلی ارسال شد.
- **انتظار:** درگاه در Checkout دیده شود، مبلغ در مقصد ۱۵۰٬۰۰۰ ریال باشد، موفقیت به تأیید سفارش و ثبت پرداخت منجر شود، ناموفق و انصراف پرداخت ثبت نکنند، و تکرار برگشت وضعیت سفارش پرداخت‌شده را تغییر ندهد.
- **نتیجه:** گزینهٔ زیبال نمایش داده شد و مقصد مبلغ درست را نشان داد. مرورگر پس از پرداخت موفق به تأیید سفارش برگشت و ووکامرس وضعیت `processing` و `paid=yes` گزارش کرد. پرداخت ناموفق و انصراف به تسویه برگشتند و سفارش تلاش مجدد `failed` و `paid=no` ماند. تکرار ترتیبی برگشت HTTP 302 داد و سفارش پرداخت‌شده همان وضعیت را حفظ کرد؛ این آزمون اجرای هم‌زمان نیست. HPOS در محیط محلی فعال بود؛ پس از دو سفارش، دو سفارش همگام‌نشده با حالت سازگاری غیرفعال گزارش شد.
- **شواهد:** PHP lint، PHPCS و PHPStan پاس؛ ۲۲۱ آزمون و ۱۸۱۱ assertion؛ PCOV برابر ۹۵٫۷۱٪ در برابر کف ۹۵٪. جهشِ فعال‌سازی همیشگی، آزمون نگهبان پذیرندهٔ آزمایشی در production را قرمز کرد و بازگردانی آن را سبز کرد. بررسی اسکریپت برای تنظیمات جدید، تنظیمات قدیمی و نبود روش فعال پاس شد.
- **اثر و بازگردانی:** ثبت Checkout بلوکی اضافه شد؛ در تسویهٔ کلاسیک، قرارداد REST زیبال، معیار مبلغ و منطق تأیید تغییری نکرد. برای بازگردانی پس از مرج، `git revert <squash-commit>` را اجرا کنید. آماده‌بودن محیط مقصد، هم‌زمانی برگشت‌ها، هویت، بار، پایش و بازیابی نسخهٔ پشتیبان هنوز به شواهد محیط آزمایشی نیاز دارند.

## T-040 — مرز کنترل‌ها از حد ناچیز ۳:۱ِ WCAG 2.2 SC 1.4.11 پایین‌تر بود

**ورودی:** همان فروشگاه محلی T-039 (`http://127.0.0.1:8901/`)، PHP 8.5.13، WordPress 7.2، WooCommerce 11.3.1؛ شش صفحهٔ خانه، فروشگاه، محصول، سبد خرید، تسویه و حساب کاربری در WebView با viewport ‏`411×690`؛ محاسبه‌گر WCAG دست‌نویس (`wcag-contrast.php`) با نسبت روشناییِ سازگار با سطح‌های مرجع (`#ffffff/#000000 = 21.00`، `#767676 روی سفید = 4.54` PASS، `#777777 روی سفید = 4.48` FAIL).

- **اقدام:** هر ۲۳ کنترلِ ورودی مرئیِ شش صفحه با `getComputedStyle` خوانده شد، ناحیهٔ مؤثرِ پس‌زمینه با عبور از زنجیرهٔ والدین و آمیختن لایه‌های نیمه‌شفاف به‌دست آمد، و رنگِ آمیختهٔ هر حاشیه با نسبت روشنایی در برابر همان پس‌زمینه سنجیده شد. فیلترِ دید در هر دو محور اعمال شد تا کنترل‌های پنهان‌شدهٔ `position: absolute` بیرون از صفحه (مثل `input#billing-address_2` با `left = 20187`) شمرده نشوند. ریشهٔ هر مقدار با `grep` در `wp-content/themes/bamero/style.css` ردیابی شد.
- **انتظار:** بر پایهٔ WCAG 2.2 SC 1.4.11، مرزی که کنترل را در برابر رنگِ مجاورش شناسایی می‌کند باید نسبتِ کنتراست ۳:۱ یا بیشتر داشته باشد؛ متنِ عادی بر پایهٔ SC 1.4.3 باید ۴٫۵:۱ داشته باشد.
- **نتیجه:** متنِ عادیِ هر ۱۰ جفتِ رنگیِ واقعیِ رندرشده پاس شد (کمترین مقدار ۴٫۷۷:۱ برای سفید روی `accent`)؛ سه گرهٔ ناتوانِ `axe-core` همگی پاس شدند (قیمتِ ریال خانه ۱۱٫۹۵، محصول ۱۶٫۵۶، پاراگراف ستون ۱۱٫۹۵). در بخشِ غیرمتنی، ۴ مرز از ۱۳ مرزِ مرئی زیرِ ۳:۱ بودند: `wp-block-search__inside-wrapper`، `select.orderby` و `input#quantity` همگی با `rgba(20, 58, 82, 0.2)` روی سفید = **۱٫۴۵:۱**، و `wp-element-button` با `rgba(255, 255, 255, 0.18)` روی `#143a52` = **۱٫۷۲:۱**. دو مورد اول از `style.css:222` و توکنِ `--bamero-border-strong` در `style.css:359` می‌آیند؛ مورد چهارم از `style.css:107` است. پس از اصلاح، هر سه مرزِ `rgba(20, 58, 82, 0.55)` روی سفید = **۳٫۲۱:۱** شدند و در مرورگر تأیید شدند. `input#billing-address_2` با `left = 20187` خارج از صفحه بود و شمرده نشد.
- **شواهد:** تستِ سرخ `test_control_borders_meet_wcag_non_text_contrast` با `1.444511418733734` در برابر `3.0` شکست خورد؛ پس از اصلاح، `OK (1 test, 10 assertions)`. گیت‌های نهایی: PHPStan L6 `EXIT=0` بدون خطا؛ PHPStan L7 `EXIT=1` با **۳۰ خطا فقط در `tests/Unit/DocsIntegrityTest.php`** (دست‌نخورده)؛ PHPCS `EXIT=0` بدون نقض؛ unit `EXIT=0` با `OK (227 tests, 1858 assertions)`؛ integration `EXIT=0` با `OK (10 tests, 66 assertions)`. تکرارپذیری: ۳ اجرایِ متوالی، ۳ seedِ تصادفی (`42`, `99`, `7`) و ۵ اجرای هدفمندِ دو تستِ جدید — همگی `EXIT=0` با شمارِ یکسان. راستی‌آزمایی در مرورگر: `#7e93a0` با نسبت `3.21` روی `wp-block-search__inside-wrapper`، `select.orderby` و `input#quantity`.
- **اثر و بازگردانی:** دو فایل تغییر کرد — `wp-content/themes/bamero/style.css` (توکنِ `--bamero-border-strong` از `0.2` به `0.55`، و مرزِ جستجو از `0.2` به `0.55`، هر دو با توضیحِ استدلالِ SC 1.4.11) و `tests/Unit/ThemeDesignSystemTest.php` (دو تستِ نگبانِ جدید و دو روشِ کمکیِ `parse_colour()` / `composite()`). هیچ تغییری در معماری، پرداخت، احراز هویت یا WooCommerce داده نشد. `--bamero-border` (گروه‌بندیِ تزئینی) عمداً دست‌نخورده ماند چون SC 1.4.11 آن را پوشش نمی‌دهد. برای بازگردانی: `git checkout -- wp-content/themes/bamero/style.css tests/Unit/ThemeDesignSystemTest.php` یا پس از مرج، `git revert <squash-commit>`. حاشیهٔ تزئینیِ `wp-element-button` (۱٫۷۲:۱) باقی‌مانده است و با استدلالِ زیر مجاز شمرده شد؛ اگر پالتِ `primary` تغییر کند این استدلال باطل می‌شود و تستِ نگبانِ `test_header_cta_fill_identifies_the_control_without_its_border` آن را قرمز می‌کند.

**استدلال دربارهٔ حاشیهٔ باقی‌ماندهٔ `wp-element-button` (۱٫۷۲:۱):** SC 1.4.11 فقط «اطلاعاتِ بصریِ لازم برای شناساییِ یک کنترل» را می‌خواهد، نه هر خطِ تزئینی را. این دکمه با پرِ `primary` روی سربرگِ تقریباً سفید = **۱۱٫۹۵:۱**، به‌علاوهٔ شعاعِ کپسولی و سایه‌اش شناسایی می‌شود؛ حاشیهٔ `rgba(255, 255, 255, 0.18)` یک هایلایتِ درونیِ تزئینی است و برای شناسایی لازم نیست. این شماره با تستِ نگبان پین شده است تا تغییرِ بعدیِ پالت بی‌سروصدا این استدلال را باطل نکند.

**نکتهٔ ثبت‌شده (بدونِ حکمِ WCAG):** `span.bamero-brand-kicker` با `rgba(26, 31, 38, 0.7)` روی سفید = ۶٫۱۱:۱ پاس می‌شود، اما فونتش **۹٫۲px** است — کوچک‌تر از presetِ `small` برابر ۱۴px. کوچک‌ترین فونت‌های دیگر ۱۰٫۴px و ۱۱٫۳px‌اند. این مقدارِ اندازه‌گیری‌شده است، حکمِ نقض نیست.

## T-041 — ابزارهای ممیزی رنگِ T-040 به مخزن منتقل شدند تا قابلِ اجرایِ مجدد باشند

**ورودی:** شاخهٔ `fix/uiux-wcag22-quality` روی پایهٔ `ed5c34b`؛ نسخهٔ خط‌فرمانِ `wcag-contrast.php` که در `/usr/tmp/opencode` نشسته بود و مسیرِ `theme.json` را به‌صورتِ مطلقِ نوشته‌شده روی ماشینِ مؤلف در خود داشت؛ **اسکریپتِ مرورگرِ T-040 که هرگز فایل نبود** — همان پروبِ درون‌خطیِ ابزارِ مکالمه، بدونِ راننده و بدونِ رکوردِ اجرا؛ PHP 8.5.13، Node v26.13.1 (دارای `WebSocket` سراسری). **پیش‌نیازِ محیطیِ یافت‌نشده:** هیچ مرورگری در این ماشین نیست — نه بندرتِ CDP روی `9222`، نه `chrome`/`chromium`/`firefox`، نه `playwright`؛ فقط `websocket` پایتون. بنابراین نیمی از این ابزار باید **بدونِ مرورگر هم صادقانه شکست بخورد**.

- **اقدام:** `bin/wcag-contrast.php` (بدونِ وابستگی، `namespace Bamero\Tools`، نگهبانِ `PHP_SAPI === 'cli'`، مسیرِ پالت از `dirname( __DIR__ )` مشتق می‌شود) ساخته شد و در برابرِ جفت‌هایِ مرجعِ WCAG آزموده شد. اسکریپتِ مرورگر به سه فایلِ `tests/wcag/` تقسیم شد: `probe.js` (پروبِ اندازه‌گیری، **خودکفا** تا `Function.prototype.toString()` چیزی از ماژولِ راننده حمل نکند)، `browser-audit.mjs` (رانندهٔ CDP با `node:` builtins و **صفر** `npm install`) و `pages.t040.json` (شش صفحهٔ T-040). راننده برایِ هر صفحه جداگانه ثبت می‌کند که **بارگذاری شده** و **اندازه‌گیری شده** است؛ صفحهٔ ناندازه‌گیری‌شده هرگز `PASS` نمی‌شود و اجرا را به `EXIT=2` می‌اندازد. دو فایلِ تستِ نگبانِ `tests/Unit/WcagContrastToolTest.php` (۱۶ تست / ۵۵ assertion) و `tests/Unit/WcagBrowserProbeTest.php` (۵ تست / ۶۰ assertion) اضافه شد؛ `DocsIntegrityTest.php` و T-037 دست‌نخورده ماندند.
- **انتظار:** (۱) خروجیِ ابزارِ ۱ با اعدادِ ثبت‌شدهٔ T-040 یکسان باشد و `exit` غیرصفر بدهد چون یک جفت واقعاً زیرِ حد است؛ (۲) ابزارِ ۲ بدونِ مرورگر `exit=2` بدهد و **هیچ** ادعایِ پاس نکند؛ (۳) پروبِ اصلاح‌شده همان `16.56` محصولِ T-040 را بازتولید کند و نسخهٔ خراب‌شده قرمز شود؛ (۴) خروجی از **Clone تازه** هم یکسان باشد و هیچ فایلِ خارج از مخزن خوانده نشود؛ (۵) گیت‌ها سبز بمانند.
- **نتیجه:** هر پنج مورد برآورده شد. ابزارِ ۱ در پالتِ `theme.json`: **`EXIT=1` با ۱۵ PASS و ۱ FAIL** — `accent text on surface` برابرِ `4.23` (همان یافتهٔ T-040) — و جفت‌هایِ مرجع `#ffffff/#000000 = 21.00`، `#767676` روی سفید `4.54` PASS، `#777777` روی سفید `4.48` FAIL. ابزارِ ۲ بدونِ مرورگر: **`EXIT=2`** با پیامِ `No pass is claimed: zero pages were measured.` و **شمارِ ادعایِ پاس = ۰**؛ `--help` → `0`، نبودِ `--base-url` → `2`، فایلِ صفحهٔ ناموجود → `2`، آرگومانِ ناشناخته → `2`. پروب در DOMِ حداقلی `EXIT=0` و `ratio = 16.56` برایِ `#1a1f26` روی سفید (همان عددِ صفحهٔ محصولِ T-040)؛ با حذفِ چهار ثابتِ داخلی (بازگردانِ دقیقِ نقصِ اولیه) نسخهٔ خراب `EXIT=1` با `ReferenceError: LARGE_SIZE_PX is not defined`.
- **شواهد:** `php -l bin/wcag-contrast.php` → `No syntax errors`؛ `php bin/wcag-contrast.php` → `EXIT=1` (۱۵/۱)؛ `node --check tests/wcag/browser-audit.mjs` → `EXIT=0`؛ `node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901` → `EXIT=2` و `PASS-claim count: 0`. **Clone تازه:** `git worktree add --detach <tmp> ed5c34b` + فقط شش فایلِ بالا + `vendor` symlink (اعلام‌شده، چون `composer install` آفلاین تکرارپذیر نیست) → خروجیِ ابزارِ ۱ **بایت‌به‌بایت یکسان** با مخزنِ اصلی (`diff` خالی)، `--filter Wcag` → `EXIT=0` با `OK (22 tests, 125 assertions)`، ابزارِ ۲ → `EXIT=2` بدونِ پاس. **کنترل منفیِ assertion:** همان دو بررسیِ منبع روی ابزارِ قدیمی `RED` شد (`derivation present: NO` و `machine abs path: FOUND`) و روی ابزارِ جدید `GREEN` — یعنی گارد برایِ همان نقصِ اصلی دندان دارد. **وابستگی:** `grep` روی هر شش فایل هیچ اشاره‌ای به `/usr/tmp` یا مسیرِ مطلقِ ماشین نداد (تنها مورد، خودِ assertionِ رد کردنِ آن است)؛ `package.json` وجود ندارد و `composer.json` تغییری نکرده. گیت‌های نهایی: unit `EXIT=0` با `OK (248 tests, 1976 assertions)`؛ integration `EXIT=0` با `OK (10 tests, 66 assertions)`؛ PHPCS `EXIT=0` بدونِ خطا و بدونِ Warning؛ PHPStan L6 `EXIT=0` با `No errors`؛ `composer audit` → `EXIT=0` با `No security vulnerability advisories found.` (L7 همچنان فقط ۳۰ خطایِ `DocsIntegrityTest.php`، دست‌نخورده).
- **سه نقصِ پیدا‌و‌رفع‌شده در همین انتقال (هر سه با کنترل منفی اثبات شد):** (۱) پروب به `AA_NORMAL_TEXT` / `AA_LARGE_TEXT` / `LARGE_SIZE_PX` / `LARGE_BOLD_PX` اشاره می‌کرد که **در ماژولِ راننده** تعریف شده بودند؛ چون `toString()` فقط منبعِ خودِ تابع را حمل می‌کند، پروب در هر صفحه با `ReferenceError` می‌مرد و ابزار هرگز چیزی را نمی‌سنجید — یعنی دقیقاً همان «پاسِ دروغین» که این فایل وجودش را رد می‌کند. ثابتها به درونِ پروب منتقل شد و تستِ `test_the_guard_has_teeth_by_breaking_the_probe_on_purpose` با کپیِ عمدتاً خراب‌شده قرمز بودنِ گارد را اثبات می‌کند. (۲) assertionِ `assertStringNotContainsString( '/usr/tmp/', $path )` به **موقعیتِ checkout** گره خورده بود و یک cloneِ مشروعِ زیرِ `/usr/tmp` را قرمز می‌کرد؛ با `realpath`-گیریِ محتوایِ داخلِ مخزن + دو بررسیِ منبعِ مستقلِ مکان (اشتقالِ `dirname( __DIR__ )` و ممنوعیتِ مسیرِ مطلقِ ماشین) جایگزین شد. (۳) آرگومانِ بدونِ گیومهٔ `#ffffff` در `exec` کامنتِ پوسته می‌شد، ابزار **بدونِ آرگومان** اجرا می‌شد و به‌جایِ جفتِ موردِ انتظار، پالتِ `EXIT=1` برمی‌گرداند؛ با `escapeshellarg` اصلاح شد. یک خطایِ نحویِ `tool''s` (نقلِ قولِ درونِ رشتهٔ تک‌گیومه‌ای) نیز پیش از هر اجرایی با `php -l` گرفته شد.
- **اثر و بازگردانی:** شش فایلِ **جدید** اضافه شد (`bin/wcag-contrast.php`، `tests/wcag/probe.js`، `tests/wcag/browser-audit.mjs`، `tests/wcag/pages.t040.json`، `tests/Unit/WcagContrastToolTest.php`، `tests/Unit/WcagBrowserProbeTest.php`) به‌علاوهٔ سه سند (`docs/TEST-EVIDENCE.md` همین بخش، `docs/RUNBOOK.md` §8.1، `docs/RELEASE-GATES.md` اشاره‌گر). **هیچ** فایلِ تولیدی، پرداخت، احراز هویت یا WooCommerce تغییر نکرد؛ `phpcs.xml.dist` / `phpunit.xml.dist` / `phpstan.neon` در این تغییر دست‌نخورده ماندند. فایلِ `audit_shot.py` **عمداً منتقل نشد** چون توکنِ زندهٔ CDP (`e9135c…`) در آن است — انتقالش نقضِ «بدونِ دادهٔ محرمانه» بود. برایِ بازگردانی: `git rm --cached` نمی‌خواهد؛ `rm -rf bin/wcag-contrast.php tests/wcag tests/Unit/WcagContrastToolTest.php tests/Unit/WcagBrowserProbeTest.php` و بازگردانِ سه سند با `git checkout -- docs/`، یا پس از مرج `git revert <squash-commit>`.

**فرمانِ دقیقِ اجرای مجدد (از ریشهٔ مخزن):**

```sh
# ابزار ۱ — محاسبه‌گر کنتراست (بدونِ پیش‌نیاز جز PHP)
php bin/wcag-contrast.php                                  # پالت theme.json → انتظار EXIT=1 با «accent text on surface»
php bin/wcag-contrast.php '#ffffff' '#000000'              # → EXIT=0 و 21.00
php bin/wcag-contrast.php '#777777' '#ffffff'              # → EXIT=1 و FAIL
php bin/wcag-contrast.php --json - <<< '[{"fg":"#ffffff","bg":"#000000","label":"x"}]'

# ابزار ۲ — ممیزی شش صفحه (نیازمند Node ≥22 و یک Chromium، یا --cdp)
node tests/wcag/browser-audit.mjs --help                    # → EXIT=0
node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901   # بدون مرورگر → EXIT=2، بدون هیچ پاسی
node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901 --json
node tests/wcag/browser-audit.mjs --base-url=http://127.0.0.1:8901 \
     --pages=tests/wcag/pages.t040.json --cdp=ws://127.0.0.1:9222/devtools/browser/<id>

# تست‌های نگبان (پیش‌نیاز: node روی PATH، وگرنه شکست صریح نه skip)
php vendor/bin/phpunit --filter WcagContrastToolTest
php vendor/bin/phpunit --filter WcagBrowserProbeTest

# گیت‌ها
php vendor/bin/phpunit --testsuite unit --colors=never
php vendor/bin/phpunit --testsuite integration --colors=never
php vendor/bin/phpcs --standard=phpcs.xml.dist --report=summary
php vendor/bin/phpstan analyse --no-progress --memory-limit=1G
php /data/user/0/ai.antigem/files/home/.local/bin/composer audit --no-interaction
```

**نکتهٔ محیطی (UNKNOWN برای این ماشین):** `UNKNOWN: مرورگری برای مسیر مثبت ابزار ۲ در این محیط نصب نیست` — بنابراین اجرایِ «همهٔ صفحات اندازه‌گیری شد و نقضی نیست» (`EXIT=0`) این‌جا قابلِ تولید نیست و هیچ ادعایِ پاسی ثبت نشده است. پیش‌نیازِ راه‌اندازی: یک Chromium از طریقِ `CHROME_PATH`، یا یک مرورگرِ در حالِ اجرا با `--cdp`، کنارِ همان instance وردپرسیِ `http://127.0.0.1:8901/`. شناسهٔ صفحه‌ها در `tests/wcag/pages.t040.json` وابسته به سایت است و با `wp post list --post_type=page --fields=ID,post_name` رویِ همان instance بازاستخراج می‌شود.

## منابع معتبر (برای تصمیم‌های API/امنیت)

<!-- /coderabbit-ai-generated:v1 -->

<!-- /coderabbit-ai-generated:v1 -->


1. **منبعِ رسمیِ تأییدشده برای شکلِ پاسخِ زیبال:** افزونهٔ رسمیِ خودِ زیبال در WordPress.org — slug `zibal-payment-gateway-for-woocommerce` نسخهٔ `2.1`، نویسندهٔ `zibal` با `Author URI: https://zibal.ir`، از `download_link` با `sha256 = 6dce86abfaabf7dc3c3293493ad6974deb201a566f765f85ee9687f9d0d59e2a` (دو دانلودِ مستقل، یک هش). نقل‌قول‌ها با شمارهٔ خط در `docs/ZIBAL-RESEARCH.md` است. مستنداتِ متنیِ خودِ زیبال در همان تاریخ در دسترس نبود (`docs.zibal.ir` resolve نمی‌شود، `help.zibal.ir` خطای 504، وب‌آرشیو 429 — جدولِ نتایجِ منفی در همان سند). پیش از این، قراردادِ verify/callback با `abbasudo/laravel-zibal` (یک پکیجِ غیررسمی) سه‌سو‌گیری می‌شد؛ از این پس برای **شکلِ پاسخِ verify و callback** به آن تکیه نمی‌شود، چون `AGENTS.md` §1 منبعِ غیررسمی را برای تصمیمِ امنیتی/API مجاز نمی‌داند. **تراکنش‌های واقعی T-001..T-003** همچنان مبنای رفتارِ ثبت‌شدهٔ این مخزن‌اند.
2. AGENTS.md v2.1.0 §2/§4 — معماری قفل‌شده و قواعد result/status.
3. SECURITY.md — قواعد امنیتی الزامی.

## T-042 — استقرار موقت و آزمون مرورگریِ UX قیمت واحد و پوشش (2026-12-17)

**Input:** شاخهٔ `feat/ux-unit-price-coverage`، Commit استقراری `9ac25ada5e1f7fde8f2ee6a1b1c86fa3c6b47734`؛ WordPress 7.2، WooCommerce 11.3.2، PHP-FPM 8.4.28 روی محیط آزمایشی موقتِ مورد تأیید مالک. کاتالوگ موجود: ۱۲ محصول متغیر منتشرشده، هیچ‌کدام دارای مجموعهٔ معتبر دادهٔ بسته/واحد/پوشش/منبع نبودند؛ variationهای فعلی نیز attribute قابل انتخاب نداشتند.

**Action:** نسخهٔ دقیق Commit بالا با آرشیو Git روی محیط آزمایشی مستقر و PHP-FPM reload شد. صفحات Home، Shop، محصول، Cart و Checkout از مرورگر واقعی بار شدند. برای آزمون رفتار فروشگاه یک محصول آزمایشی مخفی و دو variation فقط با WooCommerce CRUD ساخته شد؛ منبع پوشش صریحاً «Synthetic QA fixture only; not manufacturer data» بود. در viewport موبایل 411 CSS px قیمت واحد، ورودی پوشش، source note و variationها مشاهده شد؛ variation دوم انتخاب شد؛ ورودی پوشش 12.5 ثبت شد؛ ورودی صفر نیز برای اعتبارسنجی بررسی شد. سپس fixture از سبد نشست حذف و با WooCommerce CRUD به‌همراه variationهایش پاک شد. هیچ محصول واقعی، سفارش، پرداخت یا دادهٔ تجاری تغییری نکرد.

**Expected:** قیمت مؤثرِ variation تخفیف‌خورده در قیمت واحد به‌کار رود؛ پوشش 12.5 m² با 5 m²/L و بستهٔ 500 ml برابر 2.5 L و 5 بسته شود؛ ورودی نامعتبر خروجی ندهد؛ پس از پاک‌سازی، سبد و fixture خالی/حذف‌شده باشند.

**Actual:** صفحهٔ fixture قیمت آغازین `۸۰٬۰۰۰ ریال` و بازهٔ قیمت واحد فارسی `۱۶۰٬۰۰۰ تا ۳۰۰٬۰۰۰ به ازای هر لیتر` را نشان داد. انتخاب variation دوم (ID در محیط ثبت شده، در این گزارش حذف شده) مبلغ فروش `۱۵۰٬۰۰۰` از قیمت عادی `۲۰۰٬۰۰۰` را در قیمت واحد `۳۰۰٬۰۰۰ به ازای هر لیتر` منعکس کرد. محاسبهٔ زنده `12.5` نتیجهٔ `۲٫۵ لیتر (۵ بسته)` داد؛ صفر نامعتبر شد و پاک‌کردن ورودی نتیجه را خالی کرد. CSS در 411 CSS px و 1280 px بدون overflow افقی بود. Store API پس از حذف آیتم پاسخ `items: []` داد؛ پس از پاک‌سازی، محصول والد و هر دو variation غایب بودند. صفحات عمومی پاسخ HTTP 200 دادند؛ Checkout با سبد خالی به Cart هدایت شد (مورد انتظار). قابلیت‌های قیمت/پوشش برای تمام محصولات واقعی همچنان به‌علت نبود دادهٔ کاتالوگ غیرفعال‌اند.

**Evidence / commands:** `composer check` → exit 0 (PHP lint، PHPCS، PHPStan Level 6: `No errors` با هشدار محیطیِ نبود extension اختیاری glibc، PHPUnit: `289 tests, 2243 assertions`)؛ `node --test tests/js/bamero-commerce-ux.test.mjs` → exit 0، 4/4؛ `git diff --check` → exit 0. سرور: بررسی runtime وجود `Bamero\\Commerce\\StorefrontIntegration` و hookهای قیمت/پوشش/admin را تأیید کرد؛ HTTP probes برای Home/Shop/PDP/Cart/Checkout/JS/CSS انجام شد. مرورگر: نتیجهٔ Store API برای variation تخفیف‌خورده و پاک‌شدن سبد ثبت شد. جزئیات پیکربندی و اسرار دسترسی عمداً ثبت نشده‌اند.

**Limitations / status:** این آزمون PASS فقط برای زنجیرهٔ قیمت/Variation/محاسبه روی fixture مصنوعی و پاک‌سازی آن است. دادهٔ معتبر کاتالوگ واقعی وجود ندارد، پس قابلیت مشتری‌محور در کاتالوگ فعلی **BLOCKED BY DATA** است. آزمون عرض 320 CSS px، بررسی دیداری با screenshot معتبر، کلیک قابل‌اعتماد روی منوی موبایل، mini-cart و دکمهٔ افزودن به سبد، و ثبت سفارش/پرداخت انجام نشدند؛ این موارد **UNKNOWN** هستند. هیچ سفارش یا پرداختی ساخته نشد. سرور محیط ۲۴ساعتهٔ آزمایش است و مجوزی برای Merge، Push یا Deploy تولید ایجاد نمی‌کند.

**Recovery:** استقرار با آرشیوهای پیش از استقرارِ نگه‌داشته‌شده در `/var/backups/bamero-ux-4a1efd7/` قابل بازگشت است؛ قبل از بازگردانی هر نسخه باید محتوای فعلی و داده‌های تازهٔ مشتری بررسی شوند. fixture و variationهای آن حذف شده‌اند. نشست آزمایش نیز خالی تأیید شد.

## T-043 — آزمون تعاملی مرورگریِ فروشگاه، سبد، Checkout و Reflow 320px (2026-12-17)

**ورودی:** شاخهٔ `feat/ux-unit-price-coverage`؛ Commit اجرا‌شده روی محیط آزمایشی موقت ۲۴ساعتهٔ مورد تأیید مالک `9ac25ada5e1f7fde8f2ee6a1b1c86fa3c6b47734` است و Commit `0c84267` تنها اسناد را تغییر می‌دهد (تفاوت `9ac25ad..0c84267` فقط سه فایل مستندات است). WordPress 7.2، WooCommerce 11.3.2، PHP-FPM 8.4.28. کاتالوگ واقعی همچنان هیچ محصولی با مجموعهٔ معتبر دادهٔ بسته/واحد/پوشش/منبع ندارد. برای آزمون، یک محصول variable مصنوعی و مخفی با SKU `BAMERO-QA-UX-20261217`، بستهٔ `500 ml`، پوشش `5 m²/L` و منبع صریح `Synthetic QA fixture only; not manufacturer data.` و دو variation با نام‌های `Option A` (عادی `100000`، فروش `80000`) و `Option B` (عادی `200000`، فروش `150000`) فقط با WooCommerce CRUD ساخته شد. مرورگر واقعی AntiGem WebView در viewport `411×690` و آزمون reflow در iframe هم‌مبدأ `320×690` اجرا شد. هیچ سفارش یا پرداختی مجاز نبود.

- **اقدام:** منوی موبایل، mini-cart drawer، overlay فیلتر محصول، فیلتر موجودی و جستجوی تایپ‌شده با Enter در viewport موبایل باز/بسته شدند. مسیرهای `/selection-guide/`، `/about-bamero/`، `/my-account/`، `/cart/`، `/product-category/paint-coating/` و `/shop/` بار شدند. صفحهٔ fixture باز شد، variation «Option B» انتخاب شد و سپس روی دکمهٔ واقعی «افزودن به سبد خرید» کلیک شد. پاسخ Store API و mini-cart بررسی شد؛ drawer باز شد و تعداد از ۱ به ۲ رسید؛ صفحهٔ Cart باز شد؛ لینک «Proceed to Checkout» به Checkout باز شد (بدون ارسال فرم یا ثبت سفارش)؛ سپس آیتم از همان دکمهٔ حذف در Cart حذف شد. در پایان، ۱۰ مسیر در iframe هم‌مبدأ با عرض `320px` بار شدند و `scrollWidth`/عناصر سرریز اندازه‌گیری شد. fixture والد و هر دو variation با WooCommerce CRUD (`delete(true)`) حذف و غیبت آن‌ها، خالی‌بودن سبد و صفر بودن سفارش‌ها بررسی شد. برای کنترل‌های داخل drawer و دکمهٔ حذف، پس از اینکه کلیک ابزار روی ref در WebView مجازی درخواست شبکه‌ای ایجاد نکرد، همان دکمهٔ DOM با `element.click()` اجرا شد و پاسخ Store API ثبت شد.
- **انتظار:** منو، drawer، فیلترها و جستجو کار کنند؛ قیمت واحد، قیمت مؤثر variation تخفیف‌خورده را نشان دهد؛ افزودن به سبد با کلیک واقعی، سبد و mini-cart را به‌روز کند؛ افزایش تعداد و حذف، Store API را به‌روز کنند؛ Checkout بدون ساخت سفارش بار شود؛ در عرض `320px` هیچ مسیر سرریز افقی نداشته باشد؛ پس از پاک‌سازی، fixture و variationها و آیتم سبد و سفارش‌ها نباشند.
- **نتیجه:** منوی موبایل (`dialog "فهرست"`) باز و بسته شد؛ drawer سبد باز و بسته شد؛ overlay فیلتر باز شد و فیلتر موجودی URL و نتایج را حفظ کرد؛ جستجوی تایپ‌شده «چسب بتن» با Enter به `?s=چسب+بتن&post_type=product` رفت. صفحهٔ محصول بازهٔ `۱۶۰٬۰۰۰ تا ۳۰۰٬۰۰۰ به ازای هر لیتر` و پس از انتخاب «Option B» قیمت فعلی `۱۵۰٬۰۰۰` در برابر قیمت عادی `۲۰۰٬۰۰۰` و قیمت واحد `(۳۰۰٬۰۰۰ به ازای هر لیتر)` را نشان داد. کلیک واقعی روی «افزودن به سبد خرید» یک آیتم با variation «QA Finish: Option B» و تعداد ۱ را به Store API افزود؛ mini-cart «۱» و مجموع `150,000 ریال` را نشان داد. با کلیک روی افزایش تعداد، Store API تعداد ۲ و مجموع mini-cart `300,000 ریال` شد؛ صفحهٔ Cart آیتم با تعداد ۲ و مجموع `300,000 ریال` را نشان داد. صفحهٔ Checkout با همان آیتم بار شد و پیام «There are no payment methods available. Please contact us for help placing your order.» را نمایش داد؛ سفارشی ساخته نشد (`orders_count=0`). حذف آیتم، Store API را به `items_count: 0, items: []` رساند و Cart پیام «سبد خرید شما خالی است» را نشان داد. در آزمون `320px` هر ۱۰ مسیر `innerWidth=320`، `scrollWidth=320` و `overCount=0` داشتند (Checkout با سبد خالی طبق انتظار به Cart هدایت شد). پاک‌سازی: حذف هر دو variation و والد با `delete(true)` پاسخ `yes` داد؛ پس از آن `wc_get_product` برای هر سه `no`، جستجوی SKU `0`، جستجوی fixture خالی، `orders_count=0` و Store API سبد `items_count: 0` بود. دادهٔ معتبر کاتالوگ واقعی همچنان وجود ندارد؛ بنابراین نمایش قیمت واحد/پوشش برای محصولات واقعی **BLOCKED BY DATA** است.
- **شواهد:** خروجی Store API برای سبد یک‌آیتمی: `{"count":1,"items":[{"id":134,"quantity":1,"name":"QA UX fixture 20261217 (not for sale)","variation":[{"attribute":"QA Finish","value":"Option B"}]}]}`؛ پس از افزایش تعداد: `{"count":2,"items":[{"id":134,"quantity":2,"price":"150000"}]}`؛ پس از حذف: `{"count":0,"items":[]}`. خروجی پاک‌سازی سرور: `before_parent=132 ... before_children=133,134`، `deleted_variation=133 ok=yes`، `deleted_variation=134 ok=yes`، `deleted_parent=132 ok=yes`، `after_parent_exists=no`، `after_variation_133_exists=no`، `after_variation_134_exists=no`، `after_sku_lookup=0`، `after_search_ids=`، `orders_count=0`. لاگ سرور درخواست `POST /product/...` (HTTP 200) و `POST /wp-json/wc/store/v1/batch` (HTTP 207) را برای عملیات سبد ثبت کرد. در iframe 320px، ده مسیر شامل Home، Shop، محصول fixture، Cart، Checkout (ریدایرکت به Cart)، My Account، Selection Guide، About، دستهٔ Paint & Coating و جستجوی «چسب بتن» همگی `scrollWidth=320` و بدون سرریز بودند.
- **محدودیت‌ها و وضعیت:** این PASS فقط برای viewport موبایل `411×690` و اندازه‌گیری reflow در iframe `320×690` روی fixture مصنوعی است. گرفتن screenshot دیداری در WebView مجازی تصویر سفید برگرداند و ساعت انیمیشن CSS در آن جلو نرفت؛ بنابراین بازبینی دیداری پیکسلی، تعامل لمسی روی دستگاه فیزیکی واقعی و آزمون عرض 320px روی دستگاه واقعی **UNKNOWN** هستند. کلیک ابزار روی کنترل‌های داخل drawer و دکمهٔ حذف در WebView مجازی درخواست شبکه‌ای ایجاد نکرد و همان کنترل‌ها با `element.click()` در DOM تأیید شدند؛ علت دقیق این محدودیت ابزار/WebView تشخیص قطعی نشد. Checkout بدون روش پرداخت و بدون ثبت سفارش آزمون شد؛ پرداخت واقعی و ثبت سفارش **UNKNOWN** و عمداً انجام نشدند. کاتالوگ واقعی بدون دادهٔ معتبر **BLOCKED BY DATA** است. سرور آزمایشی ۲۴ساعته هنوز کد `9ac25ad` را اجرا می‌کند؛ این آزمون مجوز استقرار تولید نیست و تصمیم استقرار تولید بر عهدهٔ مالک است.
- **بازگردانی:** fixture و variationهای آن حذف شدند و سبد آزمایشی خالی است؛ هیچ سفارش، پرداخت یا دادهٔ کاتالوگ واقعی تغییر نکرد. آرشیوهای پیش از استقرار در `/var/backups/bamero-ux-4a1efd7/` دست‌نخورده‌اند؛ در صورت نیاز به بازگردانی نسخهٔ قبلی، ابتدا داده‌های تازهٔ مشتری/سفارش بررسی و سپس آرشیو مناسب بازگردانده شود.

## T-044 — رفع یافته‌های مرور مستقل، گیت‌های نهایی و تأیید آمادگی ادغام (2026-12-17)

**Input:** شاخهٔ `feat/ux-unit-price-coverage` روی PR #83، پایهٔ `origin/main` در `1a8f971`، Commitهای بازبینی‌شده `ee6e319` و `40ef743`، و head دقیق CI یعنی `40ef743052debdea457043c8c697e4ccf9ee7a31`. دو مرور خواندنیِ مستقل (بازبین امنیتی و بازبین کد) روی همین دامنه اجرا شد؛ هر دو ابزار بازبینی مستقل هوش مصنوعی‌اند، نه تأیید انسانیِ استقرار تولید.

**Action:** یافته‌های مرور قبلی اعمال شد: `SECURITY.md` فهرست کامل فایل‌های چاپ‌کنندهٔ HTML (از جمله `wp-content/themes/bamero/functions.php` و هر سه فایل الگو) را نام می‌برد و گارد `DocsIntegrityTest` اکنون مسیر فایل را الزام می‌کند؛ کلاس بدون‌استفادهٔ `CoverageCalculator` و require و تست‌هایش حذف شد؛ برچسب واحد قیمت متغیر از `base_unit` محاسبه‌شده (با trim) گرفته می‌شود؛ متای غیراسکالر بدون fatal به رشتهٔ خالی تبدیل می‌شود؛ ذخیرهٔ فیلدهای ادمین فقط کلیدهای موجود در `$_POST` را به‌روز می‌کند؛ ورودی اعشاری غیرخام پیش از `wc_format_decimal` رد می‌شود و stubهای `wc_clean`/`wc_format_decimal` به API ووکامرس نزدیک شدند؛ برچسب و توضیح پوشش‌دهی صریحاً «متر مربع به ازای هر لیتر یا کیلوگرم» شد؛ تست‌های دسترسی per-post، منبع/واحد غیراسکالر، فرار از attribute و ورودی نامعتبر/مخرب JS اضافه شدند؛ job هفتم CI با نام `JavaScript storefront UX tests (node --test)` و گارد `DocsIntegrityTest` برای آن اضافه شد و `CONTRIBUTING.md`/`docs/RUNBOOK.md` به هفت job به‌روز شدند. سپس هر دو بازبین نسخهٔ `40ef743` را بازبینی کردند.

**Expected:** همهٔ یافته‌های قبلی بسته یا صریحاً غیرمسدودکننده اعلام شوند؛ `composer check`، تست JS و `git diff --check` محلی exit 0 بدهند؛ هر هفت job CI روی head دقیق سبز و کف پوشش پاس شوند؛ هیچ blocker امنیتی/استاندارد/مشخصات باقی نماند.

**Actual:** گیت‌های محلی روی `40ef743`: `php /data/user/0/ai.antigem/files/home/.local/bin/composer check` → exit 0 با PHP lint بدون خطا، PHPCS روی 66 فایل بدون خطا/Warning، PHPStan Level 6 `[OK] No errors` (فقط هشدار محیطی glibc turbo-ext) و PHPUnit `OK (296 tests, 2289 assertions)`؛ `node --test tests/js/bamero-commerce-ux.test.mjs` → exit 0 با 5/5؛ `git diff --check` → exit 0. CI run `50144633265` روی `40ef743052debdea457043c8c697e4ccf9ee7a31` با هر هفت job موفق: PHP syntax، PHP_CodeSniffer، PHPStan L6، PHPUnit+coverage با `Confirmed: OK (296 tests, 2289 assertions)` و `Coverage: 96.15% (925/962), floor 95.00% - passed.`، JavaScript storefront UX tests، Zibal sandbox smoke و Composer dependency audit. بازبینی امنیتی: **APPROVE WITH NOTES**، بدون یافتهٔ امنیتی بازِ مسدودکننده؛ بازبینی کد: Standards **PASS**، Spec **PASS**، **APPROVE WITH MINOR NOTES**. یادداشت‌های باقی‌ماندهٔ غیرمسدودکننده: حذف واژهٔ «ریال» از برچسب قیمت واحد (نیازمند تأیید قصد مالک)، شناسه‌های DOM تک‌نمونه‌ای، رشته‌های فارسی ثابت، تغییرات پالت CSS همراه کامیت‌های قبلی، نبود تست harness یکپارچه برای قرارداد nonce ووکامرس (بازبین آن را مستقیماً در سورس WooCommerce 11.3.2 تأیید کرد)، و اینکه job هفتم هنوز در branch protection الزامی نشده است. تأییدهای بازبینان، تأیید انسانیِ استقرار تولید نیست؛ تولید مستقر نشد و هیچ سفارش/پرداختی ساخته نشد.

**Evidence / commands:** `php /data/user/0/ai.antigem/files/home/.local/bin/composer check` → exit 0، `PHPUnit OK (296 tests, 2289 assertions)`؛ `node --test tests/js/bamero-commerce-ux.test.mjs` → exit 0، 5/5؛ `git diff --check` → exit 0؛ CI run `50144633265` (head `40ef743`) → هر 7 job success، coverage `96.15% (925/962)` ≥ `95.00%`. جزئیات تغییرات در `git diff 11bf233..40ef743` و PR #83 ثبت شده است.

**محدودیت‌ها و وضعیت:** شواهد مرورگری T-042/T-043 روی Commit مستقر `9ac25ad` گرفته شده‌اند و Commit `ee6e319` پس از آن کد تولیدی (اعتبارسنجی، ذخیرهٔ امن، برچسب‌ها، واحد پایه و حذف require کلاس بی‌استفاده) را تغییر داده است؛ بنابراین آزمون مرورگری زنده روی exact head نهایی **UNKNOWN** است و باید پیش از استقرار تولید در صورت نیاز مالک تکرار شود. دادهٔ معتبر کاتالوگ واقعی وجود ندارد و فعال‌بودن قیمت واحد/پوشش برای محصولات واقعی **BLOCKED BY DATA** است. بازبینی دیداری پیکسلی، لمس فیزیکی دستگاه و ثبت سفارش/پرداخت **UNKNOWN** و عمداً انجام‌نشده‌اند. سرور آزمایشی ۲۴ساعته روی `9ac25ad` دست‌نخورده مانده و آرشیوهای `/var/backups/bamero-ux-4a1efd7/` حفظ شده‌اند. ادغام در `main` به‌معنای استقرار تولید نیست و تصمیم استقرار تولید همچنان بر عهدهٔ مالک است.

**Recovery:** هیچ دادهٔ مشتری، سفارش، پرداخت یا محصول واقعی تغییر نکرد؛ fixture و variationهای آن قبلاً با WooCommerce CRUD حذف شده‌اند. برای بازگشت کد در صورت لزوم، کامیت squash همین PR برگردانده یا نسخهٔ پیش از استقرار از آرشیوهای سرور آزمایشی با بررسی داده‌های تازه بازیابی شود؛ استقرار یا بازگردانی تولید فقط با مجوز مالک انجام می‌شود.
## T-045 — تایید کد شاخهٔ انتشار نهایی: احراز هویتی SMS OTP، قفل پرداخت F-01، بلوک F-05 و رفع‌های فرعی (2026-12-18)

**Input:** شاخهٔ `feat/release-finalization-otp-payment` روی پایهٔ `169523f3e0b6e10cc23ced4a73c8b75424fb7b92`؛ افزونهٔ جدید `wp-content/plugins/bamero-auth/` (احراز هویتی مشتری با SMS یک‌بار استفاده از طریق Melipayamak، نشست‌های وردپرسی)، قفل اتمی پرداخت در `bamero-zibal` (F-01)، فراخوان `initialize()` وExamensات قرارداد بلوک (F-05)، رفع‌های فرعی F-02 (ثبتِ لاگ در catchهای payment)، F-03 (برچسب تومان برای IRT)، F-04 (شناسه‌های یکتای پروژه پوشش). هیچ دسترسی به تولید، پرداخت زنده یا پیامک زنده انجام نشد.

**Action:** افزونهٔ bamero-auth با ۱۴ umfasste شامل AuthPolicy، PhoneNumber، AuthAuditLogger، WcAuthAuditLogger، SmsProvider، MelipayamakProvider، OptionLock، OtpChallengeStore، RateLimiter، AuthService، UserAccountService، AuthHooks پیاده‌سازی شد؛ ۶ تست deterministic اضاف. F-02: catchهای خالی process_payment و handle_wc_callback حالا لاگ خطا ثبت می‌کنند. F-03: IRT → تومان، IRR → ریال. F-04: هر نمونهٔ پروژه پوشش شناسه wp_unique_id دارد و جاوااسکریپت همه‌ی نمونه‌ها را راه‌اندازی می‌کند. POT قالب بازسازی شد (10 رشته).

**Expected:** کل مجموعه واحدی exit 0؛ PHPCS ۸۹ فایل بدون خطا/هشدار؛ PHPStan L6 `[OK] No errors`؛ PHP lint exit 0؛ تست جاوااسکریپت ۶/۶؛ composer validate + audit exit 0؛ `git diff --check` exit 0؛ DocsIntegrityTest سبز.

**Actual:** `php vendor/bin/phpunit --testsuite unit` → `OK (413 tests, 4825 assertions)` exit 0. `phpcs` روی ۸۹ فایل exit 0 بدون خطا/هشدار. `phpstan` `[OK] No errors` (فقط هشدار محیطی turbo-ext glibc). lint ۸۹ فایل exit 0. `node --test tests/js/bamero-commerce-ux.test.mjs` → ۶/۶ exit 0. composer validate → valid؛ composer audit → هیچ-{"security vulnerability advisories found."}. `git diff --check` exit 0. DocsIntegrityTest سبز.

**Evidence / commands:** `php vendor/bin/phpunit --testsuite unit` → OK (413 tests, 4825 assertions); `php vendor/bin/phpcs --no-colors --report=summary` → exit 0, 89 files, no errors/warnings; `php vendor/bin/phpstan analyse --no-progress --memory-limit=1G` → [OK] No errors; PHP lint 89 files → exit 0; `node --test tests/js/bamero-commerce-ux.test.mjs` → 6/6 exit 0; `php .../composer validate --strict --no-check-publish` → valid; `composer audit --locked --no-interaction` → No security vulnerability advisories found; `git diff --check` → exit 0.

**محدودیت‌ها و وضعیت:** وضعیت تولید Melipayamak (بفرستنده، اعتبار، محدودیت‌ها) و حالت بلوک WooCommerce روی تولیدUNKNOWN است؛ هیچ پیامک زنده یا پرداختقيقي ارسال/ثبت نشد (به‌صورت deliberate). پوشش درصدی محلی UNیknown (phpd/xdebug غیرفعال). بازبینی دیداری/لمسی و نمایش بلوک در WordPress real استUNKNOWN. کد و یکتاستی تایید شده است؛ استقرار تولید **NOT READY** تا تایید مالک و proofs استخرagen/تولید — این فقط تایید کد و یکتاستی است.

**بازگشتی:** هیچ دادهٔ مشتری، سفارش، پرداخت یا تولید تغییر نکرد؛ هیچ کامیت/پوش/ادغام/استقرار انجام نشد.

## T-046 — ادغام P1/P3/P6: رفعٔ retry پرداخت، قفل خرید شرطی و محدودیت نرخ زیرشبکهٔ OTP (2026-12-25)

**Input:** ادغامهای main `4876107` (PR #102: رفع P1 در `PaymentProcessor::start_payment()` و `WooOrderGatewayAdapter::mark_failed()`، قفل خرید شرطی P3 در `functions.php`، و اصلاح جداسازی تست‌های `CheckoutLockTest`) و `a6a54a2` (PR #103: محدودیت نرخ زیرشبکه در `AuthService`/`AuthPolicy`)؛ به‌همراه `tests/Unit/PaymentProcessorTest.php`، `tests/Unit/CheckoutLockTest.php`، `tests/Unit/AuthServiceTest.php` و `tests/Unit/DocsIntegrityTest.php`.

**Action:** اجرای گاردهای مستقل روی main: PHPUnit unit، PHPCS، PHPStan L6، composer validate/audit، lint، JS tests، `git diff --check`، و اجرای filter سه مجموعهٔ P1/P3/P6. هیچ استقرار، پرداخت زنده، پیامک زنده یا تغییر دادهٔ تولیدی انجام نشد.

**Expected:** تمام اجراها سبز (یک skip مستند در `CheckoutLockTest` وقتی کلاس `MelipayamakProvider` در فرآیند تست لود شده باشد)؛ PHPCS بدون خطا/هشدار؛ PHPStan `[OK] No errors`؛ composer validate valid و audit بدون advisory؛ lint و `git diff --check` exit 0؛ exit 0 برای همه.

**Actual:** `php vendor/bin/phpunit --testsuite unit` → `OK, but some tests were skipped!` / `Tests: 425, Assertions: 5014, Skipped: 1` exit 0. اجرای filter `PaymentProcessorTest|CheckoutLockTest|AuthServiceTest` → `OK, but some tests were skipped!` / `Tests: 65, Assertions: 2080, Skipped: 1` exit 0. `php vendor/bin/phpcs --no-colors --report=summary` → exit 0 بدون خطا/هشدار. `php vendor/bin/phpstan analyse --no-progress --memory-limit=1G` → `[OK] No errors` (فقط هشدار محیطی turbo-ext/glibc). `php .../composer lint` → exit 0. `php .../composer validate --strict --no-check-publish` → valid (exit 0)؛ `php .../composer audit --locked --no-interaction` → `No security vulnerability advisories found.` (exit 0). `node --test tests/js/bamero-commerce-ux.test.mjs` → ۶ pass / 0 fail. `git diff --check` → exit 0 بدون خروجی.

**Evidence / commands:** `php vendor/bin/phpunit --testsuite unit` → OK, but some tests were skipped! / Tests: 425, Assertions: 5014, Skipped: 1; `php vendor/bin/phpunit --filter 'PaymentProcessorTest|CheckoutLockTest|AuthServiceTest'` → Tests: 65, Assertions: 2080, Skipped: 1; `php vendor/bin/phpcs --no-colors --report=summary` → exit 0; `php vendor/bin/phpstan analyse --no-progress --memory-limit=1G` → [OK] No errors; `php .../composer lint` → exit 0; `php .../composer validate --strict --no-check-publish` → valid; `php .../composer audit --locked --no-interaction` → No security vulnerability advisories found; `node --test tests/js/bamero-commerce-ux.test.mjs` → 6 pass / 0 fail; `git diff --check` → exit 0.

**محدودیت‌ها و وضعیت:** این اجرای فقط کد و یکتاستی را اثبات می‌کند؛ رفتار زندهٔ WordPress/WooCommerce، تحویل Melipayamak، تراکنش Zibal زنده، مرورگر و UAT همچنان `UNKNOWN` است. skip در `CheckoutLockTest` نتیجهٔ طراحی است، نه شکست: وقتی کلاس `MelipayamakProvider` لود شده باشد، شرط «اعتبارنامهٔ تعریف‌شده» برقرار است و قفل فعال می‌شود؛ سناریوهای بدون اعتبارنامه و بدون فعال بودن افزونه در همان فایل پوشش داده شده‌اند. مستندات (ADR-005، README، STANDARDS-AND-COVERAGE-AUDIT، RUNBOOK، RELEASE-GATES) با وضعیت ادغام هم‌تراز شد؛ این تغییر مستندات/تست است و دادهٔ تولیدی را تغییر نمی‌دهد.

**بازگشتی:** هیچ دادهٔ مشتری، سفارش، پرداخت یا تولید تغییر نکرد؛ بازگشت فقط بازگردانی commitهای مستندات/تست است.

## T-047 — بازطراحی UI/UX قالب بامرو: رفع نقص‌های واقعی و تأیید زندهٔ ۲۱ صفحه با Playwright و Lighthouse روی وردپرس/ووکامرس واقعی (2026-12-26)

**Input:** شاخهٔ `diag/screenshot-dom` (PR #117)، Commit دقیق `9499df958cf63757d99d595f190109dbc5f6c557`. گردش‌کار دستی `UIUX Verify` (`.github/workflows/uiux-verify.yml`) یک وردپرس تازه با MySQL و WooCommerce در سرویس‌های موقت Runner ساخت، قالب `bamero` را فعال کرد، Coming Soon را خاموش کرد و محصولات آزمایشی را با WooCommerce CRUD ساخت. نسخه‌های ثبت‌شدهٔ لاگ: WordPress 7.2، WooCommerce 11.4.1، PHP 8.2.37. هیچ دادهٔ تولیدی، سفارش واقعی، پرداخت واقعی یا ارسال پیامک واقعی لمس نشد.

**Action:** اجرای Run `51977394369` روی همان Commit (`9499df9`) در تاریخ 2026-12-26: مرورگر Playwright با تم واقعی `bamero` (نه fallback) ۲۱ اسکرین‌شات یکتا از ۱۵ مسیر دسکتاپ ۱۲۸۰px و ۶ مسیر موبایل ۳۹۰px گرفت؛ در هر مسیر وضعیت HTTP، `themeBamero`، `comingSoon`، `scrollWidth` در برابر viewport، تعداد عناصر سرریز، طول متن `main` و نبود خطای صفحه/کنسول/HTTP بررسی شد. مسیرها: دسکتاپ `/`، `/?s=Sample&post_type=product`، ۴۰۴ `/missing-page-qa-404/`، `/qa-page/`، `/qa-post/`، `/category/qa-category/`، `/category/qa-empty/`، `/?s=QA`، `/?s=zzzz-no-such-term-qa`، `/shop/`، `/product/sample-product-a/`، `/cart/` (پس از افزودن واقعی محصول), `/checkout/`، `/my-account/` (مهمان)، `/my-account/` (مدیر واردشده)؛ موبایل: `/`، `/shop/`، `/product/sample-product-a/`، `/cart/`، `/checkout/`، `/my-account/`. افزودن به سبد روی دسکتاپ و موبایل با کلیک واقعی دکمهٔ محصول و سپس بررسی پاسخ Store API انجام شد. Lighthouse روی صفحهٔ اصلی همان محیط، یک‌بار با `--preset=desktop` و یک‌بار با `--form-factor=mobile` اجرا شد و JSONها به‌عنوان artifact آپلود شدند. گیت‌های محلی و CI روی همان Commit نیز اجرا شدند.

**Expected:** هر ۲۱ اسکرین‌شات یکتا با عرض متناسب (≤۱۲۸۱px برای دسکتاپ، ۳۹۰px برای موبایل) ثبت شوند؛ مسیر ۴۰۴ عمداً ۴۰۴ باشد و بقیه ۲۰۰؛ در همهٔ مسیرها `themeBamero=true` و `comingSoon=false`؛ سرریز افقی صفر؛ متن `main` کوتاه‌تر از ۴۰ کاراکتر نباشد (از جمله حالت‌های خالی)؛ `pageErrors=consoleErrors=httpErrors=0`؛ افزودن سبد در Store API یک آیتم «Sample Product A» بدهد؛ Lighthouse واقعی اجرا و آپلود شود؛ همهٔ گیت‌های CI روی head دقیق سبز باشند؛ هیچ تست/گاردی تضعیف نشود.

**Actual:** Run `51977394369` سبز شد: `SCREENSHOT-TEST-PASSED: 21 unique screenshots`. هر ۲۱ اسکرین‌شات یکتا با ابعاد معتبر (دسکتاپ ۱۲۸۰px؛ موبایل ۳۹۰px) و هش متمایز ثبت شدند؛ مسیر ۴۰۴ پاسخ ۴۰۴ و سایر مسیرها ۲۰۰ دادند؛ در همهٔ ۲۱ مورد `themeBamero=true`، `comingSoon=false`، `scrollWidth` برابر عرض viewport (۱۲۸۰/۳۹۰) و `offenderCount=0` بود؛ `mainLen` بین ۴۸ (`/qa-page/`) و ۴۰۲۱ (`/checkout/`) و برای حالت‌های خالی ۹۷ (`/category/qa-empty/`) و ۱۳۸ (`/?s=zzzz-no-such-term-qa`) بود؛ `runtime-errors: {"pageErrors":0,"consoleErrors":0,"httpErrors":0}`. افزودن سبد دسکتاپ: `addedNotice=true`، `cartApiStatus=200`، `cartItems=["Sample Product A"]`؛ موبایل: وضعیت ۲۰۰ و `items=["Sample Product A"]`؛ `/cart/` و `/checkout/` محصول را نمایش دادند. Lighthouse دسکتاپ: Performance 100، Accessibility 100، Best Practices 100، SEO 100 (Agentic Browsing 100)؛ FCP 0.7s، LCP 0.7s، TBT 0ms، CLS 0.001، Speed Index 0.7s، حجم کل ۹۱۳ KiB، unused CSS ≈ 246 KiB، unused JS ≈ 53 KiB، render-blocking ≈ 370ms، پاسخ سرور ۸۰ms. Lighthouse موبایل: 84/100/100/100 (Agentic Browsing 100)؛ FCP 3.5s، LCP 3.5s، TBT 0ms، CLS 0، Speed Index 3.5s، unused CSS ≈ 244 KiB، render-blocking ≈ 2,130ms، پاسخ سرور ۸۰ms. Run `51977399705` CI روی همان head `9499df9` هر هفت job را سبز کرد: PHP syntax، PHP_CodeSniffer، PHPStan L6، PHPUnit+coverage، JavaScript storefront UX tests، Zibal sandbox smoke و Composer dependency audit. گیت‌های محلی روی همین Commit: `php vendor/bin/phpunit --testsuite unit` → `OK, but some tests were skipped! Tests: 425, Assertions: 5094, Skipped: 1` (skip مستند `CheckoutLockTest` در حضور `MelipayamakProvider`)؛ `php vendor/bin/phpcs -q` → exit 0؛ `php vendor/bin/phpstan analyse --no-progress --memory-limit=1G` → `[OK] No errors`؛ `node --test tests/js/bamero-commerce-ux.test.mjs` → 6 pass / 0 fail؛ `php -l` روی ۹۰ فایل PHP → exit 0؛ `python3 tools/verify-iransharp-subset.py` → PASS هر سه وزن (۵۶۳ گلیف، ۵۵۸ لازم، missing=0)؛ `php bin/make-pot.php` → قالب ترجمه با ۱۸ رشته؛ `git diff --check` → exit 0.

**نقص‌های کد/قالب که در همین PR #117 رفع شدند:** (۱) سرریز افقی هدر دسکتاپ در بازهٔ ۱۲۸۰–۱۴۳۹px با اصلاح چیدمان/حذف تکرار لینک‌ها و CTA و `overflow-x: clip` ریشه؛ (۲) ورودی مخفی `address_2` در Checkout که عرض چیدمان را متورم می‌کرد با clip در جای خود (`.wc-block-components-address-form__address_2-hidden-input`)؛ (۳) `bamero_persianize_result_count()` که JSON داخل `data-wp-context` را خراب می‌کرد و اکنون فقط متن را فارسی‌سازی می‌کند؛ (۴) نام دسترس‌پذیر تلفن فوتر که با متن مرئی هم‌خوان نبود و به `تماس تلفنی: ۰۹۱۳ ۴۲۹ ۲۳۲۹` اصلاح شد؛ (۵) حذف iframe شخص ثالث Google Maps (و کوکی/درخواست بیرونی آن) و جایگزینی با کارت لینک نقشهٔ محلی؛ (۶) افزودن `favicon.png` محلی و `bamero_favicon_fallback()` برای جلوگیری از ۴۰۴ خودکار `/favicon.ico` وقتی Site Icon تنظیم نشده؛ (۷) حذف دو مستر بلااستفادهٔ لوگو (`bamero-logo.svg` با ۳٬۲۸۷٬۵۰۷ بایت و `bamero-logo-master.png` با ۱٬۲۳۲٬۶۰۸ بایت)؛ (۸) غنی‌سازی الگوهای حالت خالی `no-results.php` و `no-search-results.php` با هدایت به فروشگاه و بازتولید POT، بدون کاهش آستانهٔ `mainLen > 40`.

**Evidence / commands:** Run: https://github.com/mojimoji17/Bamero/actions/runs/51977394369 (commit `9499df958cf63757d99d595f190109dbc5f6c557`). Artifactها: `uiux-e2e-screenshots` (ID `17923476812`، ۳٬۶۰۱٬۵۸۵ بایت، ۲۱ PNG) و `uiux-e2e-lighthouse` (ID `17923147882`، ۲۹۶٬۹۶۴ بایت، شامل `lighthouse-desktop.json`، `lighthouse-mobile.json` و لاگ‌ها). CI: https://github.com/mojimoji17/Bamero/actions/runs/51977399705 (هر ۷ job سبز). خروجی کلیدی لاگ E2E: `WordPress version: 7.2`، `WooCommerce version: 11.4.1`، `PHP version: 8.2.37`، `Active theme: bamero`، `add-to-cart: {"addedNotice":true,"cartApiStatus":200,"cartItems":["Sample Product A"]}`، `add-to-cart-mobile: {"status":200,"items":["Sample Product A"]}`، `runtime-errors: {"pageErrors":0,"consoleErrors":0,"httpErrors":0}`، `SCREENSHOT-TEST-PASSED: 21 unique screenshots`. اسکرین‌شات‌ها و JSONهای Lighthouse در همان artifactها با تاریخ انقضای GitHub در دسترس‌اند و در این مخزن ذخیره نشده‌اند.

**محدودیت‌ها و وضعیت:** این PASS فقط برای **قالب واقعی بامرو روی محیط موقت CI با وردپرس 7.2 / ووکامرس 11.4.1 / PHP 8.2.37 و دادهٔ آزمایشی** است؛ نه تولید، نه میزبان واقعی. بازبینی دیداری پیکسلی ۲۱ تصویر توسط انسان (مالک) انجام نشده و **UNKNOWN** است؛ Agent تصاویر را ندیده است. اعداد Lighthouse از سرور داخلی PHP بدون کش/CDN/object-cache و فقط روی صفحهٔ اصلی گرفته شده‌اند و قابل‌تعمیم به تولید نیستند. تست دستی صفحه‌کلید/صفحه‌خوان، لمس روی دستگاه فیزیکی، زوم ۲۰۰٪ و ماتریس کامل viewportها (۳۶۰/۷۶۸/۱۰۲۴/۱۴۴۰/۱۹۲۰) **UNKNOWN** است. Checkout با محصول در سبد بار شد اما بدون روش پرداخت، ثبت سفارش، صفحهٔ سفارش موفق، پرداخت زندهٔ زیبال، OTP/SMS ملی‌پیامک یا حساب واقعی مشتری آزمون نشد؛ این مسیرها **UNKNOWN** هستند. کاتالوگ واقعی و دادهٔ پوشش/قیمت واحد همچنان **BLOCKED BY DATA** است. تولید مستقر یا تغییر داده نشد.

**Recovery:** این تغییر فقط کد قالب/تست/مستندات است؛ هیچ دادهٔ مشتری، سفارش یا پرداختی تغییر نکرد. بازگشت با revert کامیت squash همین PR روی `main` (یا بازگردانی نسخهٔ قبلی قالب از طریق مسیر استقرار بررسی‌شده) انجام می‌شود؛ بازگردانی دیتابیس پیش از استقرار پیش‌فرض نیست. تصمیم استقرار تولید با مالک است.

## T-048 — تأیید زندهٔ قالب واقعی روی main پس از ادغام squash شدهٔ PR #117 (2026-12-27)

**Input:** شاخهٔ `main` در Commit `031aeab61e2a89ed2feb2dfdda6c7616ffe35437` — حاصل squash merge شدن PR #117 پس از سبز بودن هر ۷ job الزامی CI روی head `a8fc88540f105b0ee9dffc4e8482b54038173b5e` (run `52103953707`) و اجرای موفق `UIUX Verify` روی Commit کد `9499df958cf63757d99d595f190109dbc5f6c557` (run `51977394369`). گردش‌کار دستی `UIUX Verify` روی `main` اجرا شد (run `52104129238`) و CI push روی همان Commit `031aeab` (run `52104102545`) نیز اجرا شد. هیچ دادهٔ تولیدی، سفارش، پرداخت یا پیامک واقعی لمس نشد.

**Action:** اجرای `UIUX Verify` روی `ref=main` (run `52104129238`، 2026-12-27T11:50Z): ساخت وردپرس 7.2 + WooCommerce 11.4.1 + PHP 8.2.37 موقت، فعال‌سازی قالب `bamero`، خاموش‌کردن Coming Soon، ساخت محصولات آزمایشی با WooCommerce CRUD، گرفتن ۲۱ اسکرین‌شات یکتا (۱۵ مسیر دسکتاپ ۱۲۸۰px + ۶ مسیر موبایل ۳۹۰px)، افزودن واقعی به سبد روی دسکتاپ و موبایل، بررسی Store API، گرفتن Lighthouse دسکتاپ و موبایل روی صفحهٔ اصلی، و آپلود artifactها. CI push روی همان Commit نیز اجرا شد.

**Expected:** Run `52104129238` موفق شود؛ ۲۱ اسکرین‌شات یکتای معتبر ثبت شود؛ مسیر ۴۰۴ عمداً ۴۰۴ و بقیه ۲۰۰؛ `themeBamero=true` و `comingSoon=false` در همه؛ `scrollWidth` برابر viewport و `offenderCount=0`؛ `pageErrors=consoleErrors=httpErrors=0`؛ افزودن سبد در Store API یک آیتم بدهد؛ Lighthouse واقعی آپلود شود؛ CI push روی `main` (`52104102545`) همهٔ jobها را سبز کند.

**Actual:** Run `52104129238` سبز شد: `SCREENSHOT-TEST-PASSED: 21 unique screenshots` (۲۱ هش یکتا؛ دسکتاپ ۱۲۸۰px، موبایل ۳۹۰px)؛ همهٔ ۲۱ مسیر `themeBamero=true`، `comingSoon=false`، `scrollWidth` برابر ۱۲۸۰/۳۹۰ و `offenderCount=0` داشتند؛ تنها مسیر ۴۰۴ پاسخ ۴۰۴ داد و بقیه ۲۰۰؛ `mainLen` برای `/qa-page/` ۴۸، `/category/qa-empty/` ۹۷، `/?s=zzzz-no-such-term-qa` ۱۳۸، `/checkout/` ۳۸۳۶؛ `runtime-errors: {"pageErrors":0,"consoleErrors":0,"httpErrors":0}`. افزودن سبد دسکتاپ: `addedNotice=true`، `cartApiStatus=200`، `cartItems=["Sample Product A"]`؛ موبایل: `status=200`، `items=["Sample Product A"]`؛ `/cart/` و `/checkout/` محصول را نمایش دادند. Lighthouse دسکتاپ: 100/100/100/100 (Agentic Browsing 100)؛ FCP 0.7s، LCP 0.7s، TBT 0ms، CLS 0.001، SI 0.7s، حجم ۹۱۳ KiB، unused CSS ≈ 246 KiB، render-blocking ≈ 360ms. Lighthouse موبایل: 84/100/100/100 (Agentic Browsing 100)؛ FCP 3.5s، LCP 3.5s، TBT 10ms، CLS 0، SI 3.5s، unused CSS ≈ 244 KiB، render-blocking ≈ 2,050ms. CI push run `52104102545` روی `031aeab61e2a89ed2feb2dfdda6c7616ffe35437` موفق شد. تفاوت‌های جزئی اعداد محتوامحور با T-047 (مثل `mainLen` چک‌اوت ۳۸۳۶ در برابر ۴۰۲۱ و TBT موبایل ۱۰ms در برابر 0) ناشی از اجرای تازه با دادهٔ seedشدهٔ موقت است؛ همهٔ assertionها یکسان و سبز بودند.

**Evidence / commands:** UIUX run: https://github.com/mojimoji17/Bamero/actions/runs/52104129238 (`031aeab61e2a89ed2feb2dfdda6c7616ffe35437`)؛ artifactها: `uiux-e2e-screenshots` (ID `17974445640`، ۳٬۵۸۷٬۹۵۶ بایت، ۲۱ PNG) و `uiux-e2e-lighthouse` (ID `17973029916`، ۳۱۱٬۹۹۰ بایت). CI push run: https://github.com/mojimoji17/Bamero/actions/runs/52104102545 (موفق). خطوط کلیدی لاگ: `WordPress version: 7.2`، `WooCommerce version: 11.4.1`، `PHP version: 8.2.37`، `add-to-cart: {"addedNotice":true,"cartApiStatus":200,"cartItems":["Sample Product A"]}`، `add-to-cart-mobile: {"status":200,"items":["Sample Product A"]}`، `runtime-errors: {"pageErrors":0,"consoleErrors":0,"httpErrors":0}`، `SCREENSHOT-TEST-PASSED: 21 unique screenshots`، `desktop: performance=100 accessibility=100 best-practices=100 seo=100`، `mobile: performance=84 accessibility=100 best-practices=100 seo=100`. PR #117: https://github.com/mojimoji17/Bamero/pull/117.

**محدودیت‌ها و وضعیت:** این PASS فقط برای **main در Commit `031aeab` روی محیط موقت CI با دادهٔ آزمایشی** است. بازبینی دیداری پیکسلی ۲۱ تصویر توسط مالک، آزمون دستی صفحه‌کلید/صفحه‌خوان/لمس فیزیکی/زوم ۲۰۰٪ و ماتریس کامل viewportها، صفحهٔ سفارش موفق، Checkout با روش پرداخت و ثبت سفارش، پرداخت زندهٔ زیبال، OTP/پیامک ملی‌پیامک، حساب مشتری واقعی، کاتالوگ/دادهٔ پوشش واقعی، عملکرد و SEO میزبان واقعی/تولید همه **UNKNOWN** هستند. اعداد Lighthouse از سرور داخلی PHP بدون کش/CDN/object-cache و فقط روی صفحهٔ اصلی است و ادعای عملکرد تولید نیست. تولید مستقر یا تغییر داده نشد.

**Recovery:** این بند مستندات است و داده‌ای تغییر نداده است؛ هیچ بازگردانی داده لازم نیست. برای بازگشت کد قالب، کامیت squash `031aeab` قابل revert است (با رعایت مسیر بررسی‌شدهٔ استقرار)؛ بازگردانی دیتابیس پیش‌فرض نیست.

## T-049 — سخت‌سازی امنیتی مخزن، حذف افشای README و جایگزینی قلم IranSharp با Vazir دارای مجوز (2026-12-27)

**Input:** شاخهٔ `fix/repo-security-and-font-license` روی پایهٔ `main` در `84f4784`، Commit `f60d24766d48b8d11b1dfe4755f683448582b2f1` (PR #119)، ادغام squash روی `main` به `c8c0bb6b67e93e81b64c3e70a7d5d3f2a40aeff1`؛ CI همان PR `run 52109968359` و CI push روی `main` `run 52110089131`. هیچ دادهٔ تولیدی، سفارش، پرداخت، پیامک یا استقرار تغییر نکرد.

**Action:** جدول `Live Deployment` در `README.md` (شامل IP/URL تولید، سرور، Commit، تاریخ استقرار و نام کاربری `bamero_admin`) حذف و با بخش عمومی `Deployment` و ارجاع به `<your-site-url>` در `docs/RUNBOOK.md` §3 جایگزین شد. قلم اختصاصی `IranSharp` که فایل مجوزش کد placeholder داشت از `theme.json`/`style.css` حذف شد؛ هر سه woff2، `IranSharp-FontLicense.txt` و دو ابزار `tools/subset-iransharp.sh` / `tools/verify-iransharp-subset.py` حذف شدند و `Vazir` تنها خانوادهٔ بسته‌بندی‌شده با `Vazir-LICENSE.txt` شد؛ تست‌های `ThemeFontBundleTest` و `ThemeDesignSystemTest` نقشهٔ faceها، پنج وزن واقعی Vazir، یکپارچگی woff2/licence و نبود هر face غیر Vazir یا placeholder را گارد می‌کنند. تنظیمات مخزن با GitHub API تغییر داده شد: `PUT vulnerability-alerts`، `PUT automated-security-fixes`، `PATCH repos/...` برای روش‌های ادغام و حذف شاخه، و `PUT branches/main/protection` برای افزودن هفتمین context. برای الگوهای غیر provider و validity checks، `PATCH` با هر دو فیلد و همچنین UI مخزن بررسی شد. مستندات `CHANGELOG.md`، `SECURITY.md`، `docs/RELEASE-GATES.md`، `docs/RUNBOOK.md`، `docs/UIUX-AUDIT.md` و `docs/STANDARDS-AND-COVERAGE-AUDIT.md` هم‌تراز شدند.

**Expected:** README هیچ IP/URL تولید یا نام کاربری ادمین نداشته باشد؛ تنها قلم بسته‌بندی‌شده Vazir با مجوز کامل باشد و گاردها سبز شوند؛ همهٔ گیت‌های محلی و هفت job CI روی PR و push سبز باشند؛ رفع هشدارهای آسیب‌پذیری، Dependabot security updates، squash-only، حذف شاخه پس از ادغام و هر هفت required context مشاهده شوند؛ الگوهای غیر provider و validity checks فقط در صورت واقعاً فعال‌شدن PASS گزارش شوند و در غیر این صورت صریحاً باز/مالک‌محور بمانند؛ هیچ تست یا گیتی تضعیف نشود.

**Actual:** گیت‌های محلی روی Commit نهایی: `php vendor/bin/phpunit --testsuite unit` → `Tests: 426, Assertions: 5043, Skipped: 1` (skip مستند `CheckoutLockTest` در حضور `MelipayamakProvider`)؛ `php vendor/bin/phpcs --no-colors --report=summary` → ۹۰ فایل، صفر خطا/هشدار، exit 0؛ `php vendor/bin/phpstan analyse --no-progress --memory-limit=1G` → `[OK] No errors`؛ `php -l` روی ۹۰ فایل PHP → صفر syntax error؛ `node --test tests/js/bamero-commerce-ux.test.mjs` → ۶ pass / ۰ fail؛ `git diff --check` → exit 0. CI روی `f60d247` (`run 52109968359`) هر ۷ job (PHP syntax، PHPCS، PHPStan L6، PHPUnit+coverage، JS UX tests، Zibal sandbox smoke، Composer audit) و CI push روی `c8c0bb6` (`run 52110089131`) هر ۷ job موفق شدند. مشاهدهٔ API پس از تغییرات: `vulnerability-alerts` → HTTP 204 و `dependabot/alerts` → HTTP 200؛ `automated-security-fixes` → `{"enabled":true,"paused":false}`؛ `allow_squash_merge=true`، `allow_merge_commit=false`، `allow_rebase_merge=false`، `delete_branch_on_merge=true`؛ branch protection شامل ۷ context (شامل `JavaScript storefront UX tests (node --test)`)، `strict=true`، `enforce_admins=true`، `required_linear_history=true`، `required_conversation_resolution=true`، force-push/deletion غیرفعال. تلاش برای `secret_scanning_non_provider_patterns` و `secret_scanning_validity_checks` با `PATCH` (از جمله API version `2026-03-10`) پاسخ ۲۰۰ داد اما وضعیت هر دو `disabled` ماند؛ اسکن‌هیستوری ۴۰۴ «Advanced Security is disabled on this repository» داد و صفحهٔ Settings → Advanced Security فقط Secret scanning و Push protection را نشان داد و کنترلی برای Generic patterns یا Validity checks نداشت (منطبق با gating طرح Secret Protection). `secret_scanning` و `secret_scanning_push_protection` همچنان `enabled` و `dependabot_security_updates` `enabled` هستند. `required_approving_review_count` در زمان PR #119 برابر ۰ بود؛ طبق برنامهٔ چک‌لیست پس از ادغام PRهای سخت‌سازی روی ۱ تنظیم می‌شود و پس از آن GitHub اجازهٔ self-approval/self-merge نمی‌دهد.

**Evidence / commands:** PR #119: https://github.com/mojimoji17/Bamero/pull/119؛ merge commit `c8c0bb6b67e93e81b64c3e70a7d5d3f2a40aeff1`؛ CI PR: https://github.com/mojimoji17/Bamero/actions/runs/52109968359؛ CI push: https://github.com/mojimoji17/Bamero/actions/runs/52110089131. خروجی‌های کلیدی: `gh api repos/mojimoji17/Bamero --jq '{allow_squash_merge,allow_merge_commit,allow_rebase_merge,delete_branch_on_merge,security_and_analysis}'`؛ `gh api repos/mojimoji17/Bamero/branches/main/protection`؛ `gh api -i repos/mojimoji17/Bamero/vulnerability-alerts` → `HTTP/2.0 204 No Content`. اسکرین‌شات/لاگ‌های مرورگر در T-050.

**محدودیت‌ها و وضعیت:** مورد ۴ چک‌لیست (الگوهای غیر provider و validity checks) اجرا نشد و هر دو در API `disabled` هستند؛ فعال‌سازی به طرح/UI دارای Secret Protection یا تصمیم جبرانی مالک نیاز دارد. مورد ۷ (required approvals = 1) در زمان این PR هنوز اعمال نشده و پس از PRهای سخت‌سازی اعمال می‌شود؛ پس از آن هر PR به تأیید کاربر دوم نیاز دارد. بازبینی دیداری انسان، آزمون صفحه‌کلید/صفحه‌خوان/لمس/زوم ۲۰۰٪، Checkout با پرداخت/ثبت سفارش، Zibal زنده، OTP/ملی‌پیامک، دادهٔ واقعی کاتالوگ و تولید همچنان `UNKNOWN` هستند. تولید مستقر یا داده‌ای تغییر نکرد.

**Recovery:** این تغییر کد/مستندات/تنظیمات مخزن است و دادهٔ مشتری/سفارش/پرداخت را تغییر نداده؛ بازگشت کد با revert کامیت squash `c8c0bb6` ممکن است اما بازگرداندن قلم IranSharp با مجوز placeholder توصیه نمی‌شود و باید فقط با مجوز معتبر جایگزین شود. تنظیمات مخزن در صورت نیاز با API قابل بازگشت‌اند؛ بازگردانی دیتابیس موضوعیتی ندارد.

## T-050 — تأیید زندهٔ UI/UX روی main پس از PR #119 با قلم Vazir (2026-12-27)

**Input:** `main` در Commit `c8c0bb6b67e93e81b64c3e70a7d5d3f2a40aeff1` (پس از ادغام squash شدهٔ PR #119)؛ اجرای دستی `UIUX Verify` با run `52110142352` (workflow_dispatch، 2026-12-27T12:41:58Z) و CI push روی همان Commit با run `52110089131`. هیچ دادهٔ تولیدی، سفارش، پرداخت یا پیامک واقعی لمس نشد.

**Action:** گردش‌کار `UIUX Verify` روی `ref=main` اجرا شد: jobهای Quality gates و E2E (ساخت وردپرس/ووکامرس موقت، فعال‌سازی قالب `bamero` با قلم Vazir، گرفتن ۲۱ اسکرین‌شات با Playwright و اجرای Lighthouse دسکتاپ/موبایل) اجرا و artifactها دانلود شد. ۲۱ PNG از نظر ابعاد و یکتایی هش SHA-256 بررسی شدند و JSONهای Lighthouse خوانده شدند. به دلیل خطای TLS در دریافت لاگ متنی Actions، شمارش‌های داخل لاگ Playwright مستقیماً بازخوانی نشد و اتکا بر موفقیت stepهای Playwright/Lighthouse و محتوای artifactها است.

**Expected:** هر دو job موفق شوند؛ artifact شامل ۲۱ PNG یکتا با ابعاد معتبر دسکتاپ ۱۲۸۰px و موبایل ۳۹۰px باشد؛ Lighthouse واقعی اجرا و آپلود شود؛ CI push روی همان Commit هر هفت job را سبز کند.

**Actual:** Run `52110142352` با `conclusion=success` پایان یافت: job «Quality gates (lint, phpcs, phpstan, phpunit)» موفق (شامل PHPUnit/coverage) و job «E2E (temp WP+WooCommerce, Playwright, Lighthouse)» موفق (stepهای Playwright screenshots، Lighthouse desktop، Lighthouse mobile، Upload screenshots و Upload Lighthouse reports همگی success). artifact `uiux-e2e-screenshots` (ID `17977055206`، ۳٬۵۰۶٬۰۷۸ بایت) شامل ۲۱ PNG یکتا (۲۱ هش SHA-256 متمایز؛ ۱۵ دسکتاپ ۱۲۸۰px و ۶ موبایل ۳۹۰px) با مجموع ۳٬۶۷۸٬۶۹۰ بایت؛ artifact `uiux-e2e-lighthouse` (ID `17976732142`، ۲۸۹٬۶۸۴ بایت). Lighthouse دسکتاپ: Performance 100، Accessibility 100، Best Practices 100، SEO 100، Agentic Browsing 100؛ FCP 0.7s، LCP 0.7s، TBT 0ms، CLS 0، Speed Index 0.7s، Total size 840 KiB، Server response 91ms. Lighthouse موبایل: Performance 84، Accessibility 100، Best Practices 100، SEO 100، Agentic Browsing 100؛ FCP 3.5s، LCP 3.5s، TBT 0ms، CLS 0، Speed Index 3.5s، Total size 840 KiB، Server response 96ms. CI push `52110089131` روی `c8c0bb6` هر ۷ job را سبز کرد (PHP syntax، PHPCS، PHPStan L6، PHPUnit+coverage، JS UX tests، Zibal sandbox smoke، Composer audit).

**Evidence / commands:** UIUX run: https://github.com/mojimoji17/Bamero/actions/runs/52110142352 (`headSha=c8c0bb6b67e93e81b64c3e70a7d5d3f2a40aeff1`)؛ CI push: https://github.com/mojimoji17/Bamero/actions/runs/52110089131؛ artifactها: `uiux-e2e-screenshots` ID `17977055206` و `uiux-e2e-lighthouse` ID `17976732142`. فایل‌های دانلودشده در `/data/user/0/ai.antigem/files/usr/tmp/opencode/run-main-52110142352/` (خارج از مخزن). خطاهای دریافت لاگ: `gh run view 52110142352 --log` → TLS handshake timeout به `results-receiver.actions.githubusercontent.com`؛ بنابراین لاگ متنی کامل در این بند نقل نمی‌شود.

**محدودیت‌ها و وضعیت:** این PASS فقط برای **main در Commit `c8c0bb6` روی محیط موقت CI** است و جایگزین T-048/T-047 نیست بلکه تأیید می‌کند قالب با قلم Vazir-only روی صفحات واقعی همان workflow بار می‌شود و اسکرین‌شات/Lighthouse قابل‌مشاهده تولید می‌کند. بازبینی دیداری پیکسلی ۲۱ تصویر توسط مالک، آزمون دستی صفحه‌کلید/صفحه‌خوان/لمس فیزیکی/زوم ۲۰۰٪ و ماتریس کامل viewportها، Checkout با روش پرداخت/ثبت سفارش، Zibal زنده، OTP/ملی‌پیامک، حساب مشتری واقعی، دادهٔ واقعی کالا/پوشش و عملکرد/SEO میزبان تولید همچنان `UNKNOWN` است. تولید مستقر یا داده‌ای تغییر نکرد.

**Recovery:** این بند فقط مستندات/شواهد است و داده‌ای تغییر نداده؛ بازگردانی داده لازم نیست. برای بازگشت کد قالب، کامیت squash `c8c0bb6` قابل revert است (با بررسی مجوز/قلم و مسیر استقرار)؛ بازگردانی دیتابیس پیش‌فرض نیست.

## T-051 — استقرار تولید `main` `75fe0a8` و آزمون زندهٔ مرورگری/SEO/عملکرد (2026-12-27)

**ورودی:** `main` در کامیت `75fe0a8031db88984e1c1bed29aa9a3691a6729b` (نتیجهٔ ادغام‌های PR #119/#120)؛ مجوز صریح مالک برای استقرار روی سرور تولید و اجرای آزمون‌های باقی‌ماندهٔ محیط واقعی. میزبان: VPS `176.97.218.185`، PHP 8.4.29، MariaDB 11.8.9، Chromium 156.0.8078.159، Node 20.19.2 (بدون npm/npx). هیچ استقرار/کد جدید غیرادغام‌شده انجام نشد.

**اقدام:** استقرار از نسخهٔ محلی `main` `75fe0a8` روی `/var/www/bamero` (clone مخزن) انجام شد؛ پوشهٔ پشتیبان `/root/backups/bamero-deploy-75fe0a8-20261227-224321` شامل قالب/پلاگین‌های قدیمی، `BEFORE.md5`، `AFTER.md5` و `php-lint.log` ساخته شد؛ HEAD قدیمی روی `backup/pre-75fe0a8-20261227-224321` نگه داشته شد. قالب و پلاگین‌های `bamero-auth`، `bamero-commerce`، `bamero-zibal` کپی و `chown www-data:www-data` شدند؛ PHP-FPM 8.4 reload شد؛ `php -l` روی ۴۰ فایل مدیریت‌شدهٔ مخزن PASS شد. سپس smoke HTTP، runtime وردپرس، آزمون مرورگری زنده با Chromium CDP، افزودن/حذف سبد از طریق Store API، بررسی SEO و عملکرد اجرا شد. هیچ سفارش، پرداخت یا SMS ایجاد/ارسال نشد؛ دیتابیس، uploads و `wp-config.php` تغییری نکردند.

**انتظار:** سرور روی `75fe0a8` clean و همگام با `origin/main` باشد؛ هش قالب/پلاگین‌ها با مخزن مطابق باشد؛ صفحات اصلی HTTP 200 بدهند؛ `/checkout/` با سبد خالی به `/cart/` هدایت شود؛ مرورگر بدون خطای کنسول/استثناء بار شود؛ سرریز افقی سند در viewportهای ۳۲۰/۳۹۰/۷۶۸/۱۲۸۰/۱۹۲۰ صفر باشد؛ قلم Vazir بار شود؛ تصاویر lazy پس از scroll بار شوند؛ سبد add/remove بدون ساخت سفارش انجام شود؛ `/wp-sitemap.xml` 200 با sub-sitemapها باشد؛ هیچ سفارش/پرداخت/SMS ساخته نشود.

**نتیجهٔ واقعی:**
- **سورس/سرور:** `/var/www/bamero` روی `75fe0a8031db88984e1c1bed29aa9a3691a6729b`، clean و `## main...origin/main`؛ `style.css`/`theme.json`/`functions.php` live با مخزن MD5 برابر (`c8a76d89...` / `3f4a3fde...` / `525112a0...`)؛ سه پوشهٔ پلاگین با `diff -rq` بدون تفاوت؛ پشتیبان در مسیر بالا موجود.
- **HTTP زنده:** `200` برای `/`, `/shop/`, `/cart/`, `/my-account/`, `/product-category/paint-coating/`, `/selection-guide/`, `/about-bamero/`؛ `/checkout/` → `302` به `https://bamero.ir/cart/` با سبد خالی؛ `/wp-json/wc/store/v1/cart` → `200`؛ `/wp-sitemap.xml` → `200` (سه sub-sitemap: pages, product, product_cat)؛ `/sitemap_index.xml` → `404` (علی‌رغم فعال بودن ماژول sitemap در Rank Math).
- **Runtime وردپرس:** `bamero 0.7.0`، environment `production`، HPOS enabled/sync false، سفارش‌ها `0`، ارز `IRR`، پلاگین‌های فعال شامل `bamero-auth`، `bamero-commerce`، `bamero-zibal`، WooCommerce و Rank Math؛ gateway `bamero_zibal` غیرفعال؛ هیچ option/credential Melipayamak.
- **مرورگر زنده (Chromium 156 CDP):** ماتریس ۳۲ صفحه در ۳۲۰/۳۹۰/۷۶۸/۱۲۸۰/۱۹۲۰px روی مسیرهای کلیدی؛ صفر خطای کنسول/استثناء صفحه و صفر درخواست ناموفق؛ صفر سرریز افقی سند (`docOverflow=false` و `bodyScrollWidth=viewport`) پس از حذف off-canvas overlayهای mini-cart/filter؛ ۷–۸ تصویر lazy در home/shop ابتدا broken بودند و پس از scroll همگی بار شدند (postScroll broken=0)؛ قلم Vazir با وزن‌های 400/500/700 بار شد (`document.fonts.check('16px Vazir')=true`، ۷ face). axe-core: یک نقض serious `aria-hidden-focus` روی `.wc-block-mini-cart__drawer` وقتی سبد خالی است (WooCommerce Blocks 11.3.2) در ۲۰ نمونهٔ صفحه؛ هیچ نقض دیگری نبود. LCP خانه در ۳۲۰px: ۷۴۰ms (TTFB 22ms، load 840ms، 286KB)؛ shop در ۱۲۸۰px: LCP 1436ms (load 1637ms، 548KB). FCP در این روش null بود (PerformanceObserver paint ثبت نشد).
- **سبد/پرداخت:** افزودن variation ۷۱ (رنگ سقفی ماتکس پرو نیپون Mate PRO / gallon) از طریق Store API با `Cart-Token` موفق بود (HTTP 201، یک آیتم، مجموع ۲۰۰۰۰۰ ریال)؛ حذف آیتم موفق بود (`cleared=true`، `items=0`)؛ شمارش سفارش‌ها قبل و بعد `0` (posts/wc_orders) بود و هیچ سفارش/پرداختی ساخته نشد. Checkout با آیتم رندر شد اما فرم ارسال نشد؛ Checkout با سبد خالی به `/cart/` هدایت شد. هیچ روش پرداختی فعال نبود (`payment_methods=[]`) و پیام «There are no payment methods available...» نمایش داده شد.
- **SEO زنده:** صفحهٔ اصلی meta description (۱۰۷ کاراکتر)، canonical `https://bamero.ir/`، OG title/description/image/type و یک بلوک JSON-LD داشت؛ `robots: max-image-preview:large`؛ hreflang نداشت (تک‌زبانه). `/wp-sitemap.xml` 200 با سه sub-sitemap؛ `/sitemap_index.xml` 404. `/shop/` تکرار ~۵٫۱s پس از بار اول ~۱۵٫۳s؛ `/home` ~۲٫۵–۴٫۷s؛ `/product-category/paint-coating/` ~۴٫۳–۴٫۷s.
- **عملکرد میزبان:** `/shop/` بار اول ~15.3s و تکرار ~5.1s؛ `/home` ~2.5–4.7s؛ `/about-bamero/` ~2.1s در crawl اولیه ~22.8s. هیچ Lighthouse تولیدی اجرا نشد (نصب نبود؛ فقط CDP).

**شواهد/فرمان‌ها:**
- `git -C /var/www/bamero log -1 --format="%H %s"` → `75fe0a8... docs: record T-050...`؛ `git -C /var/www/bamero status --short --branch` → `## main...origin/main` (clean).
- MD5: `style.css c8a76d89...`, `theme.json 3f4a3fde...`, `functions.php 525112a0...` live=repo؛ `diff -rq` برای هر سه پلاگین بدون تفاوت.
- `mysql -D bamero -N -e "SELECT COUNT(*) FROM posts WHERE post_type LIKE 'shop_order%'; SELECT COUNT(*) FROM wc_orders;"` → `0` / `0`.
- HTTP probe: `/`, `/shop/`, `/cart/`, `/my-account/`, `/product-category/paint-coating/`, `/selection-guide/`, `/about-bamero/` → `200`؛ `/checkout/` → `302 https://bamero.ir/cart/`؛ `/wp-sitemap.xml` → `200`؛ `/sitemap_index.xml` → `404`.
- مرورگر: نتایج کامل در `/tmp/prod-smoke/results.json` و `/tmp/prod-smoke/matrix2.log` روی سرور؛ `/tmp/prod-smoke/carttest.json` برای سبد. خلاصهٔ log: `32 pages`، `EXIT:0`، صفر `overflow`/`console`/`exc`/`error`، `axe=aria-hidden-focus` در ۲۰ صفحه.
- پشتیبان: `/root/backups/bamero-deploy-75fe0a8-20261227-224321` (`AFTER.md5`, `BEFORE.md5`, `php-lint.log`, `wp-content`).

**محدودیت‌ها و وضعیت:**
- **PASS برای استقرار و آزمون زندهٔ فقط‌خواندنی/سبد:** استقرار `75fe0a8`، هش‌ها، smoke HTTP، runtime وردپرس، ماتریس مرورگری (console/overflow/lazy/fonts/axe)، سبد add/remove، Checkout empty redirect، SEO زندهٔ صفحهٔ اصلی و sitemap اصلی، عملکرد خام.
- **UNKNOWN/مالک‌محور:** بازبینی دیداری پیکسلی ۲۱ تصویر CI، آزمون دستی صفحه‌کلید/صفحه‌خوان/لمس فیزیکی/زوم ۲۰۰٪ و assistive-tech، Checkout با روش پرداخت/ثبت سفارش، پرداخت زندهٔ Zibal و callback/inquiry، OTP/SMS Melipayamak (بدون sender/credentials)، drill backup→restore، Lighthouse تولیدی (نصب نبود)، Search Console، کش/تیونینگ کامل، دادهٔ واقعی کاتالوگ/پوشش.
- **یافته‌های باز (owner/ops):** (۱) `aria-hidden-focus` روی `.wc-block-mini-cart__drawer` وقتی سبد خالی است (WooCommerce Blocks 11.3.2) — نیاز به PR/به‌روزرسانی WooCommerce یا fix focus-management در قالب؛ (۲) `/sitemap_index.xml` 404 علی‌رغم ماژول sitemap فعال در Rank Math — بررسی rewrite/routing یا redirect canonical؛ (۳) `/shop/` بار اول ~15.3s — بررسی کش/object-cache/CDN؛ (۴) secret scanning non-provider/validity checks plan-gated؛ (۵) required approvals=1 با حساب تک‌کاربر → lock ادغام؛ (۶) PRهای باز #107/#109 superseded/conflicting.
- **بدون تغییر داده:** هیچ سفارش، پرداخت، SMS یا تغییر دیتابیس/uploads/wp-config انجام نشد؛ فقط فایل‌های قالب/پلاگین و runtime وردپرس به‌روز شدند.

**بازگردانی:** استقرار با HEAD قدیمی `backup/pre-75fe0a8-20261227-224321` و پشتیبان `/root/backups/bamero-deploy-75fe0a8-20261227-224321` قابل بازگردانی است؛ پیش از بازگردانی باید داده‌های تازهٔ مشتری/سفارش بررسی شوند. بازگردانی دیتابیس پیش‌فرض نیست. بازگشت کد قالب با revert کامیت `75fe0a8` ممکن است اما باید با مسیر استقرار بررسی‌شدهٔ مالک انجام شود.

## T-052 — استقرار تولید `main` `146f52e` و آزمون زندهٔ اصلاح `inert` کشوی سبد خرید (2026-12-28)

**ورودی:** `main` در کامیت `146f52e2518e592516f45f0df26a8e9393553113` (نتیجهٔ ادغام PR #123: «keep keyboard focus out of the closed mini-cart drawer via inert»). میزبان: VPS `176.97.218.185`، WordPress 7.2، WooCommerce 11.3.2، PHP 8.4.29، Chromium 156، Node 20.19.2. هیچ سفارش، پرداخت، پیامک، تغییر دیتابیس، uploads یا `wp-config.php` انجام نشد.

**اقدام:** استقرار از `main` محلی `146f52e` روی `/var/www/bamero` با پشتیبان‌گیری قبلی از `wp-content/themes/bamero` و سه پلاگین `bamero-auth`/`bamero-commerce`/`bamero-zibal` در `/root/backups/bamero-deploy-146f52e-20261228-232106` (`BEFORE.md5`، `AFTER.md5`، `REPO.md5`، `php-lint.log`، `wp-content`)، نگه‌داشتن HEAD قبلی روی شاخهٔ `backup/pre-75fe0a8-20261228-232106`، `php -l` روی ۴۰ فایل مدیریت‌شده، `chown www-data:www-data` و reload سرویس PHP-FPM 8.4. سپس وضعیت سورس/هش‌ها و HTTP زنده بررسی شد و آزمون فقط‌خواندنی مرورگر با Chromium CDP در viewport `390×844` روی `https://bamero.ir/` و `https://bamero.ir/shop/` از طریق `/tmp/prod-smoke/deploy-verify.mjs` با axe-core 4.10.2 (`/tmp/axe.min.js`) اجرا شد: محل enqueue اسکریپت `bamero-a11y.js`، وضعیت `aria-hidden`/`inert` کشوی بسته، axe محدود `aria-hidden-focus`، Tab از آخرین لینک فوتر، باز کردن کشو، Escape و بستن دوباره، axe کامل و خطاهای کنسول.

**انتظار:** `/var/www/bamero` روی `146f52e` clean و همگام با `origin/main` باشد؛ `AFTER.md5` با `REPO.md5` یکسان و `php -l` روی ۴۰ فایل بدون خطا باشد؛ صفحات اصلی HTTP 200 بدهند؛ کشوی بستهٔ سبد خرید `aria-hidden="true"` و `inert=true` داشته باشد؛ axe محدود `aria-hidden-focus` صفر نقض بدهد؛ Tab کشوی بسته را رد کند؛ باز کردن کشو `inert` را بردارد و فوکوس را داخل آن ببرد؛ Escape دوباره `inert`/`aria-hidden` را برگرداند؛ کنسول بدون خطا باشد؛ سفارش‌ها صفر بمانند.

**نتیجهٔ واقعی:**
- **سورس/هش‌ها:** `/var/www/bamero` روی `146f52e2518e592516f45f0df26a8e9393553113`، clean و `## main...origin/main`؛ `AFTER.md5` و `REPO.md5` هر دو ۷۰ خط و یکسان (در برابر `BEFORE.md5` با ۶۹ خط)؛ `php-lint.log` شامل ۴۰ مورد `No syntax errors`؛ MD5 زندهٔ `style.css` `c8a76d89bff010c96b3832ad802ed330`، `theme.json` `3f4a3fdef40bc48042b6d1ddc9207aae`، `functions.php` `0ad89c72eae3acd3767f3e8c05c638fa` برابر مخزن در `146f52e`؛ پشتیبان و شاخهٔ بازگشتی موجود.
- **HTTP/داده:** `/` و `/shop/` پاسخ `200`؛ شمارش سفارش‌ها در `posts` (نوع `shop_order%`) و `wc_orders` برابر `0`/`0`؛ هیچ پرداخت/پیامک/سفارشی ایجاد نشد.
- **مرورگر زنده (home و shop، `390×844`):** `bamero-a11y.js?ver=1798487468` در `BODY` و `defer=false` بار شد. کشوی بسته: `ariaHidden="true"`، `inert=true`، پشتیبانی ویژگی `inert` تأیید شد؛ axe محدود `aria-hidden-focus` → `violations=[]`، `passes=1`. پیش از Tab فوکوس روی آخرین لینک فوتر `A:موقعیت مغازه روی نقشه گوگل` بود؛ پس از Tab فوکوس به `BODY:رفتن به محتوا…` (skip link) رفت، `inDrawer=false`، `drawerInert=true`، `drawerAriaHidden="true"`. کلیک روی دکمهٔ سبد (`aria-label` شامل «تعداد موارد در سبد خرید: 0. قیمت کل 0 ریال») کشو را باز کرد: `ariaHidden="false"`، `inert=false`، `focusInDrawer=true` (فوکوس روی `BUTTON` داخل کشو). پس از Escape: `ariaHidden="true"`، `inert=true`. `consoleErrors=[]` در هر دو صفحه.
- **axe کامل (باقی‌ماندهٔ شناخته‌شده پیش از استقرار #126/#127):** در home پنج نقض `landmark-banner-is-top-level:1`، `landmark-contentinfo-is-top-level:1`، `landmark-no-duplicate-banner:1`، `landmark-no-duplicate-contentinfo:1`، `landmark-unique:2` (`passes=41`, `incomplete=1`)؛ در shop همان پنج مورد به‌علاوهٔ `heading-order:1` (`passes=43`, `incomplete=1`). این موارد در `main` با PRهای #126/#127 رفع شده‌اند ولی تا استقرار بعدی روی تولید باقی‌اند.

**شواهد/فرمان‌ها:**
- `git -C /var/www/bamero log -1 --format="%H %s"` → `146f52e2518e592516f45f0df26a8e9393553113 fix: keep keyboard focus out of the closed mini-cart drawer via inert (#123)`؛ `git -C /var/www/bamero status --short --branch` → `## main...origin/main`.
- `diff -q /root/backups/bamero-deploy-146f52e-20261228-232106/AFTER.md5 /root/backups/bamero-deploy-146f52e-20261228-232106/REPO.md5` → یکسان؛ `grep -c "No syntax errors" .../php-lint.log` → `40`.
- نتیجهٔ کامل CDP/axe در `/tmp/prod-smoke/deploy-verify-results.json` و `/tmp/prod-smoke/deploy-verify.out` روی سرور (نسخهٔ محلی در `/data/user/0/ai.antigem/files/usr/tmp/opencode/prod-evidence/`).
- `mysql -D bamero -N -e "SELECT COUNT(*) FROM posts WHERE post_type LIKE 'shop_order%'; SELECT COUNT(*) FROM wc_orders;"` → `0` / `0`؛ `curl` زنده → `home=200 shop=200`.

**محدودیت‌ها و وضعیت:** PASS برای استقرار کد `146f52e` و تأیید زندهٔ فقط‌خواندنی اصلاح `inert` در دو صفحهٔ home/shop در `390×844`. نقض‌های landmark و `heading-order` تا استقرار بعدی همچنان روی تولید باز هستند؛ بازبینی دیداری/پیکسلی، صفحه‌خوان واقعی، لمس فیزیکی، زوم ۲۰۰٪، Checkout با پرداخت، Zibal/ملی‌پیامک زنده، drill بازیابی پشتیبان و Lighthouse تولیدی **UNKNOWN** هستند. تولید هنوز روی `146f52e` است و PRهای #124–#127 (شامل redesign و رفع landmark/heading) تا دریافت مجوز جداگانهٔ مالک (D8) مستقر نشده‌اند.

**Recovery:** بازگشت با پشتیبان `/root/backups/bamero-deploy-146f52e-20261228-232106` و HEAD قبلی روی `backup/pre-75fe0a8-20261228-232106` ممکن است؛ پیش از هر بازگردانی باید داده‌های تازهٔ مشتری/سفارش بررسی شوند. بازگردانی دیتابیس پیش‌فرض نیست. تغییر داده‌ای در این استقرار رخ نداده است.

## T-053 — تأیید UI/UX روی `main` `1f6a14c` پس از PRهای #124–#127 و تأیید رفع رگرسیون ۲۴px (2026-12-29)

**Input:** `main` در کامیت `1f6a14c9697ba749e70ac267a796d78320cdc572` (squash merge پروژهٔ PR #127 روی زنجیرهٔ PRهای #124 `3ad36ea`، #125 `920fb66`، #126 `d32b2a6`). گردش‌کار دستی `UIUX Verify` روی `ref=main` با run `52422958525` (ساخته‌شده `2026-12-29T01:10:45Z`) و CI push روی همان SHA با run `52422945397` (ساخته‌شده `2026-12-29T01:10:39Z`) اجرا شد. هیچ دادهٔ تولیدی، سفارش، پرداخت یا پیامک واقعی لمس نشد و تولید روی `146f52e` (T-052) بدون تغییر ماند.

**Action:** اجرای `UIUX Verify` روی `main`، دانلود artifactهای اسکرین‌شات و Lighthouse، بررسی ۲۱ PNG از نظر ابعاد/هش SHA-256/حجم، خواندن JSONهای Lighthouse، مقایسهٔ ابعاد کلیدی با اجراهای #125 (`52381117912`) و #126 (`52382420988`) و بررسی تفاوت پیکسلی اسکرین‌شات‌ها. CI push روی `main` و گیت‌های محلی PR #127 نیز بررسی شدند.

**Expected:** هر دو job `UIUX Verify` موفق شوند؛ ۲۱ PNG یکتای معتبر با ۱۵ دسکتاپ ۱۲۸۰px و ۶ موبایل ۳۹۰px ثبت شوند؛ رگرسیون ۲۴px نوار ابزار shop/search رفع شده و `shots_shop.png`/`shots_search.png` دوباره ۱۶۷۰px و `shots_shop-mobile.png` دوباره ۲۱۰۳px باشند؛ CI push روی `1f6a14c` هر ۷ job را سبز کند.

**Actual:**
- **گیت‌های محلی PR #127:** PHPUnit `Tests: 433, Assertions: 5151, Skipped: 1`؛ PHPCS `89/89`؛ PHPStan `[OK] No errors`؛ `node --test tests/js/*.mjs` ۱۰/۱۰؛ `git diff --check` موفق. CI PR #127 (`52422216684`) هر ۷ job موفق؛ `UIUX Verify` PR #127 (`52422222610`) موفق با ۲۱ PNG یکتا (۳٬۶۶۳٬۵۱۳ بایت) و Lighthouse دسکتاپ 99/100/100/100، موبایل 84/100/100/100.
- **exact-main `UIUX Verify` (`52422958525`):** `conclusion=success`؛ هر دو job «Quality gates (lint, phpcs, phpstan, phpunit)» و «E2E (temp WP+WooCommerce, Playwright, Lighthouse)» موفق؛ artifact `uiux-e2e-screenshots` (ID `18102119468`، ۳٬۴۹۱٬۵۰۵ بایت) شامل ۲۱ PNG با ۲۱ هش SHA-256 متمایز و مجموع ۳٬۶۶۳٬۲۴۷ بایت (۱۵ دسکتاپ ۱۲۸۰px + ۶ موبایل ۳۹۰px)؛ artifact `uiux-e2e-lighthouse` (ID `18101969723`، ۲۸۷٬۱۱۷ بایت).
- **رفع رگرسیون ۲۴px:** ابعاد `shots_shop.png` و `shots_search.png` از ۱۶۹۴px در #126 به **۱۶۷۰px** و `shots_shop-mobile.png` از ۲۱۲۷px به **۲۱۰۳px** بازگشتند؛ اندازهٔ #125 برابر ۱۶۷۰/۱۶۷۰/۲۱۰۳ بود. هش SHA-256 فایل‌های `shots_shop.png` (`627986fd2bc3f526eb273638638844e4ff3998e7ef1eda34fb092559d4189505`) و `shots_shop-mobile.png` (`75c22acb8ace79973a814137f74391ff18b977f5b3e4812dd722443af0daef5f`) در #125، PR #127 و exact-main یکسان است؛ `shots_home.png`/`shots_home-mobile.png`/`shots_checkout.png` بین #126 و #127 بایت‌به‌بایت یکسان‌اند (تفاوت‌های قبلی با #125 ناشی از نویز رندر بین دو اجرا بود)؛ `shots_search.png` با همان ابعاد ۱۶۷۰px تنها ۲۶ ردیف تفاوت جزئی در ناحیهٔ کارت‌ها دارد (بدون جابه‌جایی چیدمان).
- **Lighthouse exact-main:** دسکتاپ 99/100/100/100 (Agentic Browsing 100)؛ FCP 0.7s، LCP 0.7s، TBT 0ms، CLS 0، Speed Index 0.7s، حجم 845 KiB، Server response 60ms. موبایل 83/100/100/100 (Agentic Browsing 100)؛ FCP 3.5s، LCP 3.5s، TBT 0ms، CLS 0، Speed Index 3.5s، حجم 845 KiB، Server response 60ms. (تفاوت ۸۳/۸۴ عملکرد موبایل بین اجراهای CI، نوسان آزمایشگاهی است؛ سه دستهٔ دیگر و Agentic هر دو ۱۰۰ هستند.)
- **CI push روی `main` (`52422945397`):** هر ۷ job موفق: PHP syntax، PHPCS، PHPStan L6، PHPUnit+coverage، JavaScript storefront UX tests، Zibal sandbox smoke، Composer dependency audit.

**Evidence / commands:** UIUX run: https://github.com/mojimoji17/Bamero/actions/runs/52422958525 (`headSha=1f6a14c9697ba749e70ac267a796d78320cdc572`)؛ CI push: https://github.com/mojimoji17/Bamero/actions/runs/52422945397؛ artifactها: `uiux-e2e-screenshots` ID `18102119468` و `uiux-e2e-lighthouse` ID `18101969723`. فایل‌های دانلودشده در `/data/user/0/ai.antigem/files/usr/tmp/opencode/run-main-52422958525/` (خارج از مخزن)؛ artifactهای PR #127 در `run-pr127/`؛ مقایسه با `uiux-125/` و `uiux-126/`. PR #127: https://github.com/mojimoji17/Bamero/pull/127.

**محدودیت‌ها و وضعیت:** این PASS فقط برای **main در `1f6a14c` روی محیط موقت CI با دادهٔ آزمایشی** است. بازبینی دیداری پیکسلی ۲۱ تصویر توسط مالک، آزمون دستی صفحه‌کلید/صفحه‌خوان/لمس فیزیکی/زوم ۲۰۰٪، Checkout با پرداخت/ثبت سفارش، Zibal/ملی‌پیامک زنده، دادهٔ واقعی کاتالوگ و عملکرد/SEO میزبان تولید همچنان **UNKNOWN** هستند. تولید روی `146f52e` مانده و PRهای #124–#127 هنوز مستقر نشده‌اند؛ هر استقرار جدید نیازمند مجوز جداگانهٔ مالک (D8)، پشتیبان‌گیری، `php -l`، smoke و مسیر بازگشت است.

**Recovery:** این بند فقط مستندات/شواهد است و داده‌ای تغییر نداده؛ برای بازگشت کد قالب روی main، کامیت‌های squash `1f6a14c`/`d32b2a6`/`920fb66`/`3ad36ea` قابل revert هستند؛ بازگردانی دیتابیس پیش‌فرض نیست. تولید تغییر نکرده است.

## T-054 — ممیزی جامع امنیت، دسترس‌پذیری، RTL فارسی، واکنش‌گرایی، عملکرد و رگرسیون (2026-12-29)

**ورودی:** شاخهٔ `audit/security-uiux-20261229` از `main` `8d19130` (PR #128) و سه شاخهٔ اصلاح متمرکز از همان مبنا: PR #129 (`fix/coverage-calculator-aria-describedby`، کامیت `bf0dd9c`)، PR #130 (`fix/theme-token-cache-notice`، کامیت `be8cd1b`) و PR #131 (`fix/seo-jsonld-escaping`، کامیت `f82db6f`). تولید روی `main` `146f52e` (T-052) بدون تغییر ماند. ابزارها: PHP `8.5.14`، PHPUnit `11.5.58`، Node `v26.15.1`، PHPCS/PHPStan از `vendor/bin`، GitHub CI و `UIUX Verify`، Chromium `156.0.8078.159` CDP روی سرور تولید با Node `20.19.2`. هیچ سفارش، پرداخت، پیامک، مشتری، فایل/دیتابیس/کانفیگ تولید تغییر نکرد و `composer --version` محلی به‌دلیل امضای خراب PHAR قابل استفاده نبود (ابزارهای `vendor/bin` سالم بودند).

**اقدام:** مرور کد `bamero-auth`، `bamero-zibal`، `bamero-commerce`، قالب `bamero` (۱۴ تمپلیت، ۲ part، ۳ pattern، `functions.php`، `style.css`، `theme.json`، JSها) و تست‌های مرتبط؛ افزودن تست‌های failing-first و اصلاح موارد ایمن در سه PR متمرکز؛ اجرای گیت‌های محلی و CI برای هر PR؛ اجرای دستی `UIUX Verify` روی PR #130؛ اجرای ماتریس فقط‌خواندنی CDP روی تولید در ۸ عرض 320/360/390/414/768/1024/1280/1440px برای ۵ مسیر (`/`، `/shop/`، `/cart/`، `/my-account/`، `/selection-guide/`)؛ ثبت گزارش کامل در `docs/UIUX-AUDIT.md` §9 با رجیستر یافته‌ها AUD-01 تا AUD-19 و ماتریس مسیر/وضعیت/تمپلیت. هیچ merge، deploy، auto-merge یا تغییر تولید انجام نشد.

**انتظار:** تست‌های جدید قبل از اصلاح شکست بخورند و بعد از اصلاح پاس شوند؛ گیت‌های محلی و CI هفت‌گانهٔ هر سه PR سبز باشند؛ `UIUX Verify` روی PR #130 با ۲۱ اسکرین‌شات یکتا و بدون رگرسیون چیدمان/رنگ سبز شود؛ ماتریس ۴۰ حالتهٔ تولید HTTP 200، بدون سرریز افقی، `dir=rtl`، یک `h1` و بدون خطای کنسول بدهد؛ یافته‌های P0/P1 در مرور کد اثبات نشوند؛ یافته‌های نیازمند تصمیم مالک (D3–D8) فقط مستند شوند.

**نتیجهٔ واقعی:**
- **رجیستر یافته‌ها (`docs/UIUX-AUDIT.md` §9.2):** هیچ P0/P1 اثبات نشد (به‌معنای نبود کامل آسیب‌پذیری نیست). ۵ مورد اصلاح‌شده: AUD-01 (P2، PR #129: `aria-describedby` بدون کوتیشن ابتدایی در `StorefrontIntegration.php:182`)، AUD-02 (P3، PR #130: هگز خام `priceColor`/`iconColor` در `parts/header.html:31` که در HTML تولید inline style/fill می‌ساخت)، AUD-03 (P3، PR #130: `Version: 0.7.0` کهنه در `style.css` و رجکس نسخهٔ `bin/make-pot.php` که POT را روی `0.1.0` نگه می‌داشت)، AUD-04 (P3، PR #130: متن خراب اطلاعیهٔ ادمین قفل خرید)، AUD-05 (P3، PR #131: فرار ناقص JSON-LD در `bamero_seo_head()`). موارد باز/تصمیم مالک: AUD-06 (P2، D7: نادیده گرفتن خروجی `save()` در `WooOrderGatewayAdapter::save_track_id()` خط ۱۹۹)، AUD-07 (P3: نبود redaction دفاعی در `WcAuditLogger`)، AUD-08 (P3، D7: سهمیهٔ مشترک ۲۰/سفارش/۶۰ثانیهٔ callback زابل)، AUD-09 (P2/P3، D7: M-06 inquiry و M-07 timeout 30s)، AUD-10 (P2، D3/D6: `/sitemap_index.xml` 404 در برابر `/wp-sitemap.xml` 200)، AUD-11 (P2، D6: staging/monitoring/offsite/restore drill/Search Console نامعلوم)، AUD-12 (P3، D4/D5: مهاجرت فونت و بازبینی پیکسلی)، AUD-13 (P3: بدهی CSS)، AUD-14 (P3، D7: تولید بدون option ملی‌پیامک و با Zibal غیرفعال). AUD-15 تا AUD-19 شواهد تأییدشده‌اند (واکنش‌گرایی تولید، RTL منبع، امنیت auth/zibal، CWV آزمایشگاهی در برابر میدانی نامعلوم).
- **تست‌های failing-first و گیت‌های محلی PR #129 (`bf0dd9c`):** `StorefrontIntegrationTest` جدید پیش از اصلاح با خروجی `aria-describedby=bamero-coverage-7-coverage-note"` شکست خورد و پس از اصلاح پاس شد. `php vendor/bin/phpunit --testsuite unit` → `Tests: 434, Assertions: 5154, Skipped: 1` (exit 0)؛ `php vendor/bin/phpcs -q` exit 0؛ `php vendor/bin/phpstan analyse --no-progress --memory-limit=1G` → `[OK] No errors` exit 0 (فقط هشدار بارگذاری `.so` مربوط به محیط)؛ `node --test tests/js/*.mjs` → ۱۰/۱۰ pass exit 0؛ `php -l StorefrontIntegration.php` بدون خطا؛ `git diff --check` exit 0. CI PR #129 (run `52527529211`، head `bf0dd9c`) → هر ۷ job موفق (`success`).
- **PR #130 (`be8cd1b`):** تست‌های جدید `ThemeDesignSystemTest` پیش از اصلاح شکست خوردند (هگز خام در `parts/header.html`، نبود قوانین token برای `.wc-block-mini-cart__amount`/`.wc-block-mini-cart__icon path`، نسخهٔ `0.7.0` در برابر `0.8.0`، متن خراب اطلاعیه) و تست `ThemeStructureTest` همگامی POT با نسخهٔ قالب پس از اصلاح `bin/make-pot.php` پاس شد؛ `php bin/make-pot.php` → `Wrote wp-content/themes/bamero/languages/bamero.pot (18 strings)` و `Project-Id-Version: Bamero 0.8.0`. `php vendor/bin/phpunit --testsuite unit` → `Tests: 437, Assertions: 5183, Skipped: 1` exit 0؛ PHPCS exit 0؛ PHPStan `[OK] No errors` exit 0؛ JS ۱۰/۱۰ exit 0؛ `php -l` روی `functions.php`، `bin/make-pot.php`، `ThemeDesignSystemTest.php`، `ThemeStructureTest.php` بدون خطا؛ `git diff --check` exit 0. CI PR #130 (run `52528098376`، head `be8cd1b`) → هر ۷ job موفق.
- **PR #131 (`f82db6f`):** تست `test_seo_head_jsonld_escapes_script_breakout_sequences` پیش از اصلاح با نام سایت `Bamero <!-- </script>...` بر `assertStringNotContainsString('<!--', ...)` شکست خورد و پس از افزودن `JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT` پاس شد. `php vendor/bin/phpunit --testsuite unit` → `Tests: 434, Assertions: 5157, Skipped: 1` exit 0؛ PHPCS exit 0؛ PHPStan `[OK] No errors` exit 0؛ JS ۱۰/۱۰ exit 0؛ `php -l` روی `functions.php`، `wp-stubs.php`، `ThemeBootstrapTest.php` بدون خطا؛ `git diff --check` exit 0. CI PR #131 (run `52528488392`، head `f82db6f`) → هر ۷ job موفق.
- **`UIUX Verify` روی PR #130 (run `52528504180`، head `be8cd1b5d4b1cd1c9a23c0bc1ce768b90189cc56`):** تلاش اول (attempt 1) با وجود موفقیت job «Quality gates» در job «E2E» به‌دلیل خطای زیرساختی سرور PHP داخلی (`page.goto: net::ERR_EMPTY_RESPONSE at http://127.0.0.1:8888/`، سه retry و سپس `SCREENSHOT-TEST-FAILED: 2 assertion(s)` و Lighthouse با `Chrome prevented page load with an interstitial`) شکست خورد؛ `gh run rerun 52528504180 --failed` در attempt 2 (شروع `2026-12-29T13:19:52Z`، پایان `13:22:49Z`) هر دو job را موفق کرد. artifact `uiux-e2e-screenshots` (ID `18148003132`، ۳٬۴۹۱٬۱۰۰ بایت) شامل ۲۱ PNG یکتا با ۲۱ هش SHA-256 متمایز و مجموع ۳٬۶۶۳٬۵۱۳ بایت (۱۵ دسکتاپ ۱۲۸۰px + ۶ موبایل ۳۹۰px). **۲۰ اسکرین‌شات از ۲۱ تصویر بایت‌به‌بایت با T-053 (`1f6a14c`) یکسان‌اند** (`shots_shop.png`/`shots_shop-mobile.png` ۱۶۷۰/۲۱۰۳px و همچنین home/cart/product/search/404 و ...)؛ تنها `shots_checkout.png` با همان ابعاد ۱۲۸۰×۱۹۸۸ و اندازهٔ ۱۸۹٬۵۲۰ در برابر ۱۸۹٬۲۵۴ بایت تفاوت جزئی رندر دارد. Lighthouse دسکتاپ 99/100/100/100 (Agentic 100؛ FCP/LCP 0.7s، TBT 0، CLS 0، SI 0.7s، SRT 70ms، 845 KiB)؛ موبایل 84/100/100/100 (Agentic 100؛ FCP/LCP 3.5s، TBT 0، CLS 0، SI 3.5s، SRT 70ms، 845 KiB)؛ artifact `uiux-e2e-lighthouse` (ID `18148007997`، ۲۸۷٬۲۵۴ بایت).
- **ماتریس فقط‌خواندنی تولید (deployed `146f52e`، Chromium 156 CDP، T-054):** ۴۰/۴۰ ردیف (۵ مسیر × ۸ عرض 320/360/390/414/768/1024/1280/1440px) HTTP `200`؛ `docOverflow=false` در همه؛ `offenderCount=0`؛ `dir=rtl` در همه؛ `h1Count=1` در همه؛ `consoleErrors=0` و `exceptions=0` در همه؛ کشوی بستهٔ سبد خرید در ۳۲/۳۲ ردیفی که وجود داشت `aria-hidden=true` و `inert=true` داشت؛ `/shop/` در ۳۹۰ و ۱۲۸۰ هر دو ۱۲ کارت محصول داشت. اسکرین‌شات/تغییر تولیدی ساخته نشد؛ فقط GETهای فقط‌خواندنی و JSON نتیجه در `/tmp/prod-smoke/audit-responsive-results.json` روی سرور (نسخهٔ محلی: `/data/user/0/ai.antigem/files/usr/tmp/opencode/audit-20261229/audit-responsive-results.json`).
- **بازبینی فقط‌خواندنی پایان ممیزی تولید:** `git -C /var/www/bamero log -1 --format="%H %s"` → `146f52e2518e592516f45f0df26a8e9393553113 fix: keep keyboard focus out of the closed mini-cart drawer via inert (#123)` و `git status --short --branch` → `## main...origin/main` (clean)؛ `md5sum` زندهٔ `style.css` `c8a76d89bff010c96b3832ad802ed330` و `functions.php` `0ad89c72eae3acd3767f3e8c05c638fa` مطابق T-052؛ شمارش سفارش‌ها در `posts`/`wc_orders` همچنان `0`/`0`؛ `curl` زندهٔ `https://bamero.ir/` و `/shop/` → `home=200`، `shop=200`. هیچ merge/deploy یا نوشتن در تولید رخ نداد.
- **وضعیت انتشار:** PRهای #129، #130 و #131 باز و بررسی‌شده‌اند و توسط این ممیزی merge یا deploy نشدند؛ PR مستندات این ممیزی (شاخهٔ `docs/audit-20261229-report`) فقط `docs/UIUX-AUDIT.md` §9، `docs/TEST-EVIDENCE.md` T-054، `docs/RELEASE-GATES.md` و `CHANGELOG.md` را به‌روزرسانی می‌کند. `main` همچنان `8d19130` و تولید همچنان `146f52e` است.

**شواهد/فرمان‌ها:**
- `gh pr list --state open --json number,title,headRefName` → PRهای #129/#130/#131؛ `gh pr checks 129|130|131` → همهٔ jobهای CI `pass` (CodeRabbit `skipping`).
- `gh run list --branch <branch> --json databaseId,headSha,status,conclusion` → #129 `52527529211` (`bf0dd9c`)، #130 `52528098376` (`be8cd1b`)، #131 `52528488392` (`f82db6f`) هر سه `completed/success`.
- `gh workflow run uiux-verify.yml --ref fix/theme-token-cache-notice` → run `52528504180`; attempt 1 شکست زیرساختی E2E (لاگ در `/data/user/0/ai.antigem/files/usr/tmp/opencode/uiux-130-failed.log`)؛ `gh run rerun 52528504180 --failed` → attempt 2 `success` (لاگ‌ها و artifactها در `/data/user/0/ai.antigem/files/usr/tmp/opencode/uiux-130/`).
- اسکریپت ماتریس تولید روی سرور: `/tmp/prod-smoke/audit-responsive.mjs` (خارج از مخزن/تولید)؛ خروجی JSON محلی در `/data/user/0/ai.antigem/files/usr/tmp/opencode/audit-20261229/audit-responsive-results.json`؛ ۴۰ ردیف، همه ۲۰۰.
- `git status --short --branch` روی شاخهٔ مستندات → فقط تغییرات `CHANGELOG.md`، `docs/UIUX-AUDIT.md`، `docs/RELEASE-GATES.md`، `docs/TEST-EVIDENCE.md`؛ `git diff --check` exit 0.

**محدودیت‌ها و وضعیت:** PASS برای گیت‌های محلی/CI سه PR، `UIUX Verify` PR #130 در attempt 2، و ماتریس فقط‌خواندنی واکنش‌گرایی تولید در ۸ عرض/۵ مسیر. شکست attempt 1 یک ناپایداری زیرساختی runner/PHP داخلی بود نه شکست محصول (هیچ اسکرین‌شاتی در attempt 1 گرفته نشد). **UNKNOWN:** بازبینی پیکسلی انسانی ۲۱ تصویر (D5)، صفحه‌خوان/کیبورد/زوم ۲۰۰٪/لمس فیزیکی، Checkout با پرداخت/سفارش واقعی، Zibal/ملی‌پیامک زنده (D7)، staging/monitoring/offsite/restore drill/Search Console (D6)، CWV میدانی، Lighthouse تولید، و تأیید زندهٔ اصلاحات #124–#127 و #129–#131 روی تولید تا استقرار جداگانهٔ D8. توصیه‌های AUD-06 تا AUD-11 بدون مجوز مالک اعمال نشدند؛ `AUD-12` فونت فقط گزارش است؛ `AUD-10` تصمیم D3 است.

**Recovery:** این بند فقط مستندات/شواهد است و داده‌ای تغییر نداده؛ برای بازگشت تغییرات کد، کامیت‌های `bf0dd9c`/`be8cd1b`/`f82db6f` قابل revert هستند. تولید تغییر نکرده و روی `146f52e` است؛ بازگردانی دیتابیس پیش‌فرض نیست.

## T-055 — رفع سه نقص واقعی RTL/کنتراست/فیلتر قیمت در PR #133 و تأیید UIUX (2026-12-29)

**ورودی:** شاخهٔ متمرکز `fix/theme-rtl-visual-defects` (PR #133، کامیت `b1c966a9291dc3352256c7a76b6787c469468bfd`) از `main` `8d19130`؛ تولید روی `146f52e` بدون تغییر. اجرای دستی `UIUX Verify` با run `52539027877` (head `b1c966a`) روی همین شاخه و run CI `52538891464`. ابزارها: PHP `8.5.14`، PHPUnit `11.5.58`، Node `v26.15.1`، Chromium 156 CDP روی میزبان تولید (فقط GET و تزریق CSS در DOM، بدون نوشتن) و artifactهای CI.

**اقدام:** سه تست failing-first در `ThemeDesignSystemTest` برای (۱) کنتراست چیپ‌های تماس فوتر، (۲) گرید فیلتر قیمت فروشگاه و (۳) جای‌گذاری منطقی badge سبد خرید در RTL نوشته شد؛ سپس سه اصلاح CSS کمینه در `style.css` اعمال شد: `.bamero-contact-icon` با متن `var(--wp--preset--color--base)` و پس‌زمینهٔ `rgba(255,255,255,0.14)` (hover ‎0.18)، افزودن `grid-template-areas` دوستونی به `.wc-block-product-filter-price-slider__content`، و فاصله‌های منطقی برای `.wp-block-woocommerce-mini-cart .wc-block-mini-cart__badge`. پیش از اصلاح، اندازه‌گیری زندهٔ فقط‌خواندنی روی تولید انجام و سپس با تزریق CSS همان اصلاحات شبیه‌سازی شد. اجرای `UIUX Verify` روی PR #133 انجام و ۲۱ اسکرین‌شات/Lighthouse بررسی شد. بررسی فقط‌خواندنی پشتیبان‌ها نیز تکرار شد.

**انتظار:** سه تست جدید پیش از اصلاح شکست بخورند و پس از اصلاح پاس شوند؛ گیت‌های محلی و CI هفت‌گانهٔ PR #133 سبز باشند؛ `UIUX Verify` با ۲۱ PNG یکتا و ابعاد بدون تغییر رگرسیونی سبز شود؛ شبیه‌سازی زندهٔ CSS در تولید گرید قیمت را دوستونی، ورودی‌ها را هم‌عرض، badge را بدون هم‌پوشانی با مبلغ و چیپ‌های فوتر را سفید/۱۴٪ نشان دهد؛ هیچ نوشتن تولیدی رخ ندهد.

**نتیجهٔ واقعی:**
- **تست‌های failing-first:** هر سه تست پیش از اصلاح شکست خوردند (`3 failures`: نبود `color: var(--wp--preset--color--base)`/پس‌زمینهٔ سفید در `.bamero-contact-icon`، نبود `grid-template-areas` دوستونی، نبود override منطقی badge) و پس از اصلاح `OK (3 tests, 17 assertions)`. کل `phpunit --testsuite unit` → `Tests: 435, Assertions: 5166, Skipped: 1` (exit 0)؛ PHPCS exit 0؛ PHPStan `[OK] No errors` exit 0 (فقط هشدار محیطی `.so`)؛ `node --test tests/js/*.mjs` ۱۰/۱۰؛ `git diff --check` exit 0. CI PR #133 (run `52538891464`) هر ۷ job موفق از جمله `Zibal sandbox smoke (request -> verify -> inquiry)`.
- **اندازه‌گیری زندهٔ فقط‌خواندنی روی تولید `146f52e` (قبل از تزریق):** در `/shop/` دسکتاپ 1280px گرید `.wc-block-product-filter-price-slider__content` برابر `0px 0px 214.8px` و عرض ورودی‌های min/max برابر `16.4px`/`214.8px` بود؛ در RTL badge سبد خرید با مبلغ هم‌پوشانی داشت (دسکتاپ ۲٫۳px، موبایل ۳۹۰px برابر ۲٫۶px) و چیپ‌های تماس فوتر با `rgb(201,162,39)` روی `rgba(138,90,0,0.08)` حدود **2.99:1** کنتراست داشتند (`--bamero-gold-ink` در main روی همان چیپ ≈ **1.22:1**). پس از تزریق CSS اصلاحی در DOM: گرید به `111.4px 111.4px` و ورودی‌ها به `111.4px/111.4px` رسیدند (`scrollWidth` بدون تغییر 1265)؛ `badgeOverlapsAmount=false` با `scrollWidth=390` در موبایل؛ چیپ‌های فوتر `rgb(255,255,255)` روی `rgba(255,255,255,0.14)` با ارتفاع بدون تغییر 40.5px و کنتراست محاسبه‌شده **5.11:1** (hover ‎0.18 = **4.65:1**) شدند.
- **`UIUX Verify` روی PR #133 (`52539027877`، head `b1c966a9291dc3352256c7a76b6787c469468bfd`):** هر دو job «Quality gates» و «E2E» موفق (`conclusion=success`). artifact `uiux-e2e-screenshots` (ID `18151514436`، ۳٬۵۰۶٬۴۸۱ بایت) شامل **۲۱ PNG** با ۲۱ هش SHA-256 متمایز و مجموع ۳٬۶۷۹٬۳۷۱ بایت (۱۵ دسکتاپ 1280px + ۶ موبایل 390px)؛ **ابعاد هر ۲۱ تصویر دقیقاً برابر اجرای T-054/PR #130 است** (از جمله `shots_shop.png` ۱۶۷۰px، `shots_shop-mobile.png` ۲۱۰۳px، `shots_home.png` ۳۱۱۳px، `shots_checkout.png` ۱۹۸۸px) یعنی هیچ جابه‌جایی ارتفاعی ایجاد نشد. هش‌ها به‌دلیل تغییر استایل فوتر در همهٔ صفحات، ردیف فیلتر قیمت در shop و badge سبد خرید در mobile متفاوت‌اند. بازبینی تصویری: در `shots_shop.png` هر دو ورودی قیمت کامل و هم‌عرض دیده می‌شوند؛ در `shots_my-account-mobile.png` badge روی گوشهٔ آیکن سبد و بدون هم‌پوشانی با مبلغ است؛ چیپ‌های تماس فوتر در `shots_home.png`/`shots_my-account-mobile.png` سفید و خوانا هستند. Lighthouse دسکتاپ **99/100/100/100** (Agentic 100؛ FCP/LCP 0.7s، TBT 0، CLS 0، SI 0.7s، SRT 80ms، 845 KiB) و موبایل **84/100/100/100** (Agentic 100؛ FCP/LCP 3.5s، TBT 0، CLS 0، SI 3.5s، SRT 70ms، 845 KiB)؛ artifact `uiux-e2e-lighthouse` (ID `18153140258`، ۲۸۸٬۳۵۷ بایت).
- **بررسی فقط‌خواندنی پشتیبان/بازیابی:** `sha256sum -c SHA256SUMS.txt` در `/root/backups/bamero-20261216-235252` هر سه فایل `db.sql` (۵۷۲٬۵۵۳ بایت، ۵۰ جدول، dump تاریخ 2026-12-16)، `site-files.tar.gz` و `server-config.tar.gz` را `OK` کرد و `tar -tzf site-files.tar.gz` سالم بود. با این حال هیچ backup زمان‌بندی‌شدهٔ DB، نسخهٔ offsite یا restore drill اجراشده‌ای یافت نشد؛ جدیدترین SQL یافت‌شده در `/root/backups` مربوط به 2026-12-20 است (`bamero-content-20261220-121058/db-before.sql`، ۱٬۲۰۴٬۵۲۵ بایت) و پیش از استقرارهای 2026-12-27/28 است. هیچ فایل/DB/تنظیمات تولید تغییر نکرد.

**شواهد/فرمان‌ها:**
- تست‌ها: `php vendor/bin/phpunit --filter 'test_footer_contact_chips_use_light_text_on_dark_footer|test_shop_price_filter_inputs_are_not_collapsed_by_core_three_column_areas|test_mini_cart_badge_uses_logical_offsets_so_rtl_does_not_overlap_subtotal'` → پیش از اصلاح `3 failures`، پس از اصلاح `OK (3 tests, 17 assertions)`؛ `php vendor/bin/phpunit --testsuite unit` → `Tests: 435, Assertions: 5166, Skipped: 1`.
- CI/UIUX: PR #133 https://github.com/mojimoji17/Bamero/pull/133؛ CI run `52538891464`؛ `gh workflow run uiux-verify.yml --ref fix/theme-rtl-visual-defects` → run `52539027877`؛ artifactها در `/data/user/0/ai.antigem/files/usr/tmp/opencode/uiux-133/` (خارج از مخزن).
- CDP فقط‌خواندنی روی سرور تولید: `/tmp/prod-smoke/verify-geom.mjs` (قبل)، `verify-fixes.mjs` (شبیه‌سازی اصلاح)، `verify-bg.mjs` (پس‌زمینه/کنتراست) و خروجی‌های `/tmp/prod-smoke/verify-*.out`؛ کپی محلی اسکریپت‌ها در `/data/user/0/ai.antigem/files/usr/tmp/opencode/verify-*.mjs`.
- پشتیبان: `sha256sum -c SHA256SUMS.txt` → `db.sql: OK`, `site-files.tar.gz: OK`, `server-config.tar.gz: OK`; `grep -c '^CREATE TABLE' db.sql` → `50`; `tail -5 db.sql` → `Dump completed on 2026-12-16 23:52:52`; `crontab -l`/`systemctl list-timers` هیچ job پشتیبان‌گیری بامرو نشان نداد.

**محدودیت‌ها و وضعیت:** PASS برای تست‌ها، CI هفت‌گانهٔ PR #133، `UIUX Verify` و شبیه‌سازی فقط‌خواندنی اصلاحات روی تولید. **UNKNOWN:** بازبینی پیکسلی/صفحه‌خوان/زوم ۲۰۰٪/لمس فیزیکی (D5)، اجرای واقعی فیلتر قیمت با تعامل کاربر، تأیید زندهٔ اصلاحات #133 (و #124–#127/#129–#131) روی تولید تا استقرار جداگانهٔ D8، offsite backup/restore drill (D6)، Zibal/ملی‌پیامک زنده (D7). تولید همچنان روی `146f52e` است و هیچ PRای merge/deploy نشد.

**Recovery:** این بند فقط مستندات/شواهد است؛ تغییرات کد در PR #133 (`b1c966a`) فقط `style.css` و تست واحد را تغییر داده و با revert همان کامیت قابل بازگشت است. هیچ داده یا تنظیمات تولیدی تغییر نکرده؛ بازگردانی دیتابیس پیش‌فرض نیست.

## T-056 — استقرار تولید `main` `e343ee4` و تکمیل نقشه سایت/سئو/GEO (2026-12-29)

**ورودی:** `main` در `e343ee448339d192a17fe05c9cc08f61828ea079` (نتیجهٔ ادغام squash پنج PR #129، #130، #131، #133 و #132). تولید پیش از این روی `146f52e` (T-052) بود. مالک ادغام و استقرار را مجاز کرد. هیچ سفارش، پرداخت، پیامک یا داده مشتری تغییر نکرد.

**اقدام:** ادغام squash پنج PR با CI سبز؛ انتظار برای CI push روی `main` `e343ee4` (run `52562577723`، هر ۷ job موفق)؛ استقرار روی `/var/www/wordpress` با کپی قالب `bamero` و پلاگین `bamero-commerce` از `/var/www/bamero`، هم‌زمان‌سازی `bamero-auth`/`bamero-zibal` (بدون تفاوت)، حذف قالب فرزندی کهنهٔ `bamero-child` مطابق ADR-003 (با پشتیبان)، `chown www-data:www-data` و reload سرویس `php8.4-fpm`؛ پاک‌سازی کش fastcgi nginx؛ افزودن `llms.txt` برای GEO؛ بازبینی زنده با CDP و بررسی نقشه سایت/سئو.

**انتظار:** استقرار موفق؛ بازبینی زنده بدون خطا؛ نقشه سایت کامل و قابل کشف؛ سئو با داده ساخت‌یافته کافی؛ GEO با `llms.txt`؛ سفارش‌ها 0/0 بمانند.

**نتیجهٔ واقعی:**
- **استقرار:** `/var/www/bamero` به `e343ee4` به‌روز شد؛ قالب و `bamero-commerce` کپی و md5 برابر runtime و repo (`style.css` `7424b6b3…`، `StorefrontIntegration.php` `cdd08c09…`)؛ `bamero-auth`/`bamero-zibal` بدون تفاوت؛ `bamero-child` حذف شد (پشتیبان در `/root/backups/bamero-deploy-e343ee4-20261229-195406/theme-bamero-child`)؛ `php8.4-fpm` reload و active؛ `php -l` روی ۹ فایل PHP بدون خطا. پشتیبان کامل در `/root/backups/bamero-deploy-e343ee4-20261229-195406`.
- **بازبینی زنده (CDP Chromium 156):** ۶ ترکیب `/`، `/shop/`، `/my-account/` × 1280 و 390 همگی `dir=rtl`، یک `h1`، بدون سرریز افقی، صفر خطای کنسول. اصلاحات #133 زنده تأیید شد: چیپ‌های تماس فوتر `rgb(255,255,255)` روی `rgba(255,255,255,0.14)`؛ فیلتر قیمت فروشگاه دسکتاپ `111.4px + 111.4px` با هر دو ورودی min/max قابل استفاده (موبایل `177px + 177px`)؛ badge سبد خرید بدون هم‌پوشانی. نسخهٔ قالب `style.css?ver=0.8.0` enqueue شد.
- **نقشه سایت (D3):** provider استاندارد = نقشه سایت core وردپرس. `/wp-sitemap.xml` → 200 با سه sub-sitemap (`posts-page`، `posts-product`، `taxonomies-product_cat`) همه 200؛ `robots.txt` همان را `Sitemap:` معرفی می‌کند. `/sitemap_index.xml` (Rank Math) هنوز 404 اما مسیر کشف نیست و زیان‌بار نیست.
- **سئو:** صفحهٔ محصول داده ساخت‌یافتهٔ کامل دارد: `Product`، `AggregateOffer`، `BreadcrumbList`، `Organization`، `WebSite`، `SearchAction`، `ContactPoint`، `PostalAddress` (JSON-LD، hex-escaped پس از #131). meta description/canonical/OG موجود.
- **GEO:** `https://bamero.ir/llms.txt` → 200 (`text/plain`) با معرفی فارسی فروشگاه، صفحات کلیدی و اطلاعات فنی.
- **داده:** سفارش‌ها `0/0`؛ هیچ سفارش/پرداخت/پیامکی ساخته نشد.

**شواهد/فرمان‌ها:** ادغام `gh pr merge … --squash --delete-branch`؛ CI main `gh run watch 52562577723` → ۷/۷ success؛ استقرار `cp -a` + `chown -R www-data:www-data` + `systemctl reload php8.4-fpm` + `md5sum` برابر؛ بازبینی `/tmp/prod-smoke/review-deploy.mjs` (CDP)؛ نقشه سایت `curl /wp-sitemap.xml` + sub-sitemaps → 200 و `curl /robots.txt` → `Sitemap: …/wp-sitemap.xml`؛ سئو `curl` صفحهٔ محصول → grep `@type`؛ GEO `curl https://bamero.ir/llms.txt` → `200 text/plain`.

**محدودیت‌ها و وضعیت:** PASS برای استقرار `e343ee4`، بازبینی زنده، نقشه سایت core کامل، سئو با داده ساخت‌یافته و GEO `llms.txt`. **UNKNOWN/مالک‌محور:** offsite backup و restore drill (D6)؛ پیکربندی زندهٔ Zibal/Melipayamak و credential‌ها (D7)؛ بازبینی پیکسلی انسانی/assistive-tech (D5)؛ Search Console/CrUX (D6). `/sitemap_index.xml` 404 یک artifact جزئی Rank Math است و مانع نیست.

**Recovery:** بازگشت به `146f52e` با پشتیبان `/root/backups/bamero-deploy-e343ee4-20261229-195406` و شاخهٔ `backup/pre-e343ee4-…` ممکن است؛ پیش از بازگردانی داده‌های تازهٔ مشتری/سفارش بررسی شوند. بازگردانی دیتابیس پیش‌فرض نیست. `llms.txt` یک فایل ایستا است و با حذف آن قابل برگشت است.

## T-057 — استقرار اصلاح Canonical فروشگاه با فیلتر رسمی Rank Math (PR #135، `main` `9e86273`، 2026-12-30)

**ورودی:** `main` در `9e862736a138fa7d7c9c5154928e1d9607c55f10` (نتیجهٔ squash PR #135). پیش از این استقرار، runtime تولید نسخهٔ میانی چاپ دستی canonical را داشت که روی `/shop/` آدرس اشتباه محصول چاپ می‌کرد و canonicalها را در صفحات singular دو برابر می‌کرد؛ `main` نیز روی `e70125d` (همان چاپ دستی) بود.

**علت واقعی (تشخیص فقط‌خواندنی روی تولید):** frontend رنک‌مث اصلاً اجرا نمی‌شد: `RankMath::instantiate()` در `rank-math.php:302` به‌خاطر `Registration->invalid` برمی‌گشت (نه اتصال rankmath.com، نه `rank_math_registration_skip`، نه ثابت `RANK_MATH_REGISTRATION_SKIP`؛ rankmath.com از این سرور 403 می‌دهد). در نتیجه `Frontend`/`Head` ساخته نمی‌شدند، `rank_math/head` هرگز اجرا نمی‌شد (با mu-plugin تشخیصی موقت: صفر callback روی این اکشن و فیلتر هرگز صدا زده نشد) و تنها canonicalهای موجود از هستهٔ وردپرس (`rel_canonical`، فقط singular/front) می‌آمد؛ بنابراین آرشیو Shop بدون canonical بود. ماژول‌های `rank_math_modules` هنگام فعال‌شدن frontend نیز مشکل‌ساز شدند: `sitemap` با `wp_sitemaps_enabled=false` نقشهٔ هسته را غیرفعال می‌کرد (نقض D3) و `redirections` با جداول ناموجود (`rank_math_redirections*`) خطای دیتابیس روی هر درخواست می‌داد و روی صفحهٔ محصول 502 (`upstream sent too big header`) ساخت.

**اقدام:** PR #135 (یک تابع در `wp-content/themes/bamero/functions.php`): فیلتر رسمی `rank_math/frontend/canonical` فقط وقتی مقدار RM خالی است و `is_shop()` برقرار است، `wc_get_page_permalink( 'shop' )` را برمی‌گرداند؛ صفحه‌بندی با `get_pagenum_link( paged )` خودارجاع می‌ماند؛ سایر صفحات بدون تغییر. ۶ تست واحد `ThemeCanonicalFilterTest` + stubهای `is_shop`/`wc_get_page_permalink`/`get_query_var`/`get_pagenum_link` (پس از افت coverage CI به 94.85% در run `52624926587`). CI نهایی: run `52628148003` → ۷/۷ سبز؛ merge squash → `9e86273`. تنظیمات سرور: افزودن `define( 'RANK_MATH_REGISTRATION_SKIP', true );` به `wp-config.php` (مکانیزم رسمی خود افزونه) و کاهش `rank_math_modules` از `sitemap,woocommerce,schema,redirections` به `woocommerce,schema` (حذف `sitemap` برای حفظ D3؛ حذف `redirections` به‌خاطر جداول ناموجود؛ ۰ قانون redirect). بافر fastcgi nginx موقتاً بزرگ شد و سپس کانفیگ اصلی بازگردانده شد.

**استقرار:** پشتیبان `/root/backups/bamero-deploy-9e86273-20261230-020409` (قالب، پلاگین‌ها، `wp-config.php.bak`، `rank_math_modules.before.txt`، OLD/NEW SHA)؛ کپی `functions.php` از `/var/www/bamero` به runtime؛ md5 برابر (`0b80f9cf23f9061a86b18d270d707392`)؛ `php -l` سالم؛ `chown www-data`؛ `systemctl reload php8.4-fpm`؛ پاک‌سازی `/var/cache/nginx/bamero`؛ `systemctl reload nginx`.

**نتیجهٔ واقعی (HTML زنده، 2026-12-30):**
- `/` → 200، یک canonical = `https://bamero.ir/`
- `/shop/` → 200، یک canonical = `https://bamero.ir/shop/` (از `wc_get_page_permalink('shop')`)
- `/product/…/` → 200، یک canonical = URL خود محصول
- `/product-category/paint-coating/` → 200، یک canonical = URL خود دسته
- `/shop/page/2/` → 404 (`noindex, follow`) چون ۱۲ محصول در یک صفحه است؛ منطق paged برای آینده آماده است
- `/about-bamero/` → 200، یک canonical = `https://bamero.ir/about-bamero/`
- `/wp-sitemap.xml` 200، `/sitemap_index.xml` 404، `/robots.txt` 200، سفارش‌ها `0/0`.
- عوارض جانبی فعال‌شدن Rank Math (تکرار description/og/twitter، عنوان Home از قالب RM) در T-058 رفع شد.

**محدودیت‌ها و وضعیت:** PASS برای canonical همهٔ نماها. عوارض جانبی frontend رنک‌مث در همان روز با T-058 پاک‌سازی شد. **UNKNOWN/مالک‌محور:** D5 (بازبینی انسانی/assistive-tech)، D6 (بکاپ خارجی/restore drill و Search Console)، D7 (زیبال/ملی‌پیامک زنده).

**Recovery:** revert PR #135 یا بازگردانی `functions.php` از پشتیبان؛ حذف خط `RANK_MATH_REGISTRATION_SKIP` از `wp-config.php` frontend رنک‌مث را به حالت قبلی برمی‌گرداند؛ `sitemap` را فقط در صورت تغییر تصمیم D3 و از پنل Rank Math برگردانید.

## T-058 — حذف تکرار متادیتای Rank Math و قالب (PR #136، `main` `444f6c9`، 2026-12-30)

**ورودی:** `main` در `444f6c9b6719ef8c40e735173e6ee2ecdb55c229` (نتیجهٔ squash PR #136). پیش از آن در HTML زنده (کش تازه) description در Shop/Product/Category/Page دو بار (قالب + RM) و در Home فقط از قالب بود؛ `og:locale/type/site_name/title/description/url` همه‌جا دو بار، `og:image` در Product دو بار و در Shop تصویر اشتباه اولین محصول از قالب، و `twitter:card/title/description` دو بار (قالب `summary` در برابر `summary_large_image` رنک‌مث).

**اقدام:** فقط `wp-content/themes/bamero/functions.php` و تست‌ها: `bamero_seo_head()` دیگر meta description و og:* و twitter:* چاپ نمی‌کند و فقط `google-site-verification` و گراف JSON-LD (Organization/WebSite) را نگه می‌دارد؛ جای خالی از فیلترهای رسمی RM پر می‌شود: `rank_math/frontend/description` ← `bamero_meta_description()` فقط وقتی مقدار RM خالی است؛ `rank_math/opengraph/facebook/image` و `rank_math/opengraph/twitter/image` ← `assets/logo/og-image.png` فقط وقتی RM تصویری ندارد. فیلتر canonical از PR #135 دست‌نخورده ماند. تست‌های `ThemeBootstrapTest` به‌روز/اضافه شدند (چاپ‌نکردن متای متعلق به RM، رفتار pass-through و fallback فیلترها، گارد منبع). CI: run `52637973661` → ۷/۷ سبز؛ merge squash → `444f6c9`.

**استقرار:** پشتیبان `/root/backups/bamero-deploy-444f6c9-20261230-030629`؛ md5 repo == runtime (`99727f45dc0071d676749d5762da1cae`)؛ `php -l` سالم؛ `chown www-data`؛ reload `php8.4-fpm`؛ پاک‌سازی کش nginx؛ reload `nginx`.

**نتیجهٔ واقعی (HTML زنده، 2026-12-30):** در هر پنج نمای Home، Shop، Product، Category و `/about-bamero/` هر یک از این تگ‌ها **دقیقاً یک بار**: `description`، `google-site-verification`، `og:locale`، `og:type`، `og:site_name`، `og:title`، `og:description`، `og:url`، `og:image`، `twitter:card` (اکنون `summary_large_image`)، `twitter:title`، `twitter:description`، `twitter:image`. `og:image` در Home/Shop/Category/Page تصویر برند و در Product تصویر شاخص محصول است. canonical همچنان دقیقاً یکی و صحیح در هر نما؛ JSON-LD دست‌نخورده (گراف قالب + BreadcrumbList رنک‌مث + Product کامل با `offers/AggregateOffer`). `/wp-sitemap.xml` 200، `/sitemap_index.xml` 404، `/robots.txt` 200، `/cart/` و `/my-account/` 200، سفارش‌ها `0/0`. دو خط تازهٔ error log مربوط به اسکنرهای خارجی بود (directory index روی uploads → 403؛ `GET /payment/index.php` → Primary script unknown)، نه تغییر کد.

**محدودیت‌ها و وضعیت:** PASS. هیچ تنظیم RM یا عنوان/robots/اسکیما تغییر نکرد.

**Recovery:** revert تک‌کامیت یا بازگردانی `functions.php` از پشتیبان + reload php-fpm + پاک‌سازی کش.

## T-059 — بررسی نهایی آمادگی انتشار و پاکسازی Production روی `main` `444f6c9` (2026-12-30)

**ورودی:** `main` = `origin/main` = `444f6c9b6719ef8c40e735173e6ee2ecdb55c229`؛ بدون PR باز؛ تنها شاخهٔ ریموت `main`؛ working tree پاک. سرور repo `/var/www/bamero` روی `444f6c9` و runtime قالب با repo برابر (md5 `99727f45…`). بررسی کاملاً فقط‌خواندنی به‌جز پاکسازی سرویس‌های اثباتاً بی‌استفاده.

**نتیجهٔ واقعی:**
- **سرور/سرویس‌ها:** nginx 1.26.3، php8.4-fpm 8.4.29، MariaDB 11.8.10، WordPress 7.2، WooCommerce 11.3.2، قالب `bamero` 0.8.0؛ `nsd` سرور DNS معتبر `bamero.ir` (نگه داشته شد)؛ SSL Let's Encrypt معتبر تا 2026-03-25 با `certbot.timer` active؛ `fail2ban` (jail sshd) و `ufw` active؛ بدون failed unit؛ load average 0.00.
- **پاکسازی:** حذف بسته‌های بی‌استفاده `avahi-daemon`/`avahi-utils` (mDNS روی UDP 5353 عمومی)، `stunnel4` (بدون config و غیرفعال)، `libfcgi-bin` (ابزار تشخیصی)؛ توقف پروسه‌های باقی‌ماندهٔ headless Chromium از بررسی CDP قبلی (بستن 127.0.0.1:9222؛ بستهٔ chromium به‌عنوان ابزار بررسی نگه داشته شد)؛ غیرفعال‌کردن سرویس `upower` (وابستگی بستهٔ chromium-common نگه داشته شد)؛ پاک‌سازی فایل‌های قدیمی /tmp از بررسی‌های قبلی. حافظهٔ آزاد از 86MB به 450–535MB رسید.
- **عملکرد واقعی:** `/`، `/shop/`، `/product-category/paint-coating/`، `/cart/`، `/checkout/` (با آیتم در سبد)، `/my-account/`، `/wp-login.php`، `/feed/`، `/wp-json/` → 200؛ `/wp-admin/` → 302 به wp-login؛ `dir="rtl" lang="fa-IR"` و viewport در HTML؛ جست‌وجوی `?s=رنگ` → 200 با نتایج محصول؛ افزودن variation 32 به سبد (نشست ناشناس) → Store API `/wp-json/wc/store/v1/cart`: ۱ آیتم، `totals=10920000` IRR؛ checkout صفحهٔ بلوکی را 200 برمی‌گرداند اما «هیچ روش پرداخت موجود نیست» نشان می‌دهد چون هیچ درگاهی پیکربندی نشده (`woocommerce_bamero_zibal_settings` وجود ندارد و COD/BACS/Cheque هم تنظیم نشده‌اند) → ثبت سفارش تا پیکربندی پرداخت ممکن نیست؛ سفارش‌ها `0/0` باقی ماند؛ ۱ کاربر administrator.
- **HPOS:** `woocommerce_custom_orders_table_enabled=yes` و جدول `wc_orders` موجود.
- **زیبال/ملی‌پیامک:** پلاگین `bamero-zibal` فعال (gateway id `bamero_zibal` با گارد M-02 که merchant سندباکس را در production پنهان می‌کند) اما merchant تنظیم نشده؛ `bamero-auth` فعال (OTP فقط طبق ADR-005) با `MelipayamakProvider::from_wordpress()` که بدون ثابت‌های `BAMERO_MELIPAYAMAK_USERNAME`/`_PASSWORD`/`_SENDER` fail-closed است و این ثابت‌ها در `wp-config.php` تعریف نشده‌اند. هیچ Secret یا تنظیم اتصال تغییر نکرد.
- **لاگ‌ها:** هیچ خطای جدید PHP/DB/nginx از استقرارها ثبت نشد؛ رکوردهای تاریخی `02:05–02:08` (جداول redirections، رفع‌شده در T-057) و درخواست‌های اسکنر خارجی (uploads directory index → 403، `/payment/index.php` → 404، wp-login probes) خطای برنامه نیستند. هشدارهای پراکندهٔ `pm.max_children (5)` در php-fpm log از 2026-12-25 تا 30 (پیک‌های ترافیک/اسکنر) historical است؛ اشباع مستمر مشاهده نشد و تغییری اعمال نشد.
- **سئو/نقشه سایت/متادیتا:** مطابق T-057 و T-058 بدون تغییر.

**محدودیت‌ها و وضعیت:** PASS برای آمادگی انتشار: Production قابل‌استفاده، پایدار و همگام با `main` `444f6c9`. **موارد منتظر مالک (نه مانع کد):** D7 (merchant واقعی زیبال + فعال‌سازی درگاه؛ ثابت‌های ملی‌پیامک)، D6 (بکاپ خارجی و restore drill، Search Console/CrUX)، D5 (بازبینی پیکسلی/assistive-tech انسانی). ثبت سفارش واقعی تا پیکربندی درگاه پرداخت ممکن نیست.

**Recovery:** پاکسازی حذف بسته‌ها/توقف پروسه‌ها برگشت‌پذیر است و به داده یا فایل سایت دست نزده؛ بکاپ‌های استقرار در `/root/backups` حفظ شده‌اند.

## T-060 — بررسی ایزولهٔ ارتقای WooCommerce 11.3.2 → 11.4.2 در Staging (فقط مستندات/شواهد، 2026-12-30)

**ورودی:** `main` = `origin/main` = `8aaa0c6` (بدون تغییر Production). ارتقای WooCommerce 11.3.2 → 11.4.2 در یک محیط staging موقت و ایزوله روی همان سرور آزمایش شد: دیتابیس جدا `bamero_staging` از dump فقط‌خواندنی Production (با `--single-transaction --quick`) seed شد، دایرکتوری جدا `/var/www/staging`، vhost فقط با `Host: staging.bamero.local` روی پورت ۸۰، و URLها در همان دیتابیس staging با search-replace به `http://staging.bamero.local` تغییر کرد. Production، دیتابیس Production، درگاه، قالب و کد افزونه‌ها هیچ تغییری نکردند. بستهٔ رسمی `https://downloads.wordpress.org/plugin/woocommerce.11.4.2.zip` دانلود شد (HTTP 200، ۱۸٬۰۲۶٬۸۰۲ بایت، هدر `Version: 11.4.2`).

**تنظیمات فقط-Staging:** در staging (نه Production) درگاه `bamero_zibal` با merchant سندباکس `zibal` فعال شد و `woocommerce_bamero_zibal_settings` فقط در `bamero_staging` ذخیره شد. برای checkout دوم، موجودی variation 32 فقط در staging از ۱ به ۵ افزایش یافت چون سفارش baseline ۱۱.۳.۲ موجودی را reserve کرده بود. هیچ داده، سفارش یا تنظیمی از Production نوشته یا کپی نشد.

**اقدام — Baseline روی 11.3.2:** مسیرهای `/`, `/shop/`, `/product-category/paint-coating/`, `/cart/`, `/my-account/`, `/wp-login.php`, `/wp-json/`, `/wp-sitemap.xml` همگی 200؛ `/checkout/` بدون سبد 302 به `/cart/` و با آیتم 200 با Checkout Block. افزودن variation 32 به سبد ناشناس: ۱ آیتم، `totals.total_price=10920000` IRR. checkout واقعی Store API با درگاه سندباکس زیبال: سفارش HPOS شمارهٔ ۱۴۴ با وضعیت `wc-pending` ساخته شد؛ `_bamero_zibal_track_id=5018195731` در `wc_orders_meta` ثبت شد و `redirect_url=https://gateway.zibal.ir/start/5018195731` برگشت. لاگ `bamero-zibal` درج «Zibal transaction requested» با `order_id=144`, `amount_rial=10920000`, `track_id=5018195731` داشت. (فقط شروع درخواست پرداخت؛ پرداخت واقعی انجام نشد.)

**اقدام — ارتقا و دیتابیس:** پوشهٔ افزونهٔ 11.3.2 به `/root/wc-upgrade-test/woocommerce-11.3.2.bak` منتقل و بستهٔ رسمی 11.4.2 در `/var/www/staging/wp-content/plugins/woocommerce` قرار گرفت. پس از اولین درخواست، `woocommerce_version=11.4.2` شد اما `woocommerce_db_version` هنوز `11.3.2` بود. سورس 11.4.2 نشان داد آپدیت‌های DB در گروه Action Scheduler `woocommerce-db-updates` زمان‌بندی می‌شوند (از جمله `wc_update_1140_re_enable_autoload_options`, `wc_update_1140_add_mpn_to_product_lookup_table` و در 11.4.2: `wc_update_1142_delete_api_keys_for_deleted_users` و `woocommerce_update_db_to_current_version`). پنج action در صف pending بودند؛ صف در همان staging با `action-scheduler run --batch-size=10` اجرا شد و پس از آن `woocommerce_version=11.4.2` و `woocommerce_db_version=11.4.2` هر دو برابر شدند و لاگ `wc-updater` زمان‌بندی و اجرای callbackها را ثبت کرد. (دستور عملیاتی Production در RUNBOOK §3.2 با `--group=woocommerce-db-updates` محدود شده است؛ در staging دستور بدون `--group` اجرا شد و شواهد همان اجرا ثبت شده‌اند.) **اینکه فقط `woocommerce_db_version` برابر نسخهٔ کد شود کافی نیست؛ باید اکشن‌های مربوط به همین ارتقا در گروه `woocommerce-db-updates` بر اساس ID/hook بررسی شوند و همه در وضعیت کامل/موفق باشند و برای آن‌ها action در وضعیت pending، in-progress، failed یا cancelled باقی نمانده باشد. صرفاً صفرشدن pendingهای گروه به‌تنهایی اثبات اتمام نیست.**

**نتیجهٔ واقعی روی 11.4.2:**
- **مسیرها:** `/`, `/shop/`, `/product-category/paint-coating/`, `/cart/`, `/my-account/`, `/wp-login.php`, `/wp-json/`, `/wp-sitemap.xml`, `/robots.txt` همگی 200؛ `/checkout/` بدون سبد 302 به `/cart/` (رفتار مورد انتظار) و با آیتم 200.
- **Checkout Block و سبد:** صفحهٔ Checkout بلاک `wc-block-checkout` و نام درگاه `bamero_zibal` را دارد؛ Store API `payment_methods=['bamero_zibal']`. افزودن/به‌روزرسانی تعداد/حذف از سبد: ۱ آیتم ۱۰۹٬۲۰۰٬۰۰۰ ریال → ۲ عدد ۲۱۸٬۴۰۰٬۰۰۰ ریال → حذف ۰ آیتم، همه با HTTP 200.
- **ثبت سفارش HPOS و شروع پرداخت:** POST checkout با درگاه سندباکس زیبال HTTP 200 داد: سفارش HPOS شمارهٔ ۱۴۵ با وضعیت `wc-pending`، `_bamero_zibal_track_id=5018440589` در `wc_orders_meta`، و `redirect_url=https://gateway.zibal.ir/start/5018440589`. لاگ `bamero-zibal` درج `Zibal transaction requested` با `order_id=145`, `amount_rial=10920000`, `track_id=5018440589` داشت. مقدار `payment_result.payment_status` در پاسخ Store API برای WooCommerce «success» بود، اما این فقط یعنی `process_payment` مسیر ریدایرکت را با موفقیت ساخت؛ **تأیید پرداخت یا دریافت پول نیست** (به بخش تفکیک سه وضعیت در پایین نگاه کنید).
- **Callback/Verify:** درخواست callback با trackId اشتباه (`999999999`) → HTTP 302 به `/checkout/` و سفارش ۱۴۵ همچنان `wc-pending` ماند. درخواست callback با trackId واقعی `5018440589` روی تراکنش پرداخت‌نشدهٔ سندباکس → HTTP 302 به `/checkout/` و سفارش ۱۴۵ به `wc-failed` تغییر کرد؛ `_bamero_zibal_track_id_history` مقدار `[5018440589]` را ثبت کرد. یعنی مسیر verify اجرا شد و تراکنش پرداخت‌نشده به‌عنوان ناموفق ثبت شد؛ کد عددی پاسخ verify در این مرحله در شواهد ثبت نشد و هیچ سفارشی `payment_complete` نشد.
- **HPOS:** `woocommerce_custom_orders_table_enabled=yes`؛ سفارش‌های ۱۴۳ (draft)، ۱۴۴ (pending) و ۱۴۵ (failed) در `wc_orders`؛ بارگذاری سفارش ۱۴۵ با `wc_get_order()` از کلاس HPOS با وضعیت `failed` موفق بود. متای درگاه در `wc_orders_meta` است (نه `postmeta`).
- **ایمیل Checkout:** بدون تغییر و همچنان اجباری است: checkout با `billing_address.email=""` → HTTP 400 با کد `woocommerce_rest_missing_email_address` و پیام «یک نشانی ایمیل معتبر لازم است». این رفتار شناخته‌شدهٔ هستهٔ WooCommerce در 11.3.2 و 11.4.2 است و طبق تصمیم مالک هیچ تغییری برای اختیاری‌کردن آن اعمال نشد.
- **لاگ‌ها:** خطای جدید مربوط به WooCommerce 11.4.2 یا `bamero-zibal` مشاهده نشد. در `debug.log` استیجینگ (فقط با `WP_DEBUG=true`) هشدارهای از قبل موجود دیده شد: `Undefined variable $table_prefix` در `wp-settings.php:144` (نبود خط `$table_prefix` در `wp-config.php`؛ Production با پیشوند `''` کار می‌کند) و `preg_match(): Passing null` ناشی از آن، و deprecation `str_getcsv()` در Action Scheduler که در نسخهٔ 11.3.2 هم وجود دارد.

**تفکیک سه وضعیت (برای جلوگیری از شواهد نادرست):**
1. **ایجاد/شروع درخواست پرداخت:** در 11.3.2 (سفارش ۱۴۴) و 11.4.2 (سفارش ۱۴۵) زیبال `/v1/request` را پاسخ داد (result=100 در بررسی اتصال)، trackId ذخیره شد و redirect URL ساخته شد. این فقط شروع تراکنش است، نه پرداخت.
2. **تأیید/رد از طریق Callback و Verify:** callback با trackId اشتباه سفارش را pending نگه داشت؛ callback با trackId واقعی روی تراکنش پرداخت‌نشده باعث verify و ثبت سفارش به‌عنوان `wc-failed` شد. این مسیر تأیید پرداخت موفق را در این تست پوشش نداد.
3. **پرداخت واقعی و تأیید نهایی تراکنش:** انجام نشد. هیچ پرداخت واقعی یا موفق سندباکس، هیچ `payment_complete` و هیچ سفارش paid در این تست وجود ندارد؛ این مورد **UNKNOWN/آزمایش‌نشده** است و نباید از شروع درخواست یا callback نتیجه‌گیری شود.

**محدودیت‌ها و وضعیت:** PASS برای سازگاری ارتقای 11.3.2 → 11.4.2 در staging محدود به آنچه بالا اجرا شد: نصب بستهٔ رسمی، اجرای کامل آپدیت‌های DB با Action Scheduler، مسیرها، Checkout Block، Store API cart، ثبت سفارش HPOS، اتصال اولیه زیبال و مسیرهای callback/verify ناموفق/اشتباه، بدون تغییر رفتار ایمیل اجباری. **آزمایش‌نشده/UNKNOWN:** پرداخت موفق واقعی یا سندباکس و `payment_complete`، callback موفق، verify با `result=100`، inquiry، رفتار کامل مدیریت سفارش در wp-admin، تست بار/مرورگر. ارتقای Production **انجام نشد** و نیازمند مجوز صریح جداگانهٔ مالک است. Production پس از پایان تست بازبینی شد: WooCommerce `11.3.2` (کد و DB)، سفارش‌ها ۰، `/` با HTTPS پاسخ 200.

**پاک‌سازی و Recovery:** پس از تست، vhost و پوشهٔ `/var/www/staging` حذف، دیتابیس `bamero_staging` drop و GRANT مربوط به آن از کاربر `bamero` revoke شد؛ فقط دیتابیس `bamero` و دسترسی `bamero.*` باقی ماند. فایل‌های تست در `/root/wc-upgrade-test` نگه داشته شدند (بستهٔ رسمی 11.4.2، نسخهٔ قبلی 11.3.2، seed و wp-cli). این تغییرات هیچ اثری روی Production ندارد و برای مستندات، Recovery فقط revert همین PR است؛ برای ارتقای واقعی Production مراحل §3.2 RUNBOOK (بکاپ پوشهٔ افزونه + dump دیتابیس + تأیید صف Action Scheduler + مسیر rollback) باید با مجوز جداگانه اجرا شود.
