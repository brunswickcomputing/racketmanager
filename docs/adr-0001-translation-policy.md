# ADR-0001: Translation policy for `Application/` (audit N-4 / APP-4, Option C)

**Status:** Accepted 2026-12-17 (approved in §5.1 of `docs/ddd-architecture-audit-2026-12-16.md`); published as this standalone ADR on 2026-12-18.
**Scope of this ADR:** the decision and its conventions only. The conversion of call sites is tracked separately as **N-6**; the step 1 measurement below records its first completed slice. No production code, test or baseline was changed by the ADR itself.
**Tracking:** audit finding APP-4, roadmap items N-4 (decision, delivered) and N-6 (conversion, delivered 2026-12-19).

## Context

`application.no_wordpress_functions` is a ratchet. At the 16 December audit it held 694 occurrences, 651 of them translation calls (`__()` 641, `esc_html__()` 6, `_n()` 4); the 43 non-translation occurrences were removed by N-3 and N-5 (delivered 2026-12-17). Translation calls are WordPress runtime calls in a layer that must be WordPress-agnostic.

At the start of N-6, after N-3 and N-5, `tests/Architecture/baseline.json` held 116 keys / 651 occurrences, all translation calls. N-6 reduced those 651 occurrences to zero; the 694 / 43 figures above describe the earlier audit state.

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

- Positive: `Application/` stays free of WordPress and locale concerns; the same error renders as REST, AJAX, admin or mail; tests assert enum cases instead of English text; `make-pot` tooling is untouched.
- Negative: the migration was not mechanical (each message needed an enum case, a throw site and a mapping); parameterised and plural messages needed structured context. N-6 delivered 2026-12-19.
- `domain.no_wordpress_functions` stays strict and unchanged; `application.no_wordpress_functions` is now strict at zero.
- N-6 starting baseline: `application.no_wordpress_functions` had 116 keys / 651 occurrences; the delivered result is 0 / 0.
- Guardrail delivered: `application.no_translation_calls` started at 116 keys / 651 occurrences and overlapped `application.no_wordpress_functions`; both are now strict with no baseline entries.

## N-6 migration and verification (completed 2026-12-19)

The conversion was completed per bounded context, starting with the handlers touched by N-2 and N-3 (`Auth_Service`'s 2 `__()`, then tournament, season and entry validation).

1. Call sites were classified as errors or validation (enum), labels or notices (presenter), or email content (mail template).
2. Enum cases, throw/result sites, presenter mappings and their `cases()` tests were added.
3. The required genuine `make-pot` before/after comparison could not be completed; the WP-CLI failure and token-based approximation are recorded in the Step 4 record below. The approximation found no lost msgids but is not equivalent to `make-pot`.
4. The baseline was regenerated after removing debt; Architecture regeneration was run twice with no diff.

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

## N-6 Step 1 measurement record (Auth and validation slice)

**Method (approximate, not `make-pot`).** `wp` was not installed for the Step 1 comparison, so extraction used a reproducible perl approximation, not `wp i18n make-pot`: `git archive <rev> src templates racketmanager.php`, then a perl regex over `*.php` for `__`, `_e`, `esc_html__`, `esc_attr__`, `esc_html_e`, `esc_attr_e`, `_x`, `_n`, `_nx` with a single-quoted first argument, then `sort -u | wc -l`. It ignores double-quoted literals, plural second arguments and comments, so it does not equal the `make-pot` msgid count. This Step 1 approximation found **2,120 unique literals before** (`8c95443`) and **2,120 after** (`3a49eec`), with none lost. A separate final token-based approximation is recorded under Step 4. A real `make-pot` run remains owed; the committed `.pot` figure of 470 is unchanged.

**Baseline** (`application.no_translation_calls`, identical to `application.no_wordpress_functions`): 116 keys / 651 occurrences before, 44 keys / 258 after.

**Converted versus relocated (honest split).** 66 `__()` occurrences now sit in `Infrastructure/Wordpress/Messages/*` (the `Club`, `Competition`, `Finance`, `Fixture`, `Player`, `Team` and `Tournament` `*_Message_Lookup` classes, `Club_Role_Lookup`, `Player_Error_Message`). The `*_Message_Lookup` classes moved unchanged and are still imported by legacy `Services/*`. They are an **interim** relocation (Option A by location), not Option C. They flow through `Application/` only as strings built in `Services/`. Of the 393-occurrence drop, about 66 are relocated and about 327 are converted to enum codes, mappings in `Presentation/Presenters/*_Error_Presenter` and mail templates. Converting the lookups to codes is left to a later step. No new translation call was added to `Application/`.

**Deferred.** `Application/Admin/Commands/Competition_Season_Handler.php` (11) and `Club_Handler.php` (11) belong to Step 3 (Admin); `Application/Common/Entry_Type_Lookup.php` (2) belongs to Step 2 (Common). Season and entry validation (`Competition_Config_Input_Validator`, `Competition_Entry_Input_Validator`) is converted.

**Remaining baseline by area (44 keys / 258 occurrences)**

| Area | Keys | Occurrences |
|---|---|---|
| `Application/Admin/Commands` and `Validation` | 14 | 92 |
| `Application/Common/*_Lookup` | 17 | 138 |
| Fixture | 2 | 9 |
| General | 6 | 8 |
| Matches | 3 | 6 |
| Message | 2 | 5 |

**Complete per-file baseline breakdown.** The following counts are for `application.no_translation_calls`; `application.no_wordpress_functions` has the identical entries and counts. Each cell is `baseline entries / occurrences` for that PHP file. The before snapshot is `8c95443` (116 entries across 114 files / 651 occurrences); the after snapshot is `3a49eec` (44 entries across 42 files / 258 occurrences). Zeroes are shown for files removed from the baseline.

| Application PHP file | Before entries / occurrences | After entries / occurrences |
|---|---:|---:|
| `src/php/Application/Admin/Commands/Club_Handler.php` | 1 / 11 | 1 / 11 |
| `src/php/Application/Admin/Commands/Club_Player_Handler.php` | 1 / 5 | 1 / 5 |
| `src/php/Application/Admin/Commands/Club_Role_Handler.php` | 1 / 4 | 1 / 4 |
| `src/php/Application/Admin/Commands/Club_Team_Handler.php` | 1 / 6 | 1 / 6 |
| `src/php/Application/Admin/Commands/Competition_Handler.php` | 1 / 7 | 1 / 7 |
| `src/php/Application/Admin/Commands/Competition_Season_Handler.php` | 1 / 11 | 1 / 11 |
| `src/php/Application/Admin/Commands/League_Constitution_Handler.php` | 2 / 18 | 2 / 18 |
| `src/php/Application/Admin/Commands/League_Match_Handler.php` | 2 / 11 | 2 / 11 |
| `src/php/Application/Admin/Commands/League_Setup_Handler.php` | 1 / 4 | 1 / 4 |
| `src/php/Application/Admin/Commands/League_Team_Handler.php` | 1 / 8 | 1 / 8 |
| `src/php/Application/Admin/Commands/Results_Checker_Handler.php` | 1 / 5 | 1 / 5 |
| `src/php/Application/Admin/Validation/Match_Date_Round_Validator.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Auth/Auth_Error_Lookup.php` | 1 / 18 | 0 / 0 |
| `src/php/Application/Club/Club_Message_Lookup.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Club/Club_Role_Lookup.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Club/Queries/Get_Club_Competitions_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Club/Queries/Get_Club_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Club/Queries/Get_Club_Invoices_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Club/Queries/Get_Club_Players_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Club/Validators/Club_Input_Validator.php` | 1 / 15 | 0 / 0 |
| `src/php/Application/Common/Age_Group_Lookup.php` | 1 / 3 | 1 / 3 |
| `src/php/Application/Common/Age_Limit_Lookup.php` | 1 / 23 | 1 / 23 |
| `src/php/Application/Common/Competition_Type_Lookup.php` | 1 / 3 | 1 / 3 |
| `src/php/Application/Common/Email_Opt_In_Lookup.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Common/Entry_Type_Lookup.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Common/Event_Grade_Lookup.php` | 1 / 9 | 1 / 9 |
| `src/php/Application/Common/Event_Type_Lookup.php` | 1 / 17 | 1 / 17 |
| `src/php/Application/Common/League_Mode_Lookup.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Common/Match_Day_Lookup.php` | 1 / 8 | 1 / 8 |
| `src/php/Application/Common/Match_Status_Lookup.php` | 1 / 10 | 1 / 10 |
| `src/php/Application/Common/Match_Type_Lookup.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Common/Message_Status_Lookup.php` | 1 / 5 | 1 / 5 |
| `src/php/Application/Common/Point_Rule_Lookup.php` | 1 / 11 | 1 / 11 |
| `src/php/Application/Common/Ranking_Type_Lookup.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Common/Scoring_Type_Lookup.php` | 1 / 11 | 1 / 11 |
| `src/php/Application/Common/Standing_Status_Lookup.php` | 1 / 19 | 1 / 19 |
| `src/php/Application/Common/Standings_Display_Option_Lookup.php` | 1 / 9 | 1 / 9 |
| `src/php/Application/Competition/Commands/Submit_Club_Entry_Authorizer.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Competition/Competition_Message_Lookup.php` | 1 / 13 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Clubs_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Entry_Handler.php` | 1 / 9 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Events_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Handler.php` | 1 / 10 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Overview_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Payment_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Players_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Teams_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competition_Winners_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Competition/Queries/Get_Competitions_Handler.php` | 1 / 5 | 0 / 0 |
| `src/php/Application/Competition/Validators/Competition_Config_Input_Validator.php` | 1 / 54 | 0 / 0 |
| `src/php/Application/Competition/Validators/Competition_Entry_Input_Validator.php` | 1 / 42 | 0 / 0 |
| `src/php/Application/Competition/Validators/Plan_Input_Validator.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Clubs_Handler.php` | 1 / 4 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Draw_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Dropdown_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Handler.php` | 1 / 10 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Matches_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Partner_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Players_Handler.php` | 1 / 5 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Standings_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Team_Matches_Handler.php` | 1 / 4 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Event_Teams_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Event/Queries/Get_Team_Order_Players_Handler.php` | 1 / 5 | 0 / 0 |
| `src/php/Application/Finance/Finance_Message_Lookup.php` | 1 / 13 | 0 / 0 |
| `src/php/Application/Finance/Validators/Finance_Input_Validator.php` | 1 / 12 | 0 / 0 |
| `src/php/Application/Fixture/Fixture_Message_Lookup.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Fixture/Services/Fixture_Details_Assembler.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Fixture/Validators/Fixture_Result_Input_Validator.php` | 1 / 7 | 1 / 7 |
| `src/php/Application/General/Queries/Get_Favourites_Handler.php` | 1 / 1 | 1 / 1 |
| `src/php/Application/General/Queries/Get_Invoice_Handler.php` | 1 / 1 | 1 / 1 |
| `src/php/Application/General/Queries/Get_Memberships_Handler.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/General/Queries/Get_Player_Handler.php` | 1 / 1 | 1 / 1 |
| `src/php/Application/General/Queries/Get_Purchase_Order_Handler.php` | 1 / 1 | 1 / 1 |
| `src/php/Application/General/Queries/Get_Team_Order_Handler.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/League/Queries/Get_League_Archive_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Championship_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Crosstable_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Last_Five_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Match_Dropdown_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Matches_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Players_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Season_Dropdown_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/League/Queries/Get_League_Teams_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Login/Queries/Get_Login_Form_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Login/Queries/Get_Member_Account_Form_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Login/Queries/Get_Password_Lost_Form_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Login/Queries/Get_Password_Reset_Form_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Login/Services/Auth_Service.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Matches/Queries/Get_Match_Detail_Handler.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Matches/Queries/Get_Match_Header_Handler.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Matches/Queries/Get_Match_Score_Handler.php` | 1 / 2 | 1 / 2 |
| `src/php/Application/Message/Queries/Get_Message_Handler.php` | 1 / 4 | 1 / 4 |
| `src/php/Application/Message/Queries/Get_Messages_Handler.php` | 1 / 1 | 1 / 1 |
| `src/php/Application/Player/Player_Message_Lookup.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Player/Queries/Search_Players_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Player/Validators/Player_Input_Validator.php` | 1 / 10 | 0 / 0 |
| `src/php/Application/Team/Team_Message_Lookup.php` | 1 / 6 | 0 / 0 |
| `src/php/Application/Tournament/Notifications/Send_Tournament_Partner_Removed_Email_Handler.php` | 1 / 4 | 0 / 0 |
| `src/php/Application/Tournament/Notifications/Send_Tournament_Payment_Receipt_Email_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Tournament/Notifications/Send_Tournament_Pending_Entry_Email_Handler.php` | 1 / 4 | 0 / 0 |
| `src/php/Application/Tournament/Notifications/Send_Tournament_Unpaid_Entry_Email_Handler.php` | 1 / 3 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Order_Of_Play_Handler.php` | 1 / 4 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Draws_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Events_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Handler.php` | 1 / 8 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Match_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Matches_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Overview_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Players_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Winners_Handler.php` | 1 / 1 | 0 / 0 |
| `src/php/Application/Tournament/Queries/Get_Tournament_Withdrawal_Handler.php` | 1 / 2 | 0 / 0 |
| `src/php/Application/Tournament/Tournament_Message_Lookup.php` | 1 / 13 | 0 / 0 |
| `src/php/Application/Tournament/Validators/Tournament_Entry_Input_Validator.php` | 1 / 23 | 0 / 0 |
| `src/php/Application/Tournament/Validators/Tournament_Input_Validator.php` | 1 / 15 | 0 / 0 |

## N-6 Step 3 record (Admin)

`Application/Admin` now holds **0** translation calls. Baseline `application.no_translation_calls` / `application.no_wordpress_functions`: 13 keys / 28 occurrences remaining (Fixture 2/9, General 6/8, Matches 3/6, Message 2/5), regenerated twice with no diff.

**Error codes.** Codes are unique within one enum, but values can collide across enums (for example `email_required` in `Club_Error`, `Tournament_Error` and `Competition_Error`), so a consumer must map a code with the presenter of its own enum. `Admin_Flash_Error_Mapper` chains `Finance_Error`, `Competition_Error`, then `Admin_Message`; the three value sets are not fully disjoint (`season_not_found` and `club_not_found` appear in both `Competition_Error` and `Admin_Message`), so chain order matters in principle. `Admin_Flash_Error_Mapper_Test` asserts that every overlapping code renders identical English in each presenter, so routing cannot change output, and that each code maps to its own presenter's text.

`Application/Admin` has no translation calls. Handlers return `Action_Result_DTO` with a plain `Admin_Message` code, or a typed `Admin_Message_Item` (code plus scalar context) or `Admin_Message_List` (items and legacy English lines) for parameterised, plural and multi-line messages. There is no inline token transport. `Admin_Action_Adapter` renders typed messages once through `Admin_Message_Presenter::render()` before the flash is stored, `Admin_Screen_Presenter` renders immediate results, and `Admin_Flash_Error_Mapper` maps plain codes and season field errors. Every msgid is a literal `__()` / `_n()` in an exhaustive `match` in `Admin_Message_Presenter`. `make-pot` was not run (no `wp` CLI); counts are by code inspection only.

## N-6 Step 2 record (Common context): relocated, not converted

**Converted versus relocated.** The 17 `Application/Common/*_Lookup` classes (138 `__()` occurrences, 17 baseline keys) held only pure key to label maps, not failures. They were **relocated unchanged** to `Infrastructure/Wordpress/Messages/` (outer layer, per Decision 2 and 3: labels are not `Application/` concerns). They are **not converted** to enum plus presenter mappings, so the 138 literal `__()` calls still exist, now outside `Application/`. `Entry_Type_Lookup` (2), deferred from Step 1, is included. The per-file table above is the Step 1 snapshot; its `Application/Common/*_Lookup` rows (17 / 138) are now 0 / 0 in `Application/`.

**Baseline after Step 2:** 27 keys / 120 occurrences (44 / 258 minus Common 17 / 138). Remaining: `Application/Admin` 14 / 92, Fixture 2 / 9, General 6 / 8, Matches 3 / 6, Message 2 / 5 (approx. as per the Step 1 table).

**Why `Infrastructure/Wordpress/Messages`.** The lookups call `__()` and are consumed by legacy `Services/*`, `Repositories/User_Repository`, admin controllers, presenters and templates, so a WordPress-adapting home is where they can be reached without `Application/` imports. Moving the pure-presentation subset to `Presentation/Labels/` and converting the rest to enum and presenter mappings is deferred (interim, same status as the Step 1 `*_Message_Lookup` classes). The resulting dependency of `Services/*` and `Presentation/Presenters/*` on `Infrastructure\Wordpress\Messages\*` is acknowledged interim debt.

**Domain rules reused, not copied.** Competition type validation uses `Domain\Competition\Competition_Type`; age-group keys come from the new `Domain\Competition\Age_Group` enum (also driving `Age_Group_Lookup::all()` labels); the `LD` to `XD` team-type rule lives once in `Domain\Competition\Event_Team_Type` and is called by `Event_Type_Lookup::team_type_for_event()` and `Get_Competition_Entry_Handler`.

**Adapter wiring moved out of handlers** (covered by adapter tests): `Login_Shortcode_Adapter::generate_member_account_form()` supplies `opt_in_choices`; `Competition_Shortcode_Adapter::present_entry()` supplies `match_days` for cup and league; `General_Shortcode_Adapter` supplies `event_types` and `age_groups` for team order. `Competition_Entry_Result::$match_days` and the `Team_Order_Result` fields were removed.

**Step 2 extraction note (historical approximation).** At that checkpoint, `wp` was unavailable; the Step 1 perl approximation's 2,120 count was unchanged because the Common files moved with their text untouched. This was not a fresh extraction or a `make-pot` result. The final 8c95443-to-HEAD token-based approximation and the unresolved genuine `make-pot` check are recorded in the Step 4 section below.

## References

- `docs/ddd-architecture-audit-2026-12-16.md` §3.2 (APP-4), §5 (N-4, N-6), §5.1 (original ADR text), §7.
- `docs/wp-error-inventory-app-8.md` (typed-exception background).

## N-6 Step 4 record (final: Fixture, General, Matches, Message; rules strict)

`application.no_wordpress_functions` and `application.no_translation_calls` are now `Rule_Mode::STRICT` with no baseline entries (the Step 3 figure of 13 keys / 28 occurrences went to 0). `Application/` contains no `__()`, `_n()` or `esc_html__()` calls. Query failures use typed `Query_Error` codes mapped to literal `__()` strings in `Query_Error_Presenter`. `Fixture_Details_DTO::fixture_title` is null unless both teams resolve; there is no `unknown_team` sentinel, and no consumer reads this Application DTO field.

**Msgid comparison (approximation, not `make-pot`).** `wp i18n make-pot` was not run: WP-CLI 3.0.1 (downloaded as a phar) crashes in its bundled PHP-Parser with a `PhpParser\Lexer::getNextToken()` `TypeError` in `PhpFunctionsScanner` on this PHP 8.4 codebase. A token-based (`token_get_all`) extraction of literal translation msgids over `src`, `templates` and `racketmanager.php` found **2,124 unique msgids at 8c95443 and 2,124 at HEAD, with identical sets**. This is an approximation, not a WordPress extraction result, and does not prove equivalence to `make-pot`; rerun the real before/after extraction when the WP-CLI/PHP-Parser incompatibility is resolved. `application.no_wordpress_heavy_class` was also flipped to strict at its empty baseline, giving 68 strict / 2 ratchet. Remaining baselines are `templates.no_path_require` and `templates.no_static_call`.
