/**
 * @jest-environment jsdom
 */

import { initializeWidgetCarousel, parseAutoplayInterval } from '../../../../src/js/features/widgets/widget-carousel.js';

describe('features/widgets/widget-carousel', () => {
    beforeEach(() => {
        // In WordPress with noConflict, window.$ is undefined
        delete window.$;
        delete window.jQuery;
        document.body.innerHTML = `
            <div id="clubs" class="roll-club" data-autoplay="5000">
                <div class="club-item">
                    <div class="club-content">
                        <h4 class="name"><a href="/clubs/westcliff/">Westcliff Lawn Tennis Club</a></h4>
                        <p>6 grass courts, 4 floodlit hard courts</p>
                        <p>London Road, Westcliff-on-Sea</p>
                    </div>
                </div>
                <div class="club-item">
                    <div class="club-content">
                        <h4 class="name"><a href="/clubs/leigh/">Leigh Road Baptist LTC</a></h4>
                        <p>3 floodlit artificial clay courts</p>
                        <p>Marguerite Drive, Leigh-on-Sea</p>
                    </div>
                </div>
                <div class="club-item">
                    <div class="club-content">
                        <h4 class="name"><a href="/clubs/thorpecourt/">Thorpe Court Tennis Club</a></h4>
                        <p>4 hard courts</p>
                        <p>Thorpe Bay, Southend-on-Sea</p>
                    </div>
                </div>
            </div>
            <a href="/clubs" class="roll-button more-button">See all our clubs</a>
        `;
        jest.useFakeTimers();
    });

    afterEach(() => {
        jest.useRealTimers();
        jest.restoreAllMocks();
        document.body.innerHTML = '';
    });

    describe('parseAutoplayInterval', () => {
        test('parses numeric string intervals from dataset or attribute', () => {
            const el = document.createElement('div');
            el.dataset.autoplay = '5000';
            expect(parseAutoplayInterval(el)).toBe(5000);

            el.dataset.autoplay = '3500';
            expect(parseAutoplayInterval(el)).toBe(3500);
        });

        test('parses boolean "true" as 5000ms default', () => {
            const el = document.createElement('div');
            el.dataset.autoplay = 'true';
            expect(parseAutoplayInterval(el)).toBe(5000);
        });

        test('returns 0 for "false", "0", negative, invalid or missing values', () => {
            const el = document.createElement('div');
            expect(parseAutoplayInterval(el)).toBe(0);

            el.dataset.autoplay = 'false';
            expect(parseAutoplayInterval(el)).toBe(0);

            el.dataset.autoplay = '0';
            expect(parseAutoplayInterval(el)).toBe(0);

            el.dataset.autoplay = '-1000';
            expect(parseAutoplayInterval(el)).toBe(0);

            el.dataset.autoplay = 'not-a-number';
            expect(parseAutoplayInterval(el)).toBe(0);
        });
    });

    describe('initializeWidgetCarousel', () => {
        test('does nothing when container is missing', () => {
            document.getElementById('clubs').remove();
            const controller = initializeWidgetCarousel();
            expect(controller).toBeNull();
        });

        test('does nothing when container is already initialized', () => {
            const container = document.getElementById('clubs');
            container.dataset.rmCarouselInit = '1';
            const controller = initializeWidgetCarousel();
            expect(controller).toBeNull();
        });

        test('does nothing when container has no .club-item children', () => {
            const container = document.getElementById('clubs');
            container.innerHTML = '';
            const controller = initializeWidgetCarousel();
            expect(controller).toBeNull();
            expect(container.dataset.rmCarouselInit).toBeUndefined();
        });

        test('initializes carousel with realistic Club_Widget markup without jQuery or window.$', () => {
            const container = document.getElementById('clubs');
            expect(window.$).toBeUndefined();
            expect(window.jQuery).toBeUndefined();

            const controller = initializeWidgetCarousel();

            expect(controller).not.toBeNull();
            expect(container.dataset.rmCarouselInit).toBe('1');
            expect(container.classList.contains('carousel')).toBe(true);
            expect(container.getAttribute('role')).toBe('region');
            expect(container.getAttribute('aria-roledescription')).toBe('carousel');

            const items = container.querySelectorAll('.club-item');
            expect(items.length).toBe(3);

            // First item active, others hidden
            expect(items[0].classList.contains('active')).toBe(true);
            expect(items[0].style.display).toBe('');
            expect(items[0].getAttribute('aria-hidden')).toBe('false');

            expect(items[1].classList.contains('active')).toBe(false);
            expect(items[1].style.display).toBe('none');
            expect(items[1].getAttribute('aria-hidden')).toBe('true');

            expect(items[2].classList.contains('active')).toBe(false);
            expect(items[2].style.display).toBe('none');
            expect(items[2].getAttribute('aria-hidden')).toBe('true');

            // Pagination dots rendered matching legacy owl-pagination / roll-club-pagination
            const pagination = container.querySelector('.owl-pagination.roll-club-pagination');
            expect(pagination).not.toBeNull();
            const dots = pagination.querySelectorAll('.owl-page');
            expect(dots.length).toBe(3);
            expect(dots[0].classList.contains('active')).toBe(true);
            expect(dots[0].getAttribute('aria-selected')).toBe('true');
            expect(dots[1].classList.contains('active')).toBe(false);
        });

        test('clicking pagination dots changes active slide', () => {
            const container = document.getElementById('clubs');
            initializeWidgetCarousel();

            const items = container.querySelectorAll('.club-item');
            const dots = container.querySelectorAll('.owl-page');

            // Click dot 2 (index 1)
            dots[1].click();

            expect(items[0].classList.contains('active')).toBe(false);
            expect(items[0].style.display).toBe('none');
            expect(items[1].classList.contains('active')).toBe(true);
            expect(items[1].style.display).toBe('');
            expect(dots[1].classList.contains('active')).toBe(true);
            expect(dots[0].classList.contains('active')).toBe(false);
        });

        test('autoplay advances slides automatically every 5000ms', () => {
            const container = document.getElementById('clubs');
            initializeWidgetCarousel();

            const items = container.querySelectorAll('.club-item');
            expect(items[0].classList.contains('active')).toBe(true);

            // Advance time 5000ms -> slide 1
            jest.advanceTimersByTime(5000);
            expect(items[0].classList.contains('active')).toBe(false);
            expect(items[1].classList.contains('active')).toBe(true);

            // Advance another 5000ms -> slide 2
            jest.advanceTimersByTime(5000);
            expect(items[1].classList.contains('active')).toBe(false);
            expect(items[2].classList.contains('active')).toBe(true);

            // Advance another 5000ms -> loops back to slide 0
            jest.advanceTimersByTime(5000);
            expect(items[2].classList.contains('active')).toBe(false);
            expect(items[0].classList.contains('active')).toBe(true);
        });

        test('pauses autoplay on mouseenter and resumes on mouseleave', () => {
            const container = document.getElementById('clubs');
            initializeWidgetCarousel();

            const items = container.querySelectorAll('.club-item');
            expect(items[0].classList.contains('active')).toBe(true);

            // Hover container
            container.dispatchEvent(new Event('mouseenter'));

            // Advance time - should stay on slide 0 while hovered
            jest.advanceTimersByTime(10000);
            expect(items[0].classList.contains('active')).toBe(true);

            // Leave container
            container.dispatchEvent(new Event('mouseleave'));

            // Advance time 5000ms - should advance to slide 1
            jest.advanceTimersByTime(5000);
            expect(items[1].classList.contains('active')).toBe(true);
        });

        test('keeps autoplay paused when clicking pagination dot while hovered or focused', () => {
            const container = document.getElementById('clubs');
            initializeWidgetCarousel();

            const items = container.querySelectorAll('.club-item');
            const dots = container.querySelectorAll('.owl-page');

            // Mouse enters container (e.g. user hovers over widget)
            container.dispatchEvent(new Event('mouseenter'));

            // Click dot 2 (index 1)
            dots[1].click();
            expect(items[1].classList.contains('active')).toBe(true);

            // Advance time 10000ms - since still hovered, autoplay must NOT have restarted
            jest.advanceTimersByTime(10000);
            expect(items[1].classList.contains('active')).toBe(true);
            expect(items[2].classList.contains('active')).toBe(false);

            // Once mouse leaves, autoplay resumes
            container.dispatchEvent(new Event('mouseleave'));
            jest.advanceTimersByTime(5000);
            expect(items[2].classList.contains('active')).toBe(true);
        });

        test('stays paused when mouse leaves while focus is still inside the carousel', () => {
            const container = document.getElementById('clubs');
            const controller = initializeWidgetCarousel();

            const items = container.querySelectorAll('.club-item');
            const dots = container.querySelectorAll('.owl-page');

            container.dispatchEvent(new Event('mouseenter'));
            dots[1].dispatchEvent(new Event('focusin', { bubbles: true }));
            expect(controller.isPaused()).toBe(true);

            // Mouse leaves but focus remains inside
            container.dispatchEvent(new Event('mouseleave'));
            expect(controller.isPaused()).toBe(true);
            jest.advanceTimersByTime(10000);
            expect(items[0].classList.contains('active')).toBe(true);

            // Focus leaves the carousel entirely -> autoplay resumes
            dots[1].dispatchEvent(new FocusEvent('focusout', { bubbles: true, relatedTarget: null }));
            expect(controller.isPaused()).toBe(false);
            jest.advanceTimersByTime(5000);
            expect(items[1].classList.contains('active')).toBe(true);
        });

        test('focus moving between elements inside the carousel does not resume autoplay', () => {
            const container = document.getElementById('clubs');
            const controller = initializeWidgetCarousel();

            const items = container.querySelectorAll('.club-item');
            const dots = container.querySelectorAll('.owl-page');

            dots[0].dispatchEvent(new Event('focusin', { bubbles: true }));
            dots[0].dispatchEvent(new FocusEvent('focusout', { bubbles: true, relatedTarget: dots[1] }));
            expect(controller.isPaused()).toBe(true);
            jest.advanceTimersByTime(10000);
            expect(items[0].classList.contains('active')).toBe(true);
        });

        test('supports single item without pagination or autoplay', () => {
            const container = document.getElementById('clubs');
            container.innerHTML = `
                <div class="club-item">
                    <div class="club-content"><h4 class="name">Only Club</h4></div>
                </div>
            `;

            const controller = initializeWidgetCarousel();
            expect(controller).not.toBeNull();
            expect(container.querySelector('.owl-pagination')).toBeNull();

            // Advancing time does not change state or throw
            jest.advanceTimersByTime(10000);
            const item = container.querySelector('.club-item');
            expect(item.classList.contains('active')).toBe(true);
            expect(item.style.display).toBe('');
        });

        test('controller allows manual next, prev, goTo, and destroy teardown', () => {
            const container = document.getElementById('clubs');
            const controller = initializeWidgetCarousel();

            expect(controller.currentIndex()).toBe(0);
            controller.next();
            expect(controller.currentIndex()).toBe(1);
            controller.prev();
            expect(controller.currentIndex()).toBe(0);
            controller.goTo(2);
            expect(controller.currentIndex()).toBe(2);

            // Teardown
            controller.destroy();
            expect(container.dataset.rmCarouselInit).toBeUndefined();
            expect(container.querySelector('.owl-pagination')).toBeNull();
        });
    });
});
