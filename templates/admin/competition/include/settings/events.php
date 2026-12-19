<?php
/**
 * Competition Settings events administration panel
 *
 * @package Racketmanager/Admin/Templates
 */

namespace Racketmanager;

use BackedEnum;
use Racketmanager\Admin\View_Models\Tournament_Competition_Config_Page_View_Model;
use Racketmanager\Domain\Competition\Competition;
use Racketmanager\Domain\Competition\Event;
use Racketmanager\Infrastructure\Wordpress\Messages\Age_Limit_Lookup;
use Racketmanager\Infrastructure\Wordpress\Messages\Event_Type_Lookup;

/** @var Tournament_Competition_Config_Page_View_Model $vm */
/** @var Competition $competition */
/** @var Event[] $events */
/** @var int    $competition_id */
/** @var string $add_link */
$competition_type  = $vm->competition->type instanceof BackedEnum ? $vm->competition->type->value : (string) ( $vm->competition->type ?? '' );
$event_section     = 'tournament' === $competition_type ? 'tournaments' : $competition_type . 's';
$config_event_args = [
    'competition_id' => (string) $vm->competition->id,
];
if ( 'tournament' === $competition_type && ! empty( $vm->tournament ) ) {
    $config_event_args['tournament'] = (string) $vm->tournament->id;
}
?>
<div class="mb-3 form-control">
    <form id='events-action' method='post' action='<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $event_section, 'config', $config_event_args ) ); ?>' class='form-control mb-3'>
        <?php wp_nonce_field( 'racketmanager_events-bulk', 'racketmanager_event_nonce' ); ?>
        <input type="hidden" name="competition_id" value="<?php echo esc_html( $vm->competition->get_id() ); ?>" />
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
                <button name="doActionEvent" id="doActionEvent" class="btn btn-secondary"><?php esc_html_e( 'Apply', 'racketmanager' ); ?></button>
            </div>
        </div>
        <table class="table table-striped table-borderless">
            <thead class="table-dark">
                <tr>
                    <th class="check-column"><input type="checkbox" id="event-select-all" data-action="check-all" data-target="events-action" /><label for="event-select-all" class="visually-hidden"><?php esc_html_e( 'Check all', 'racketmanager' ); ?></label></th>
                    <th class=""><?php esc_html_e( 'Name', 'racketmanager' ); ?></th>
                    <th class=""><?php esc_html_e( 'Status', 'racketmanager' ); ?></th>
                    <th class=""><?php esc_html_e( 'Age', 'racketmanager' ); ?></th>
                </tr>
            </thead>
            <?php
            if ( $vm->events ) {
                ?>
                <tbody>
                <?php
                foreach ( $vm->events as $event ) {
                    $event_link_args = [
                        'event_id'       => (string) $event->id,
                        'competition_id' => (string) $vm->competition->id,
                    ];
                    if ( 'tournament' === $competition_type && ! empty( $vm->tournament ) ) {
                        $event_link_args['tournament'] = (string) $vm->tournament->id;
                    }
                    $event_url = \Racketmanager\Public_Api::manage_url( $event_section, 'event', $event_link_args );
                    ?>
                    <tr>
                        <td class="check-column"><input type="checkbox" id="event-select-<?php echo esc_attr( $event->id ); ?>" value="<?php echo esc_html( $event->id ); ?>" name="event[<?php echo esc_html( $event->id ); ?>]" /><label for="event-select-<?php echo esc_attr( $event->id ); ?>" class="visually-hidden"><?php esc_html_e( 'Check', 'racketmanager' ); ?></label></td>
                        <td class=""><a href="<?php echo esc_url( $event_url ); ?>"><?php echo esc_html( $event->name ); ?></a></td>
                        <td class=""><?php echo esc_html( Event_Type_Lookup::label( $event->type ) ); ?></td>
                        <td class=""><?php echo esc_html( Age_Limit_Lookup::label( $event->age_limit ) ); ?></td>
                    </tr>
                    <?php
                }
                ?>
                </tbody>
                <?php
            }
            ?>
        </table>
    </form>
</div>
<div class="mb-3">
    <!-- Add New Event -->
    <a href="<?php echo esc_url( \Racketmanager\Public_Api::manage_url( $event_section, 'event-config', $config_event_args ) ); ?>" class="btn btn-primary submit"><?php esc_html_e( 'Add Event', 'racketmanager' ); ?></a>
</div>
