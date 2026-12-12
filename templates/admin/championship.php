<?php
/**
 * Championship admin page
 *
 * @package Racketmanager/Templates
 */

namespace Racketmanager;

use Racketmanager\Admin\View_Models\Cup_Draw_Page_View_Model;
use Racketmanager\Admin\View_Models\League_Standings_Page_View_Model;
use Racketmanager\Application\Admin\DTO\Tournament_Draw_Page_View_Model;

/** @var League_Standings_Page_View_Model|Tournament_Draw_Page_View_Model|Cup_Draw_Page_View_Model|\stdClass $vm */
$tab   = $vm->tab ?? ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- template-scoped variable.
$group = $vm->group ?? '';
/** @var string $tab */
/** @var string $group */
?>
<?php if ( ! empty( $tab ) ) : ?>
<div hidden data-action="activate-tab" data-tabid="<?php echo esc_attr( $tab ); ?>"></div>
<?php endif; ?>

<div class="container">
    <?php require RACKETMANAGER_PATH . 'templates/admin/includes/championship-tabs.php'; ?>
</div>
