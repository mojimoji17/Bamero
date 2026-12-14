# WooCommerce / WP-CLI commands — research report (official sources only)

- **Date of research:** 2026-12-05
- **Method:** `webfetch` of `raw.githubusercontent.com` (WooCommerce monorepo documentation, verbatim) and `developer.wordpress.org` (the WP-CLI command reference). **No blog posts, no memory, no unofficial sources** — `AGENTS.md` §1. Every claim below carries the URL it came from.
- **Why this document exists:** three documents in this repository (`README.md`, `docs/RELEASE-GATES.md`, `docs/RUNBOOK.md`) cited WP-CLI commands for **rollback and incident response**. Those commands were checked against the official references and **two were wrong**. The commands live outside this repository, so the truth cannot be derived from any file here — this document is the vendored snapshot, and `DocsIntegrityTest` reads it as the allow-list.
- **Companion document:** `docs/WOO-TEMPLATES-RESEARCH.md` (block template filenames, 2026-12-02) uses the same convention.

---

## 1. What was wrong

| # | cited in | the command as written | verdict | correct command |
|---|---|---|---|---|
| 1 | `README.md`, `docs/RELEASE-GATES.md` (×2), `docs/RUNBOOK.md` (×4) — **7 occurrences** | `wp wc cot sync --status` | **wrong twice over** | `wp wc hpos status` (report) / `wp wc hpos count_unmigrated` (count pending) |
| 2 | `docs/RUNBOOK.md` §8 | `wp plugin disable bamero-zibal` | **no such subcommand** | `wp plugin deactivate bamero-zibal` |

### 1.1 `wp wc cot sync --status`

Two independent defects:

1. **The `wc cot` namespace is deprecated.** Official: *"The older `wc cot` namespace is deprecated. Use `wc hpos` instead of the remaining deprecated aliases: `wc cot count_unmigrated`, `wc cot sync`, `wc cot verify_cot_data`, `wc cot enable`, and `wc cot disable`."*
2. **`--status` is not a flag of `sync`.** The official entry for `wc hpos sync` documents exactly one flag: `--batch-size` (default 500). The command that *reports* status is `wc hpos status`; the command that *prints the pending count* is `wc hpos count_unmigrated`.

**Why this matters more than a typo.** `wc hpos sync` is a **mutating** command — it migrates order data between the posts datastore and the custom order tables. Every place this repository cited it, the intent was to **verify** ("expect *No pending orders*"). A rollback procedure that reaches for a mutating command to perform a read is a category error, and it sits in the go-live rollback path (`docs/RUNBOOK.md` §4). What the undocumented `--status` would actually do on a real install is recorded in §4 as `UNKNOWN` — this machine has no WordPress runtime, so it was not executed.

### 1.2 `wp plugin disable`

The official `wp plugin` reference lists these subcommands: `activate`, `auto-updates`, `check-update`, `deactivate`, `delete`, `download`, `get`, `install`, `install-dependencies`, `is-active`, `is-installed`, `list`, `path`, `search`, `status`, `toggle`, `uninstall`, `update`, `upgrade`, `verify-checksums`.

**There is no `disable`.** The subcommand that deactivates a plugin is `wp plugin deactivate`. (`wp plugin toggle` exists but toggles, so it is not a substitute for a deliberate disable during an incident.)

---

## 2. Verbatim: `wc hpos` subcommands (official)

Source: `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/wc-cli/wc-cli-commands/wc-hpos.md` and `https://raw.githubusercontent.com/woocommerce/woocommerce/trunk/docs/features/orders/high-performance-order-storage/cli-tools.md`

| command | use it to… | flags documented |
|---|---|---|
| `wc hpos status` | get an overview of all HPOS matters: whether HPOS and compatibility mode are enabled, unsynced orders, orders subject to cleanup | — |
| `wc hpos enable` | set custom order tables as authoritative | `--for-new-shop`, `--with-sync`, `--ignore-plugin-compatibility` |
| `wc hpos disable` | set the posts datastore as authoritative | `--with-sync` |
| `wc hpos compatibility-info` | show known-compatible / incompatible / uncertain plugins | `--include-inactive`, `--display-filenames` |
| `wc hpos compatibility-mode enable` | keep HPOS and posts datastores in sync | — |
| `wc hpos compatibility-mode disable` | stop keeping them in sync | — |
| `wc hpos count_unmigrated` | print the number of orders pending sync | — |
| `wc hpos sync` | migrate orders between the datastores **(mutating)** | `--batch-size` (default 500) |
| `wc hpos verify_data` | verify migrated order data against the posts data | `--batch-size`, `--start-from`, `--end-at`, `--verbose`, `--order-types`, `--re-migrate` |
| `wc hpos diff <order_id>` | display differences for one order | `--format` (table, csv, json, yaml) |
| `wc hpos backfill <order_id>` | copy an order or selected fields between datastores | `--from` (required), `--to` (required), `--meta_keys`, `--props` |
| `wc hpos cleanup <all\|id\|range>` | remove redundant postmeta **(destructive)** | `--batch-size`, `--force` |

Official example of the status output, quoted verbatim:

```plaintext
$ wp wc hpos status
HPOS enabled?: yes
Compatibility mode enabled?: no
Unsynced orders: 651
Orders subject to cleanup: 348
```

and of the count:

```plaintext
$ wp wc hpos count_unmigrated
There are 651 orders to be synced.
```

**Mapping this repository's intents to commands:**

| what a document means to say | the command |
|---|---|
| "verify HPOS is authoritative and see sync state" | `wp wc hpos status` |
| "reports no pending orders" | `wp wc hpos count_unmigrated` (expect `There are 0 orders to be synced.`) |
| "actually migrate the orders" | `wp wc hpos sync` — **only when a sync is intended** |

---

## 3. Verbatim: `wp plugin` subcommands (official)

Source: `https://developer.wordpress.org/cli/commands/plugin/`

`activate` · `auto-updates` · `check-update` · `deactivate` · `delete` · `download` · `get` · `install` · `install-dependencies` · `is-active` · `is-installed` · `list` · `path` · `search` · `status` · `toggle` · `uninstall` · `update` · `upgrade` · `verify-checksums`

---

## 4. Commands this repository may cite

`DocsIntegrityTest::test_wp_cli_commands_cited_in_documents_exist_officially()` reads **exactly this block** as its allow-list. Every `wp …` invocation appearing in any tracked `.md` file (other than this one, which must be able to name deprecated commands) must be a prefix of one of these entries.

```text
wp wc hpos status
wp wc hpos enable
wp wc hpos disable
wp wc hpos compatibility-info
wp wc hpos compatibility-mode enable
wp wc hpos compatibility-mode disable
wp wc hpos count_unmigrated
wp wc hpos sync
wp wc hpos verify_data
wp wc hpos diff
wp wc hpos backfill
wp wc hpos cleanup
wp plugin activate
wp plugin auto-updates
wp plugin check-update
wp plugin deactivate
wp plugin delete
wp plugin download
wp plugin get
wp plugin install
wp plugin install-dependencies
wp plugin is-active
wp plugin is-installed
wp plugin list
wp plugin path
wp plugin search
wp plugin status
wp plugin toggle
wp plugin uninstall
wp plugin update
wp plugin upgrade
wp plugin verify-checksums
```

Adding a command here means someone has checked it against the official reference. Do not add one to make a failing test pass.

---

## 5. UNKNOWN

- **`UNKNOWN`:** what `wp wc hpos sync --status` (the old, cited form) would do on a real install — error on an unknown flag, or ignore it and **run a migration**. Not executed: this machine has **no WordPress runtime** (`AGENTS.md` §8). Either outcome is bad in a rollback path, which is why the citation was corrected rather than annotated.
- **`UNKNOWN`:** which WooCommerce version first deprecated `wc cot`. The official docs state the deprecation but this pass did not bisect releases; `AGENTS.md` §1 forbids non-official sources, and no release note was consulted.
- **`UNKNOWN`:** whether `wp wc hpos status` output wording (`Unsynced orders:`) is stable across versions — quoted from `trunk` on the research date only.
- **Out of scope:** WP-CLI core commands other than `wp plugin …` are not snapshotted here. Only `wp wc …` and `wp plugin …` are checked by the guard; a typo in some other namespace would not be caught. That limitation is deliberate and is recorded in the test's docblock.
