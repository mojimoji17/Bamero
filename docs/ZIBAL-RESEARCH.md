# Zibal payment API — research report (official sources only)

- **Date of research:** 2026-12-07
- **Method:** the official WordPress.org plugins API (`api.wordpress.org`) and the **ZIP that API points at**, downloaded twice and hashed both times. **No blog posts, no memory, no unofficial wrappers** — `AGENTS.md` §1. Every claim below carries the file and line number it came from, so a reader can re-extract it from the same ZIP.
- **Why this document exists:** two questions were recorded as `UNKNOWN` in `SECURITY.md` (*Known security gaps*) and in `docs/RELEASE-GATES.md` (*Requires owner decision*) because the only responses this repository had ever captured were an inquiry and a **failed** verify. Both questions are about what Zibal's API *sends*, and that truth lives outside this repository — so it is vendored here, exactly as `docs/WOO-CLI-RESEARCH.md` vendors the WP-CLI subcommand lists.
- **Companion documents:** `docs/WOO-CLI-RESEARCH.md`, `docs/WOO-TEMPLATES-RESEARCH.md` (same convention).

---

## 1. What this pass answered

| # | the question as it was recorded | recorded in | status after this pass |
|---|---|---|---|
| 1 | does a *successful* `/v1/verify` response carry an `amount` field **at all**? | `SECURITY.md` (gap list), `docs/RELEASE-GATES.md` (*Requires owner decision*) | **answered** — Zibal's own integration refuses to complete a payment without it (§5) |
| 2 | does the Zibal callback URL actually carry `trackId`? | `SECURITY.md` (gap list) | **answered** — Zibal's own return handler reads it, and its own `callbackUrl` does not contain it (§4) |

### 1.1 What this document deliberately does **not** do

**It does not implement amount reconciliation.** `PaymentProcessor::handle_callback()` in this repository still decides on `ZibalClient::verify_succeeded()` alone and never compares the settled amount with the order total. Changing that is an `AGENTS.md` §5 **payment-integration change** and needs owner approval; it stays recorded under *Requires owner decision* in `docs/RELEASE-GATES.md` and under *Known security gaps* in `SECURITY.md`. This document only replaces a guess about the API's shape with a cited quote about it.

**It is not the Zibal REST reference.** What is quoted below is Zibal's **official WooCommerce integration** — Zibal's own code, written against Zibal's own API. That is stronger than a third-party wrapper and weaker than a captured response from a live successful verify. The distinction is kept in the wording everywhere it appears: *"answered by Zibal's own integration"*, never *"observed in this repository"*.

---

## 2. Why the source is a WordPress.org plugin (negative results first)

Zibal's own documentation endpoints were tried before this fallback, and **none of them returned a document**:

| endpoint | result on 2026-12-07 |
|---|---|
| `https://docs.zibal.ir/` | DNS does not resolve from this machine |
| `https://help.zibal.ir/` | HTTP **504** (Cloudflare gateway timeout), repeated attempts |
| `https://web.archive.org/…/help.zibal.ir/` | HTTP **429** (rate limited) |
| web search | unavailable from this environment (HTTP 402) |

Recording the failures matters: a research document that only shows its successes hides how thin the sourcing was. The fallback that **did** resolve is the official plugin in §3 — published by Zibal's own WordPress.org account, with `Author URI: https://zibal.ir`, and it talks to `https://gateway.zibal.ir` / `https://gateway.zibal.io`, the same hosts this repository uses (`docs/TEST-EVIDENCE.md` T-001…T-003).

---

## 3. Provenance (reproducible)

- **API response:** `https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request[slug]=zibal-payment-gateway-for-woocommerce`
- **Fields returned:** `slug` = `zibal-payment-gateway-for-woocommerce`, `version` = `2.1`, `author` = `zibal` (profile `https://profiles.wordpress.org/zibal/`), `contributors` = `mzamanzadah`, `zibal`, `active_installs` = `9000`, `last_updated` = `2026-09-01 7:42am GMT`, `download_link` = `https://downloads.wordpress.org/plugin/zibal-payment-gateway-for-woocommerce.2.1.zip`
- **Artifact hash:** `sha256 = 6dce86abfaabf7dc3c3293493ad6974deb201a566f765f85ee9687f9d0d59e2a`
  Two independent downloads of that URL on 2026-12-07 produced the **same** hash (`sha256sum`, both runs `exit=0`), so the file quoted below is the file that URL serves.
- **Plugin header (`index.php`):** `Version: 2.1`, `Author: Zibal`, `Author URI: https://zibal.ir`, `WC tested up to: 10.8`, `Text Domain: zibal-woocommerce`.
- **`readme.txt` header:** `Contributors: mzamanzadah, zibal`, `Stable tag: 2.1`, `Donate link: https://zibal.ir`.

Line numbers below refer to `class-wc-gateway-zibal.php` inside that ZIP.

---

## 4. Verbatim: what the callback carries (answers question 2)

**The `callbackUrl` Zibal is sent contains only the order id and the order key** — no `trackId` (lines 646–652):

```php
      $CallbackURL = add_query_arg(
        array(
          'wc_order' => $order_id,
          'key' => $order->get_order_key(),
        ),
        WC()->api_request_url('WC_Gateway_Zibal')
      );
```

**Yet the return handler reads `$_GET['trackId']`** (lines 727–730, 737–738):

```php
      $success = isset($_GET['success']) ? sanitize_text_field($this->unslash_request_value($_GET['success'])) : '';
      $trackId = isset($_GET['trackId']) ? $this->sanitize_reference($this->unslash_request_value($_GET['trackId']), 64) : '';
      $callback_order_key = isset($_GET['key']) ? $this->sanitize_reference($this->unslash_request_value($_GET['key']), 128) : '';
...
      if (isset($_GET['wc_order'])) {
        $order_id = absint($this->unslash_request_value($_GET['wc_order']));
```

**`readme.txt` line 16 states the contract in words:** *"درخواست و تأیید پرداخت در سمت سرور انجام می‌شود و مبلغ، شناسه تراکنش و کلید سفارش در callback کنترل می‌شود."* — the request and the verification happen server-side, and **the amount, the transaction id and the order key are checked in the callback**.

**Answer:** Zibal's redirect appends `trackId` (and `success`) to a `callbackUrl` that never contained it. The parameter this repository reads on return — `$_GET['trackId']` in `ZibalGateway::handle_wc_callback()` — is the parameter Zibal's own integration reads on return. The `UNKNOWN` in `SECURITY.md` is retired on that evidence.

---

## 5. Verbatim: what a successful verify returns (answers question 1)

**The verify call itself** (lines 823–830) sends `merchant` and `trackId` and nothing else:

```php
            $result = $this->api_request_with_fallback(
              'verify',
              array(
                'merchant' => $apiID,
                'trackId' => $trackId
              ),
```

**The success branch requires `amount` to be present** (line 840) — this is the whole condition, not a paraphrase:

```php
            } elseif (isset($result->result, $result->amount) && '100' === (string) $result->result && $this->amounts_equal($result->amount, $Amount)) {
```

and `amounts_equal()` (lines 250–258) rejects a non-numeric amount outright:

```php
    private function amounts_equal($provider_amount, $expected_amount)
    {
      if (!is_numeric($provider_amount)) {
        return false;
      }

      return (float) $provider_amount === (float) (int) $expected_amount;
    }
```

**The mismatch branch also reads `amount`** (lines 883–887) — a verify that returned `result` 100 without a comparable amount is reported as a discrepancy rather than completing:

```php
              $Message = sprintf(
                'مغایرت مبلغ پرداخت: مبلغ اعلامی زیبال %1$s و مبلغ مورد انتظار سفارش %2$s است.',
                isset($result->amount) ? (string) $result->amount : 'نامشخص',
                (string) $Amount
              );
```

**What it is compared against is the stored transaction amount**, not a client value: `$Amount = $stored_amount;` (line 811), where the stored amount was written at line 683 as `(int) $Amount` from `$this->get_zibal_amount($order)` (line 607).

**Answer:** a successful `/v1/verify` response carrying no `amount` would make Zibal's own plugin fall through every branch that completes a payment. The field's presence on success is therefore answered from Zibal's own integration. What remains `UNKNOWN` — and is kept as such in both documents — is that **this repository has never captured a successful verify response itself**, because a successful verify needs a paid transaction and no real payment has been authorised (the captured responses stay an inquiry, `docs/TEST-EVIDENCE.md` T-003, and a *failed* verify, T-002).

---

## 6. What this does not change in the code

| file | unchanged because |
|---|---|
| `wp-content/plugins/bamero-zibal/includes/PaymentProcessor.php` | reconciling on verify is an `AGENTS.md` §5 payment-integration change → owner approval |
| `wp-content/plugins/bamero-zibal/includes/ZibalGateway.php` | it already reads `$_GET['trackId']`; nothing in §4 says that reading is wrong |
| `docs/RELEASE-GATES.md` *Requires owner decision* | the *ask* (compare and fail on mismatch) is unchanged; only the `UNKNOWN` about the field's existence is retired |

---

## 7. UNKNOWN

- **`UNKNOWN`:** the exact field set of a **successful** verify response as Zibal's API returns it today. §5 proves Zibal's official integration expects `amount`; it does not substitute for a captured response, and none exists in this repository.
- **`UNKNOWN`:** whether `docs.zibal.ir` / `help.zibal.ir` would state anything that **contradicts** §4–§5. Both were unreachable on the research date (§2), so the plugin is the only official source obtained — and it is a source about behaviour, not a specification.
- **`UNKNOWN`:** whether Zibal appends `trackId` on *every* redirect path (success, failure and cancel) or only some. §4 proves the return handler reads it and the `callbackUrl` never carries it; the redirect side is inferred from that, not observed.
- **Out of scope:** `/v1/inquiry` and `/v1/payout` request/response shapes. This repository's inquiry behaviour is already pinned by real captured responses (T-001…T-003), so nothing here supersedes them.

Adding a line to §4 or §5 means someone has re-extracted it from the ZIP whose hash is in §3. Do not add one to make a failing test pass.
