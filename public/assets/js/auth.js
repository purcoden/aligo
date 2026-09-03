/**
 * auth.js — demo session auth helper.
 *
 * Ported 1:1 from laravel-app/resources/js/app.js's `Alpine.store('auth', ...)`
 * (which itself mirrors frontend/src/lib/auth-demo.ts and App\Data\AuthDemo).
 *
 * TODO DEMO SEMENTARA — this is NOT a real authentication system. It only
 * checks for the existence of a client-set cookie. Anyone can fake it via
 * DevTools. Replace with real server-side session/JWT verification before
 * go-live.
 *
 * Exposes a single global `window.Auth` object. No build step / bundler is
 * used anywhere in this project, so this file must be loaded as a plain
 * classic <script src="assets/js/auth.js"> tag (NOT type="module") before
 * any other script that references `window.Auth` (main.js, calculator.js
 * is independent, dashboard.js, login/register page inline scripts).
 */
(function () {
  var COOKIE_NAME = 'kinzstore_demo_session';
  var MAX_AGE_SECONDS = 60 * 60 * 8; // 8 jam
  var DEMO_USERNAME = 'admin';
  var DEMO_PASSWORD = 'admin123';

  function isLoggedIn() {
    if (typeof document === 'undefined') return false;
    return document.cookie.split('; ').some(function (c) {
      return c.indexOf(COOKIE_NAME + '=') === 0;
    });
  }

  function login() {
    document.cookie = COOKIE_NAME + '=1; path=/; max-age=' + MAX_AGE_SECONDS + '; samesite=lax';
  }

  function logout() {
    document.cookie = COOKIE_NAME + '=; path=/; max-age=0; samesite=lax';
  }

  window.Auth = {
    COOKIE_NAME: COOKIE_NAME,
    isLoggedIn: isLoggedIn,
    login: login,
    logout: logout,
    DEMO_USERNAME: DEMO_USERNAME,
    DEMO_PASSWORD: DEMO_PASSWORD,
  };
})();
