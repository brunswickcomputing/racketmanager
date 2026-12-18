---
sessionId: session-261218-212018-12ny
---

# Plan: fix "[message id='…']" shown when a message is clicked

## Requirements
Clicking a message in the account list must show the message body, not the literal text `[message id='82059']`.

## Technical Design
- Root cause: `Account_Ajax_Adapter::get_user_message()` (src/php/Infrastructure/Wordpress/Ajax/Account_Ajax_Adapter.php, ~line 175) calls `Template_Tag_Dispatcher::render( 'message', [ 'id' => $message_id ] )`.
- `Shortcode_Registrar::SHORTCODE_DEFINITIONS` registers the tag as `show-message` (-> `Message_Shortcode_Adapter::show_message`), not `message`.
- The tag is unmapped, so the dispatcher falls back to `do_shortcode( "[message id='…']" )`. No such shortcode exists, so WordPress returns the text unchanged.
- Fix: render `'show-message'`. `Message_Request_Parser::message()` already reads the `id` attribute, so nothing else changes.
- Check JS (`src/js/features/messages/messages.js`) and templates for any other use of the `message` tag.

## Testing
- Update `tests/Unit/Infrastructure/Wordpress/Ajax/Account_Ajax_Adapter_Test.php` (`test_get_user_message_success_and_nonce_failure`) to assert the output does not contain `[message` and comes from the `show-message` adapter.
- Add a guard test: every tag passed to `Template_Tag_Dispatcher::render()` in `src/php` exists in `Shortcode_Registrar::SHORTCODE_DEFINITIONS`.
- Run the Unit and Architecture suites, and `composer phpcs` on the touched files.

# Delivery Steps

### ✓ Step 1: Render the correct shortcode tag for a clicked message
Clicking a message returns rendered message HTML.

- Change `'message'` to `'show-message'` in `Account_Ajax_Adapter::get_user_message()`.
- Search `src/` and `templates/` for any other unregistered tag passed to `Template_Tag_Dispatcher::render()` and fix it.

### ✓ Step 2: Add regression tests and verify
Tests fail if an unregistered tag is rendered.

- Update `Account_Ajax_Adapter_Test` to assert the output contains no raw `[message` text.
- Add a test that checks all dispatcher tags against `SHORTCODE_DEFINITIONS`.
- Run the Unit and Architecture suites and `composer phpcs` on the touched files.