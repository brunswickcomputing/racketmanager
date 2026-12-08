<?php
declare( strict_types=1 );
/**
 * Constitution administration panel
 *
 * @package Racketmanager_admin
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\League_Constitution_Page_View_Model;
use Racketmanager\Application\Common\Standing_Status_Lookup;
use stdClass;

/** @var object $event */
/** @var array  $seasons */
/** @var array  $event_seasons */
/** @var int    $event_id */
/** @var array  $leagues */
/** @var array  $teams */
/** @var string $latest_season */
/** @var string $latest_event_season */
/** @var string $constitution_action */
/** @var bool   $constitution_exists */
/** @var bool   $updates_allowed */
/** @var array  $standing_status */
/** @var League_Constitution_Page_View_Model|stdClass $vm */
$event         = $event ?? $vars['event'] ?? $vm->event;
$seasons       = $seasons ?? $vars['seasons'] ?? $vm->seasons;
$event_seasons = $event_seasons ?? $vars['event_seasons'] ?? $vm->event_seasons ?? array();
$event_id      = $event_id ?? $vars['event_id'] ?? $vm->event_id ?? ( $event->id ?? 0 );

if ( empty( $event->is_box ) && empty( $seasons ) ) {
    ?>
    <p><?php esc_html_e( 'No seasons defined', 'racketmanager' ); ?>
    <?php
} elseif ( empty( $event->leagues ) ) {
    ?>
    <p><?php esc_html_e( 'No leagues defined', 'racketmanager' ); ?>
    <?php
} elseif ( empty( $event_seasons ) ) {
    ?>
    <p><?php esc_html_e( 'No pending seasons for event', 'racketmanager' ); ?>
    <?php
} else {
    $latest_season_dtls  = $event->current_season ?? array();
    $latest_season       = $latest_season ?? $vars['latest_season'] ?? $vm->latest_season ?? ( $latest_season_dtls['name'] ?? '' );
    $updates_allowed     = $updates_allowed ?? $vars['updates_allowed'] ?? $vm->updates_allowed ?? false;
    $latest_event_season = $latest_event_season ?? $vars['latest_event_season'] ?? $vm->latest_event_season ?? $latest_season;
    $teams               = $teams ?? $vars['teams'] ?? $vm->teams ?? array();
    $constitution_action = $constitution_action ?? $vars['constitution_action'] ?? $vm->constitution_action ?? 'update';
    $constitution_exists = $constitution_exists ?? $vars['constitution_exists'] ?? $vm->constitution_exists ?? ! empty( $teams );
    $leagues             = $leagues ?? $vars['leagues'] ?? $vm->leagues ?? array();
    $standing_status     = $standing_status ?? $vars['standing_status'] ?? $vm->standing_status ?? Standing_Status_Lookup::all();
    $last_league         = ! empty( $leagues ) && is_array( $leagues ) ? end( $leagues ) : null;
    $last_league_id      = is_object( $last_league ) && isset( $last_league->id ) ? (string) $last_league->id : '';
    $form_action         = Public_Api::manage_url(
        'leagues',
        'constitution',
        [
            'competition_id' => $event->competition->id ?? '',
            'event_id'       => (string) $event_id,
            'season'         => $latest_season,
        ]
    );
    $add_teams_action    = Public_Api::manage_url(
        'leagues',
        'teams',
        [
            'league_id' => (string) $last_league_id,
            'season'    => $latest_season,
            'type'      => 'constitution',
        ]
    );
    ?>
    <h2 class="header"><?php esc_html_e( 'Constitution', 'racketmanager' ); ?> - <?php echo esc_html( $latest_season ); ?></h2>
    <form id="teams-filter" method="post" action="<?php echo esc_url( $form_action ); ?>">
        <div class="mb-3">
            <?php
            if ( $updates_allowed ) {
                ?>
                <input type="submit" value="<?php esc_html_e( 'Save', 'racketmanager' ); ?>" name="saveConstitution" id="saveConstitution" class="btn btn-primary action" />
                <a id="addTeams" class="btn btn-secondary" href="<?php echo esc_url( $add_teams_action ); ?>"><?php esc_html_e( 'Add Teams', 'racketmanager' ); ?></a>
                <?php
            }
            ?>
            <?php
            if ( $constitution_exists ) {
                ?>
                <?php
                if ( $updates_allowed ) {
                    ?>
                    <input type="submit" value="<?php esc_html_e( 'Promote/Relegate', 'racketmanager' ); ?>" name="promoteRelegate" id="promoteRelegate" class="btn btn-secondary action" />
                    <input type="submit" value="<?php esc_html_e( 'Generate Matches', 'racketmanager' ); ?>" name="generate_matches" id="generate_matches" class="btn btn-secondary action" />
                    <?php
                }
                ?>
                <button id="emailConstitution" class="btn btn-secondary" data-event-id="<?php echo esc_attr( $event->id ); ?>"><?php esc_html_e( 'Email Constitution', 'racketmanager' ); ?></button>
                <span class="notify-message" id="notifyMessage-constitution"></span>
                <?php
            }
            ?>
            <span id="notifyMessage"></span>
        </div>
        <?php wp_nonce_field( 'constitution-bulk', 'racketmanager_nonce' ); ?>

        <input type="hidden" name="js-active" value="0" class="js-active" />
        <input type="hidden" name="constitutionAction" value="<?php echo esc_html( $constitution_action ); ?>" />
        <input type="hidden" name="event_id" value="<?php echo esc_html( $event_id ); ?>" />
        <input type="hidden" name="latest_season" id="latest_season" value="<?php echo esc_html( $latest_season ); ?>" />
        <input type="hidden" name="latest_event_season" value="<?php echo esc_html( $latest_event_season ); ?>" />
        <?php
        if ( $updates_allowed ) {
            ?>
            <div class="row gx-3 mb-3 align-items-center">
                <!-- Bulk Actions -->
                <div class="col-auto">
                    <label>
                        <select class="form-select" name="action">
                            <option value="-1" selected="selected"><?php esc_html_e( 'Bulk Actions', 'racketmanager' ); ?></option>
                            <option value="delete"><?php esc_html_e( 'Delete', 'racketmanager' ); ?></option>
                        </select>
                    </label>
                </div>
                <div class="col-auto">
                    <button name="doActionConstitution" id="doActionConstitution" class="btn btn-secondary"><?php esc_html_e( 'Apply', 'racketmanager' ); ?></button>
                </div>
            </div>
            <?php
        }
        ?>
        <table class="table table-striped" title="RacketManager" aria-label="constitution table">
            <thead class="table-dark">
                <tr>
                    <th scope="col" class="check-column"><label for="check-all-teams" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" id="check-all-teams" data-action="check-all" data-target="teams-filter" /></th>
                    <th scope="col"><?php esc_html_e( 'Previous League', 'racketmanager' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'New League', 'racketmanager' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Team', 'racketmanager' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Status', 'racketmanager' ); ?></th>
                    <th scope="col" class="column-num"><?php esc_html_e( 'Previous Rank', 'racketmanager' ); ?></th>
                    <th scope="col" class="column-num"><?php esc_html_e( 'Rank', 'racketmanager' ); ?></th>
                    <th scope="col" class="column-num"><?php esc_html_e( 'Points', 'racketmanager' ); ?></th>
                    <th scope="col" class="column-num"><?php esc_html_e( 'Rating', 'racketmanager' ); ?></th>
                    <th scope="col"><?php esc_html_e( 'Entered', 'racketmanager' ); ?></th>
                </tr>
            </thead>
            <tbody id="the-list" class="standings-table sortable">
                <?php
                if ( $teams ) {
                    $class = '';
                    foreach ( $teams as $team ) {
                        $class = ( 'alternate' === $class ) ? '' : 'alternate';
                        ?>
                        <tr class="<?php echo esc_html( $class ); ?>">
                            <th scope="row" class="check-column">
                                <label for="table-<?php echo esc_html( $team->table_id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label><input type="checkbox" value="<?php echo esc_html( $team->table_id ); ?>" name="table[<?php echo esc_html( $team->table_id ); ?>]" id="table-<?php echo esc_html( $team->table_id ); ?>" />
                                <input type="hidden" name="table_id[<?php echo esc_html( $team->table_id ); ?>]" value="<?php echo esc_html( $team->table_id ); ?>" />
                                <input type="hidden" name="captain[<?php echo esc_html( $team->table_id ); ?>]" value="<?php echo esc_attr( $team->captain ?? 0 ); ?>" />
                                <input type="hidden" name="match_day[<?php echo esc_html( $team->table_id ); ?>]" value="<?php echo esc_attr( $team->match_day ?? '' ); ?>" />
                                <input type="hidden" name="match_time[<?php echo esc_html( $team->table_id ); ?>]" value="<?php echo esc_attr( $team->match_time ?? '' ); ?>" />
                            </th>
                            <td>
                                <?php echo esc_html( $team->old_league_name ?? $team->old_league_title ?? '' ); ?>
                                <input type="hidden" name="original_league_id[<?php echo esc_html( $team->table_id ); ?>]" value=<?php echo esc_html( $team->old_league_id ); ?> />
                            </td>
                            <td>
                                <label>
                                    <select size=1 name="league_id[<?php echo esc_html( $team->table_id ); ?>]">
                                        <?php foreach ( $leagues as $league ) { ?>
                                            <option value="<?php echo esc_html( $league->id ); ?>" <?php selected( $league->id, $team->league_id ); ?>><?php echo esc_html( $league->name ?? $league->title ?? '' ); ?></option>
                                        <?php } ?>
                                    </select>
                                </label>
                            </td>
                            <td>
                                <?php echo esc_html( $team->title ); ?>
                                <input type="hidden" name="team_id[<?php echo esc_html( $team->table_id ); ?>]" id="team_id[<?php echo esc_html( $team->table_id ); ?>]" value=<?php echo esc_html( $team->team_id ); ?> />
                            </td>
                            <td>
                                <label>
                                    <select size=1 name="status[<?php echo esc_html( $team->table_id ); ?>]">
                                        <option value="" <?php selected( '', $team->status ); ?>></option>
                                        <?php
                                        foreach ( $standing_status as $key => $value ) {
                                            ?>
                                            <option value="<?php echo esc_html( $key ); ?>" <?php selected( $key, $team->status ); ?>><?php echo esc_html( $value ); ?></option>
                                            <?php
                                        }
                                        ?>
                                    </select>
                                </label>
                            </td>
                            <td class="column-num">
                                    <?php echo esc_html( $team->old_rank ); ?>
                                <input type="hidden" name="old_rank[<?php echo esc_html( $team->table_id ); ?>]" id="old_rank[<?php echo esc_html( $team->table_id ); ?>]" value=<?php echo esc_html( $team->old_rank ); ?> />
                            </td>
                            <td class="column-num">
                                <label for="rank[<?php echo esc_html( $team->table_id ); ?>]" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label><input type="text" size="2" class="rank-input" name="rank[<?php echo esc_html( $team->table_id ); ?>]" id="rank[<?php echo esc_html( $team->table_id ); ?>]" value=<?php echo esc_html( $team->rank ); ?> />
                            </td>
                            <td class="column-num" name="points[<?php echo esc_html( $team->table_id ); ?>]">
                                <?php echo esc_html( $team->points_plus + $team->add_points ); ?>
                                <input type="hidden" name="points_plus[<?php echo esc_html( $team->table_id ); ?>]" value=<?php echo esc_html( $team->points_plus ); ?> />
                            </td>
                            <td class="column-num">
                                <?php echo isset( $team->rating ) ? esc_html( $team->rating ) : null; ?>
                                <input type="hidden" name="rating[<?php echo esc_html( $team->table_id ); ?>]" value=<?php echo isset( $team->rating ) ? esc_html( $team->rating ) : null; ?> />
                            </td>
                            <td>
                                <label>
                                    <select size=1 name="profile[<?php echo esc_html( $team->table_id ); ?>]">
                                        <option value="0" <?php selected( '0', $team->profile ); ?>><?php esc_html_e( 'Pending', 'racketmanager' ); ?></option>
                                        <option value="1" <?php selected( '1', $team->profile ); ?>><?php esc_html_e( 'Confirmed', 'racketmanager' ); ?></option>
                                        <option value="2" <?php selected( '2', $team->profile ); ?>><?php esc_html_e( 'New team', 'racketmanager' ); ?></option>
                                        <option value="3" <?php selected( '3', $team->profile ); ?>><?php esc_html_e( 'Withdrawn', 'racketmanager' ); ?></option>
                                    </select>
                                </label>
                            </td>
                        </tr>
                        <?php
                    }
                }
                ?>
            </tbody>
        </table>
    </form>
    <?php
}
?>
<script type="text/javascript">
    document.getElementById('emailConstitution').addEventListener('click', function (e) {
        let eventId = this.dataset.eventId;
        Racketmanager.emailConstitution(e, eventId)
    });
</script>
