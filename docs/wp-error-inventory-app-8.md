# WP_Error call-chain inventory (audit APP-8 / roadmap P2-3)

Generated 2026-12-14, corrected after review. Regenerate: `grep -rnE "WP_Error|is_wp_error" src/php templates`.
`templates/` has **no** references. Use `grep -e '->add('` (macOS grep) for multi-code errors.

## Shared types (`Domain/Shared/`)
- `Validation_Failed_Exception( array<string,string> $errors, ?string $message, int $status = 400 )` extends `InvalidArgumentException`. `getCode()` is the HTTP status (`Tournament_Ajax_Adapter` reads `get_error_data()['status']`, default 400, at 143-146 and 191).
  Existing `Racketmanager\Domain\Fixture\Exceptions\Fixture_Validation_Exception` / `Domain\Competition\Exceptions\Schedule_Validation_Exception` and `Domain\Tournament\Exceptions\*_Violation` are single-purpose (one field + domain data), so they were not reused.
- `Not_Permitted_Exception( string $message, string $field = '' )` extends `RuntimeException`.
- No result object added yet. The only three-outcome operation is `schedule_global_player_ratings`; step 2 adds a readonly result enum/object with its first caller.

## Group A – Player / Club / Team (step 2)
| Port / handler | Implementer | Consumers | Failure semantics -> target |
|---|---|---|---|
| `Player_Registration_Interface::add_new_player`, `amend_player_details` | `Services/Player_Service` (149, 324; `validate_player` 171 -> `Player_Details_Validator` 31/115 and `Player_Validation_Service` 742, which build WP_Error from `Player_Input_Validator`; status in error data) | `Create/Update_Player_Handler`, `Player_Action_Dispatcher` (116, 220), `Import_Action_Dispatcher` (374), `Frontend_Ajax_Adapter` (272) | WP_Error (multi-code) -> `Validation_Failed_Exception` with status |
| `Registration_Service_Interface::register_player_to_club` | `Services/Registration_Service` (109, 115) | `Club_Player_Handler` (50), `Club_Ajax_Adapter` (187), `Import_Action_Dispatcher` (430) | WP_Error -> `Validation_Failed_Exception`; string = success |
| `Player_Rating_Scheduler_Interface::schedule_global_player_ratings` | `Services/Player_Service` (525) | `Application/Admin/Commands/Club_Handler` (280-281, handle_schedule_player_ratings), `Admin.php` (618) | `true` scheduled; `false` already scheduled (INFO message); WP_Error from `wp_schedule_event(..., true)`. Three outcomes -> **result object** (scheduled / already scheduled) + exception for the error |
| `Club_Input_Validator` | – | – | Docblock mention only (line 18); already collects parallel `err_flds`/`err_msgs`. No chain; drop from step 2 |
| `Team_Service_Interface::amend_team_for_club` | `Services/Team_Service` (194; never actually returns WP_Error, only in return type) | `Application/Admin/Commands/Club_Team_Handler` (45, truthy `if ( $response )` check) | `true` updated; `false` unchanged (WARNING message). Two outcomes -> **bool result kept / result object**; remove `WP_Error` from the type |

## Group B – Competition / Tournament (step 3)
| Port / handler | Implementer | Consumers | Semantics -> target |
|---|---|---|---|
| `Tournament_Setup_Interface::set_round_dates_for_tournament`; `Tournament_Plan_Interface::save_finals_plan_for_tournament`, `set_finals_config_for_tournament` | `Services/Tournament_Service` (1455, 1536, 1578; also add 449 / update 685 / save 467 / validate 516 / set_tournament_information 812) | `Tournament_Setup/Plan_Admin_Controller` (184, 126, 225), `Tournament_Action_Dispatcher` (72, 106), `Tournament_Information_Action_Dispatcher` (61, `is_WP_Error` typo), `Tournament_Admin_Controller` (130 `raw_error`, 331), `Tournament_Ajax_Adapter` (137, 182) | multi-code `->add()` -> `Validation_Failed_Exception`; `tournament_not_found`, `database_error` -> typed exception; `bool` true = success |
| `Competition_Config_Interface::amend_details` | `Services/Competition_Service` (553, validate_config 806, set_plan_config 601, rounds 1171) | `Competition_Handler` (56), `Tournament_Competition_Config_Admin_Controller` (114), `Cup_Plan_Action_Dispatcher` (71) | `int` count or WP_Error -> exception |
| `Competition_Entry_Service_Interface::request_tournament_entry`, `validate_tournament_partner`, `request_league_entry`, `request_cup_entry` | `Services/Competition_Entry_Service` (177, 563, 1089, 1421, 1730-1853, 2117) | `Submit_Tournament_Entry/Partner_Handler`, `Submit_League/Cup_Entry_Handler`, `Frontend_Ajax_Adapter` (361, 416), `Tournament_Ajax_Adapter` | Errors carry `array('status'=>n)` -> `Validation_Failed_Exception` status |
| `Submit_Club_Entry_Authorizer::check` | itself | League/Cup entry handlers | returns `null` = permitted, `WP_Error('club')` -> throw `Not_Permitted_Exception( msg, 'club' )`, return void |
| `Competition_Season_Handler` | uses `Finance_Service_Interface::add_charge` (line 481, `is_object` check). Line 753 is a cron docblock only | – | see Group C |

`Season_Service::create_season` (`bool|int|WP_Error`) is consumed only by `Season_Action_Dispatcher` (69) with the concrete service and no Application port: **out of scope** (legacy `Services/` debt).

## Group C – Finance / Auth (step 3)
| Port | Implementer | Consumers | Semantics -> target |
|---|---|---|---|
| `Finance_Service_Interface::add_charge` (impl also `amend_charge` 249, `amend_invoice` 682, validators 214/713) | `Services/Finance_Service` (193-260, 682-717) | `Finance_Charge_Action_Dispatcher` (252, 297, `extract_wp_errors` 339), `Finance_Invoice_Action_Dispatcher` (180), `Competition_Season_Handler` (481) | `Charge` or `int` (id) = success; WP_Error -> `Validation_Failed_Exception` (rewrite `extract_wp_errors`) |
| `Auth_Service::register_user`, `validate_registration_email`, `evaluate_redirect_after_login(WP_Error\|WP_User)` | itself (Application) | `Account_Ajax_Adapter` (94, 305), `Login_Action_Adapter`, `Password_Reset_Action_Adapter` | register_user -> `Validation_Failed_Exception` (codes `email`, `email_exists`); `evaluate_redirect_after_login` takes the WordPress filter arg: keep WP-typed or move to adapter |

## Out of scope (WordPress transport / legacy, keep WP_Error)
- `Rest/Rest_Resources`, `Rest/Export_Controller`, `Rest_Controller_Adapter`, `Json_Response_Factory`, `Wp_Scheduler`, repositories.
- Infrastructure `is_wp_error` consumers of WordPress APIs (not Application ports): `Infrastructure/Events/Wordpress_Async_Domain_Event_Queue.php:128`, `Infrastructure/Gateways/Rating/Lta_Wtn_Gateway_Adapter.php:90`, `Infrastructure/Wordpress/Export/Export_Delivery_Adapter.php:123`.
- `Season_Service::create_season` chain (no port, see above).

## Semantics to preserve
WP_Error code = field key, message = text; multiple codes via `->add()` map to `Validation_Failed_Exception::$errors` (duplicates skipped as `Competition_Entry_Service` does). Status from error data -> exception status.
