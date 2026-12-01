/**
 * Tournament and cup match drag-and-drop scheduler entrypoint.
 *
 * @module admin/draggable
 */

import { initMatchDraggable } from '../features/tournaments/match-draggable.js';

if (typeof document !== 'undefined') {
    initMatchDraggable(document);
}
