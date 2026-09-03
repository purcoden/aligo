/**
 * hero-carousel.js — carousel banner di beranda storefront.
 *
 * Sebelumnya ditulis inline di home.blade.php. Dipindah ke berkas eksternal
 * karena situs produksi memasang Content-Security-Policy "script-src 'self'",
 * yang memblokir SEMUA script inline — carousel-nya tidak pernah jalan.
 *
 * Slide-nya dirender server-side dari tabel `banners`, jadi berkas ini hanya
 * menggerakkan yang sudah ada di DOM. JANGAN pakai bersamaan dengan
 * assets/js/carousel.js: keduanya mengincar [data-js="hero-carousel"] yang
 * sama, dan carousel.js masih mengambil datanya dari hero-banners.json bawaan
 * template — banner yang diunggah admin tidak akan pernah muncul.
 */
(function () {
    'use strict';

        document.addEventListener('DOMContentLoaded', function() {
            const carousel = document.querySelector('[data-js="hero-carousel"]');
            if (!carousel) return;

            const track = carousel.querySelector('[data-role="carousel-track"]');
            const slides = Array.from(track.children);
            const dotsContainer = carousel.querySelector('[data-role="carousel-dots"]');
            const dots = dotsContainer ? Array.from(dotsContainer.children) : [];
            const prevBtn = carousel.querySelector('[data-role="carousel-prev"]');
            const nextBtn = carousel.querySelector('[data-role="carousel-next"]');

            if (slides.length <= 1) return;

            let currentIndex = 0;
            let slideInterval;

            function updateCarousel(index) {
                currentIndex = index;

                // Pergeseran Track
                track.style.transform = `translateX(-${currentIndex * 100}%)`;

                // Status dots: aligo-ui.css menatanya lewat .carousel-dot.is-active
                // saja — utility Tailwind (bg-primary/bg-white/50) sudah tidak
                // dimuat lagi di storefront.
                dots.forEach((dot, i) => {
                    const active = i === currentIndex;
                    dot.classList.toggle('is-active', active);
                    dot.setAttribute('aria-current', String(active));
                });

                // Update accessibility attribute
                slides.forEach((slide, i) => {
                    slide.setAttribute('aria-hidden', i === currentIndex ? 'false' : 'true');
                });
            }

            function nextSlide() {
                const next = (currentIndex + 1) % slides.length;
                updateCarousel(next);
            }

            function prevSlide() {
                const prev = (currentIndex - 1 + slides.length) % slides.length;
                updateCarousel(prev);
            }

            function startAutoplay() {
                stopAutoplay();
                slideInterval = setInterval(nextSlide, 3500);
            }

            function stopAutoplay() {
                if (slideInterval) clearInterval(slideInterval);
            }

            // Click event tombol Next & Prev
            if (nextBtn) {
                nextBtn.addEventListener('click', () => {
                    nextSlide();
                    startAutoplay();
                });
            }

            if (prevBtn) {
                prevBtn.addEventListener('click', () => {
                    prevSlide();
                    startAutoplay();
                });
            }

            // Click listener dots
            dots.forEach((dot, i) => {
                dot.addEventListener('click', () => {
                    updateCarousel(i);
                    startAutoplay();
                });
            });

            carousel.addEventListener('mouseenter', stopAutoplay);
            carousel.addEventListener('mouseleave', startAutoplay);

            startAutoplay();
        });
})();
