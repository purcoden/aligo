/**
 * carousel.js — hero banner carousel.
 *
 * Ported 1:1 from Alpine.data('heroCarousel', ...) in
 * laravel-app/resources/js/app.js and
 * laravel-app/resources/views/components/layout/hero-carousel.blade.php.
 *
 * Banners are fetched from assets/data/hero-banners.json rather than
 * embedded via a data-banners attribute, to avoid inlining a potentially
 * large JSON blob into the page HTML.
 *
 * DOM contract: see templates/CONTRACT.md.
 * Plain global script — no import/export, no bundler.
 */
(function () {
  'use strict';

  var AUTO_SLIDE_MS = 5000;
  var SWIPE_THRESHOLD_PX = 40;

  function initHeroCarousel(root) {
    var trackEl = root.querySelector('[data-role="carousel-track"]');
    var dots = Array.prototype.slice.call(root.querySelectorAll('[data-role="carousel-dot"]'));
    var prevBtn = root.querySelector('[data-role="carousel-prev"]');
    var nextBtn = root.querySelector('[data-role="carousel-next"]');
    var slides = trackEl ? Array.prototype.slice.call(trackEl.children) : [];

    var banners = [];
    var active = 0;
    var isHovering = false;
    var touchStartX = null;
    var intervalId = null;

    function render() {
      if (trackEl) trackEl.style.transform = 'translateX(-' + active * 100 + '%)';
      slides.forEach(function (slide, i) {
        slide.setAttribute('aria-hidden', String(active !== i));
      });
      dots.forEach(function (dot, i) {
        var isActive = active === i;
        dot.setAttribute('aria-current', String(isActive));
        dot.classList.toggle('is-active', isActive);
      });
    }

    function goTo(index) {
      var total = banners.length;
      if (total === 0) return;
      active = ((index % total) + total) % total;
      render();
      restartAutoSlide();
    }

    function goNext() {
      goTo(active + 1);
    }

    function goPrev() {
      goTo(active - 1);
    }

    function startAutoSlide() {
      if (banners.length <= 1 || isHovering) return;
      intervalId = setInterval(function () {
        if (document.hidden) return;
        active = (active + 1) % banners.length;
        render();
      }, AUTO_SLIDE_MS);
    }

    function stopAutoSlide() {
      if (intervalId) {
        clearInterval(intervalId);
        intervalId = null;
      }
    }

    function restartAutoSlide() {
      stopAutoSlide();
      startAutoSlide();
    }

    function onTouchStart(e) {
      touchStartX = e.touches[0].clientX;
    }

    function onTouchEnd(e) {
      if (touchStartX === null) return;
      var deltaX = e.changedTouches[0].clientX - touchStartX;
      touchStartX = null;
      if (Math.abs(deltaX) < SWIPE_THRESHOLD_PX) return;
      if (deltaX < 0) goNext();
      else goPrev();
    }

    function onKeydown(e) {
      if (e.key === 'ArrowLeft') {
        e.preventDefault();
        goPrev();
      } else if (e.key === 'ArrowRight') {
        e.preventDefault();
        goNext();
      }
    }

    root.addEventListener('mouseenter', function () {
      isHovering = true;
      restartAutoSlide();
    });
    root.addEventListener('mouseleave', function () {
      isHovering = false;
      restartAutoSlide();
    });
    root.addEventListener('touchstart', onTouchStart, { passive: true });
    root.addEventListener('touchend', onTouchEnd);
    root.addEventListener('keydown', onKeydown);
    if (prevBtn) prevBtn.addEventListener('click', goPrev);
    if (nextBtn) nextBtn.addEventListener('click', goNext);
    dots.forEach(function (dot, i) {
      dot.addEventListener('click', function () {
        goTo(i);
      });
    });

    fetch('/assets/data/hero-banners.json')
      .then(function (r) { return r.json(); })
      .then(function (loaded) {
        banners = loaded || [];
        render();
        startAutoSlide();
      })
      .catch(function (err) {
        console.error('Failed to load hero banners', err);
      });
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-js="hero-carousel"]').forEach(function (el) {
      initHeroCarousel(el);
    });
  });
})();
