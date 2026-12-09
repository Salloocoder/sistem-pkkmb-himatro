(() => {
    const carousel = document.getElementById('home-committee-carousel');
    const indicators = document.getElementById('home-committee-indicators');
    if (!carousel || !indicators) return;

    const dots = Array.from(indicators.querySelectorAll('.home-hero-gallery-indicator'));
    const totalSlides = carousel.querySelectorAll('.carousel-item').length;
    let pointerStart = null;

    carousel.addEventListener('slid.bs.carousel', (event) => {
        const firstVisibleIndex = totalSlides <= dots.length
            ? 0
            : Math.min(Math.max(event.to - 1, 0), totalSlides - dots.length);

        dots.forEach((dot, dotIndex) => {
            const slideIndex = firstVisibleIndex + dotIndex;
            const isActive = slideIndex === event.to;

            dot.dataset.bsSlideTo = String(slideIndex);
            dot.setAttribute('aria-label', `Tampilkan slide ${slideIndex + 1}`);
            dot.classList.toggle('active', isActive);

            if (isActive) {
                dot.setAttribute('aria-current', 'true');
            } else {
                dot.removeAttribute('aria-current');
            }
        });
    });

    carousel.addEventListener('pointerdown', (event) => {
        if (event.pointerType !== 'mouse' || event.button !== 0 || event.target.closest('button, a')) return;

        pointerStart = { x: event.clientX, y: event.clientY };
        carousel.setPointerCapture(event.pointerId);
        carousel.classList.add('is-dragging');
        event.preventDefault();
    });

    carousel.addEventListener('pointerup', (event) => {
        if (!pointerStart) return;

        const deltaX = event.clientX - pointerStart.x;
        const deltaY = event.clientY - pointerStart.y;
        pointerStart = null;
        carousel.classList.remove('is-dragging');

        if (Math.abs(deltaX) < 40 || Math.abs(deltaX) <= Math.abs(deltaY)) return;

        const instance = bootstrap.Carousel.getOrCreateInstance(carousel);
        if (deltaX < 0) {
            instance.next();
        } else {
            instance.prev();
        }
    });

    carousel.addEventListener('pointercancel', () => {
        pointerStart = null;
        carousel.classList.remove('is-dragging');
    });
})();
