<?php
declare( strict_types=1 );
/**
 * Tournament Modify Page View Model
 *
 * @package RacketManager
 * @subpackage Admin/View_Models
 */

namespace Racketmanager\Admin\View_Models;

final readonly class Tournament_Modify_Page_View_Model {

    public function __construct(
        public bool $edit,
        public string $form_title,
        public string $form_action,
        public object $tournament,
        public object $fees,
        public array $clubs,
        public array $competitions,
        public array $seasons,
        public array $form_values = array(),
        public array $err_flds = array(),
        public array $err_msgs = array(),
        public array $available_events = array(),
        public array $selected_entry_event_ids = array(),
    ) {
    }

    /**
     * Export legacy template variables for templates/admin/tournament-edit.php.
     *
     * @return array<string,mixed>
     */
    public function to_template_vars(): array {
        return array(
            'edit'             => $this->edit,
            'form_title'       => $this->form_title,
            'form_action'      => $this->form_action,
            'tournament'       => $this->tournament,
            'fees'             => $this->fees,
            'clubs'            => $this->clubs,
            'competitions'     => $this->competitions,
            'seasons'          => $this->seasons,
            'form_values'      => $this->form_values,
            'err_flds'         => $this->err_flds,
            'err_msgs'         => $this->err_msgs,
            'available_events' => $this->available_events,
            'selected_entry_event_ids' => $this->selected_entry_event_ids,
        );
    }
}
