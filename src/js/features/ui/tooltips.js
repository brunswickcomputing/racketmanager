
/**
 * Bootstrap tooltip initialization
 */

export function initializeTooltips(root = document) {
    if (typeof bootstrap === 'undefined' || !bootstrap.Tooltip) {
        return [];
    }
    const elements = root.querySelectorAll('[data-bs-toggle="tooltip"]');
    const instances = [];
    elements.forEach((el) => {
        const existing = typeof bootstrap.Tooltip.getInstance === 'function'
            ? bootstrap.Tooltip.getInstance(el)
            : null;
        if (existing && typeof existing.dispose === 'function') {
            existing.dispose();
        }
        instances.push(new bootstrap.Tooltip(el));
    });
    return instances;
}
