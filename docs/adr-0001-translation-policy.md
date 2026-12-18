# ADR-0001: Translation policy for `Application/` (audit N-4 / APP-4, Option C)

**Status:** Accepted 2026-12-17 (approved in §5.1 of `docs/ddd-architecture-audit-2026-12-16.md`); published as this standalone ADR on 2026-12-18.
**Scope of this ADR:** the decision and its conventions only. The conversion of call sites is **N-6** and is **not yet done**: no production code, test or baseline was changed by this ADR.
**Tracking:** audit finding APP-4, roadmap items N-4 (this decision, delivered), N-6 (conversion, pending).

## Context

`application.no_wordpress_functions` is a ratchet. At the 16 December audit it held 694 occurrences, 651 of them translation calls (`__()` 641, `esc_html__()` 6, `_n()` 4); the 43 non-translation occurrences were removed by N-3 and N-5 (delivered 2026-12-17). Translation calls are WordPress runtime calls in a layer that must be WordPress-agnostic.

After N-3 and N-5, the current `tests/Architecture/baseline.json` entry is 116 keys / 651 occurrences, all translation calls. N-6 is expected to take those 651 occurrences to zero; the 694 / 43 figures above describe the earlier audit state, not the current baseline.

`wp i18n make-pot` extracts only literal calls to its built-in functions and has no custom keyword option. A wrapper such as `Translator_Interface::t( $text )` therefore hides every string from extraction unless a different extractor is introduced. N-2 and N-3 already replace `WP_Error` with typed exceptions and result objects (APP-8).

## Decision

1. `Application/` and `Domain/` contain **no translation calls**. Failures and validation problems are reported with a typed exception or result object carrying a string-backed enum code plus scalar context (for example `Tournament_Error::NAME_REQUIRED`, context `['max' => 5]`).
2. The outer layer (presenter, REST/AJAX/admin adapter, mail template) maps each code to a literal `__( '…', 'racketmanager' )` message. Literal calls stay in the outer layer, so `make-pot` needs no change.
3. Strings that are not errors (labels, notices, email subjects and bodies) move to presenters or mail templates. `Application/` returns data, not prose.
4. There is **no `Translator_Interface`**.

## Conventions

- Enums live in `Domain/<Context>/` for domain rules, or `Application/<Context>/` for use-case failures. They are named `<Context>_Error`, are string-backed, and use stable `snake_case` values that are never shown to users.
- Exceptions carry `code` (enum) and `context` (`array<string, scalar>`) and no message text. Domain events and exceptions hold ids and scalars only (DOM-2).
- Presenters map with an **exhaustive `match`** of literal `__()` strings. A dynamic `__( $code->value )` is **forbidden** because it is not extractable. Parameters use `sprintf()`; plurals use `_n()` in the presenter.
- Mapping is total: a unit test per enum iterates `Enum::cases()` and asserts each case has a non-empty message.
- Nonce, capability and escaping stay in the driving adapter or presenter (DEF-6). Output escaping uses `esc_html()` there.

Example:

```php
public function message( Tournament_Error $error, array $context ): string {
    return match ( $error ) {
        Tournament_Error::NAME_REQUIRED => __( 'Tournament name is required', 'racketmanager' ),
        Tournament_Error::NAME_TOO_LONG => sprintf( __( 'Name must be at most %d characters', 'racketmanager' ), $context['max'] ),
    };
}
```

## Rejected options

- **Option A, permanent exemption.** Allow `__()`, `esc_html__()` and `_n()` in `Application/` through a rule-id-scoped exact-name skip in `Rule_Evaluator::forbidden_function_calls()`. Rejected: it keeps WordPress and locale calls in `Application/`. It remains documented in the audit ("Option A guardrail specification") as a **fallback only**, to be used if the rule cannot reach zero; it is not implemented and not part of this decision.
- **Option B, `Translator_Interface` in `Application/Ports/`.** Rejected: strings passed to a wrapper are not extracted by `make-pot`, so it needs a custom extractor (`xgettext --keyword=…` or a WP-CLI extension), and it still leaves 651 call sites to rewrite. Literal `__()` kept inside `Application/` would be Option A, not B.

## Consequences

- Positive: `Application/` stays free of WordPress and locale concerns; the same error renders as REST, AJAX, admin or mail; tests assert enum cases instead of English text; `make-pot` is untouched.
- Negative: not mechanical (each message needs an enum case, a throw site and a mapping); parameterised and plural messages need structured context; the work is long-running (N-6, size L, spread over several sprints).
- `domain.no_wordpress_functions` stays strict and unchanged; `application.no_wordpress_functions` keeps shrinking as call sites convert and flips to strict at zero.
- Current baseline: `application.no_wordpress_functions` is 116 keys / 651 occurrences; N-6's target is 651 → 0.
- Guardrail delivered: ratchet `application.no_translation_calls` (116 keys / 651 occurrences) overlaps `application.no_wordpress_functions`; both shrink under N-6 and flip to strict at zero.

## N-6 migration and verification

Work per bounded context, one PR set each, starting with the handlers touched by N-2 and N-3 (`Auth_Service`'s 2 `__()`, then tournament, season and entry validation).

1. Classify each call site: error or validation (enum), label or notice (presenter), or email (mail template).
2. Add the enum case, the throw or result site, and the presenter mapping with its `cases()` test.
3. Run the `make-pot` before/after check below; the after count must not fall below the before count unless strings were deliberately deleted.
4. Regenerate the baseline with `RM_ARCH_UPDATE_BASELINE=1 ./vendor/bin/phpunit --testsuite Architecture` only after *removing* debt; run it twice and confirm no diff.

### `make-pot` before count

The repository has no make-pot script and the `wp` CLI was not available when this ADR was written, so extraction was **not re-run**. The baseline below is the committed `racketmanager.pot`:

```
grep -c '^msgid "' racketmanager.pot      # 470
```

**470** counts every `msgid "` line in the committed file, including the empty header `msgid ""` and multi-line `msgid ""` entries (46 lines start `msgid ""`; 424 start with text). It is the number the audit quotes; it is a measure of the committed `.pot`, not of a fresh extraction.

For N-6, take a fresh before count from the tree before the first conversion, with the same method for before and after:

```
wp i18n make-pot . /tmp/before.pot --domain=racketmanager --exclude=vendor,node_modules,dist,tests
grep -c '^msgid "' /tmp/before.pot
```

Record that number in the first N-6 PR; if it differs from 470 the committed `.pot` is stale, and the fresh figure becomes the reference. Repeat after each PR and compare.

## References

- `docs/ddd-architecture-audit-2026-12-16.md` §3.2 (APP-4), §5 (N-4, N-6), §5.1 (original ADR text), §7.
- `docs/wp-error-inventory-app-8.md` (typed-exception background).
