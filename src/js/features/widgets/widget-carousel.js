// widget-carousel.js
// Native carousel / slider for the RacketManager widget (#clubs.roll-club).
// Replaces the legacy enqueue of wp-content/plugins/racketmanager/js/widget.js and owlCarouselFork.

/**
 * Parse autoplay interval from dataset or attribute.
 * Supports "5000" (from Club_Widget.php), "true" (defaults to 5000ms), or numeric values.
 *
 * @param {HTMLElement} container
 * @returns {number} autoplay interval in milliseconds (0 = disabled)
 */
export function parseAutoplayInterval(container) {
  if (!container) return 0;
  const raw = container.dataset?.autoplay ?? container.getAttribute('data-autoplay');
  if (raw === 'true') {
    return 5000;
  }
  if (raw === 'false' || raw === '0' || raw === null || raw === undefined || raw === '') {
    return 0;
  }
  const num = Number(raw);
  return !isNaN(num) && num > 0 ? num : 0;
}

/**
 * Initialize native carousel on the clubs widget.
 *
 * @returns {object|null} Carousel controller or null if not applicable
 */
export function initializeWidgetCarousel() {
  if (typeof document === 'undefined') return null;

  const container = document.querySelector('#clubs.roll-club');
  if (!container) return null;

  // Avoid double initialization
  if (container.dataset.rmCarouselInit === '1') {
    return container._rmCarouselController || null;
  }

  const items = Array.from(container.querySelectorAll('.club-item'));
  if (items.length === 0) return null;

  container.dataset.rmCarouselInit = '1';
  container.classList.add('carousel');
  container.setAttribute('role', 'region');
  container.setAttribute('aria-roledescription', 'carousel');

  let currentIndex = 0;
  const total = items.length;
  let timer = null;
  let isHovered = false;
  let isFocused = false;
  const isPaused = () => isHovered || isFocused;
  const intervalMs = parseAutoplayInterval(container);

  // Initial setup of items
  items.forEach((item, idx) => {
    item.setAttribute('role', 'group');
    item.setAttribute('aria-roledescription', 'slide');
    item.setAttribute('aria-label', `${idx + 1} of ${total}`);
    if (idx === 0) {
      item.classList.add('active');
      item.style.display = '';
      item.setAttribute('aria-hidden', 'false');
    } else {
      item.classList.remove('active');
      item.style.display = 'none';
      item.setAttribute('aria-hidden', 'true');
    }
  });

  const paginationDots = [];
  let paginationEl = null;

  // If multiple items, create pagination indicators matching legacy owl-pagination / roll-club-pagination
  if (total > 1) {
    paginationEl = document.createElement('div');
    paginationEl.className = 'owl-pagination roll-club-pagination';
    paginationEl.setAttribute('role', 'tablist');

    for (let i = 0; i < total; i++) {
      const dot = document.createElement('button');
      dot.type = 'button';
      dot.className = `owl-page${i === 0 ? ' active' : ''}`;
      dot.setAttribute('role', 'tab');
      dot.setAttribute('aria-label', `Go to slide ${i + 1}`);
      dot.setAttribute('aria-selected', i === 0 ? 'true' : 'false');
      dot.dataset.slideTo = String(i);

      dot.addEventListener('click', (e) => {
        e.preventDefault();
        goTo(i);
        if (!isPaused()) {
          restartAutoplay();
        }
      });

      paginationEl.appendChild(dot);
      paginationDots.push(dot);
    }

    container.appendChild(paginationEl);
  }

  function updateView() {
    items.forEach((item, idx) => {
      const isActive = idx === currentIndex;
      item.classList.toggle('active', isActive);
      item.style.display = isActive ? '' : 'none';
      item.setAttribute('aria-hidden', isActive ? 'false' : 'true');
    });

    paginationDots.forEach((dot, idx) => {
      const isActive = idx === currentIndex;
      dot.classList.toggle('active', isActive);
      dot.setAttribute('aria-selected', isActive ? 'true' : 'false');
    });
  }

  function goTo(index) {
    currentIndex = (index + total) % total;
    updateView();
  }

  function next() {
    goTo(currentIndex + 1);
  }

  function prev() {
    goTo(currentIndex - 1);
  }

  function startAutoplay() {
    if (intervalMs > 0 && total > 1 && !timer && !isPaused()) {
      timer = setInterval(next, intervalMs);
    }
  }

  function stopAutoplay() {
    if (timer) {
      clearInterval(timer);
      timer = null;
    }
  }

  function restartAutoplay() {
    stopAutoplay();
    startAutoplay();
  }

  function handleMouseEnter() {
    isHovered = true;
    stopAutoplay();
  }

  function handleMouseLeave() {
    isHovered = false;
    startAutoplay();
  }

  function handleFocusIn() {
    isFocused = true;
    stopAutoplay();
  }

  function handleFocusOut(e) {
    if (e?.relatedTarget && container.contains(e.relatedTarget)) {
      return;
    }
    isFocused = false;
    startAutoplay();
  }

  if (intervalMs > 0 && total > 1) {
    container.addEventListener('mouseenter', handleMouseEnter);
    container.addEventListener('mouseleave', handleMouseLeave);
    container.addEventListener('focusin', handleFocusIn);
    container.addEventListener('focusout', handleFocusOut);
    startAutoplay();
  }

  const controller = {
    currentIndex: () => currentIndex,
    total: () => total,
    isPaused,
    next,
    prev,
    goTo,
    startAutoplay,
    stopAutoplay,
    destroy: () => {
      stopAutoplay();
      container.removeEventListener('mouseenter', handleMouseEnter);
      container.removeEventListener('mouseleave', handleMouseLeave);
      container.removeEventListener('focusin', handleFocusIn);
      container.removeEventListener('focusout', handleFocusOut);
      if (paginationEl && paginationEl.parentNode) {
        paginationEl.parentNode.removeChild(paginationEl);
      }
      items.forEach((item) => {
        item.style.display = '';
        item.classList.remove('active');
        item.removeAttribute('aria-hidden');
        item.removeAttribute('aria-label');
        item.removeAttribute('role');
        item.removeAttribute('aria-roledescription');
      });
      delete container.dataset.rmCarouselInit;
      delete container._rmCarouselController;
    },
  };

  container._rmCarouselController = controller;
  return controller;
}
