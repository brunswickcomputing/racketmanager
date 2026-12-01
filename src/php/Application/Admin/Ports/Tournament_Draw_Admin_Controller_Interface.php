<?php
declare( strict_types=1 );
/**
 * Tournament Draw Admin Controller Interface
 *
 * @package RacketManager
 * @subpackage Application/Admin/Ports
 */

namespace Racketmanager\Application\Admin\Ports;

/**
 * Contract for tournament draw administration controller.
 */
interface Tournament_Draw_Admin_Controller_Interface {
    /**
     * Controller for admin.php?page=racketmanager-tournaments&view=draw
     *
     * @param array $query Typically $_GET
     * @param array $post  Typically $_POST
     * @return array{view_model:\Racketmanager\Admin\View_Models\Tournament_Draw_Page_View_Model, redirect_tab:string, redirect?:string, message?:string, message_type?:bool|string}
     */
    public function draw_page( array $query, array $post ): array;
}
