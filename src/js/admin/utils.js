import { registerAdminActions, checkAll, setShortcode } from '../features/admin/admin-actions.js';

(function(){
  // Ensure global namespace exists (match templates: Racketmanager)
  window.Racketmanager = window.Racketmanager || {};
  window.Racketmanager.checkAll = checkAll;
  window.Racketmanager.setShortcode = window.Racketmanager.setShortcode || setShortcode;
  window.Racketmanager.registerAdminActions = registerAdminActions;
})();

// Register delegated listeners immediately: they are bound to the document, so they
// do not need the DOM to be ready, and this catches iframe 'load' events that can fire
// before DOMContentLoaded. Registration is idempotent.
if (typeof document !== 'undefined') {
  window.Racketmanager.registerAdminActions(document);
}
