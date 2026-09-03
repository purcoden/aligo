/**
 * calculator.js — Win Rate calculator + shared Magic Wheel / Zodiac
 * star-point calculator.
 *
 * Formulas ported EXACTLY (no approximation) from
 * laravel-app/resources/js/components/calculator.js.
 *
 * DOM contract: see templates/CONTRACT.md.
 * Plain global script — no import/export, no bundler.
 */
(function () {
  'use strict';

  function magicWheelDiamond(poin) {
    if (poin <= 195) {
      return 10800 - 270 * Math.floor(poin / 5);
    }
    return 60 * (200 - poin);
  }

  function zodiacDiamond(poin) {
    if (poin <= 89) {
      return 1700 - 17 * poin;
    }
    return 20 * (100 - poin);
  }

  var DIAMOND_FORMULAS = {
    magicWheelDiamond: magicWheelDiamond,
    zodiacDiamond: zodiacDiamond,
  };

  function calculateWinRate(input) {
    var totalMatch = input.totalMatch;
    var winRateNow = input.winRateNow;
    var target = input.target;

    var match = Number(totalMatch);
    var rateNow = Number(winRateNow);
    var rateTarget = Number(target);

    if (String(totalMatch).trim() === '' || String(winRateNow).trim() === '' || String(target).trim() === '') {
      return { kind: 'error', message: 'Semua kolom wajib diisi.' };
    }
    if (!Number.isFinite(match) || !Number.isFinite(rateNow) || !Number.isFinite(rateTarget)) {
      return { kind: 'error', message: 'Semua kolom harus berupa angka.' };
    }
    if (match < 0) {
      return { kind: 'error', message: 'Total pertandingan tidak boleh negatif.' };
    }
    if (rateNow < 0 || rateNow > 100) {
      return { kind: 'error', message: 'Total win rate saat ini harus di antara 0 dan 100.' };
    }
    if (rateTarget < 0 || rateTarget > 100) {
      return { kind: 'error', message: 'Win rate target harus di antara 0 dan 100.' };
    }
    if (rateTarget >= 100) {
      return { kind: 'error', message: 'Win rate target tidak boleh 100% atau lebih.' };
    }

    var winRateNowFraction = rateNow / 100;
    var targetFraction = rateTarget / 100;
    var currentWins = Math.round(match * winRateNowFraction);

    if (targetFraction <= winRateNowFraction) {
      return { kind: 'reached', target: rateTarget };
    }

    var matchesNeeded = Math.ceil((targetFraction * match - currentWins) / (1 - targetFraction));

    return { kind: 'ok', matches: Math.max(matchesNeeded, 0), target: rateTarget };
  }

  // Exposed for potential reuse/testing.
  window.calculateWinRate = calculateWinRate;
  window.magicWheelDiamond = magicWheelDiamond;
  window.zodiacDiamond = zodiacDiamond;

  /* =========================================================================
   * WINRATE CALCULATOR
   * Markup (see calculator/winrate.blade.php for exact copy):
   *   error   -> result.message verbatim
   *   reached -> `Target win rate ${target}% sudah tercapai dengan performa kamu saat ini.`
   *   ok      -> "Kamu perlu memenangkan {matches} pertandingan berturut-turut
   *               untuk mencapai win rate {target}%."
   * ========================================================================= */
  function initWinrateCalculator(root) {
    var totalMatchInput = root.querySelector('[data-role="total-match"]');
    var winRateNowInput = root.querySelector('[data-role="win-rate-now"]');
    var targetInput = root.querySelector('[data-role="target"]');
    var resultPanel = root.querySelector('[data-role="result-panel"]');
    var resultText = root.querySelector('[data-role="result-text"]');

    var form = root.tagName === 'FORM' ? root : root.querySelector('form');
    if (!form) return;

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var result = calculateWinRate({
        totalMatch: totalMatchInput ? totalMatchInput.value : '',
        winRateNow: winRateNowInput ? winRateNowInput.value : '',
        target: targetInput ? targetInput.value : '',
      });

      if (!resultPanel || !resultText) return;

      resultPanel.hidden = false;
      resultPanel.classList.remove('result-error', 'result-success');

      if (result.kind === 'error') {
        resultPanel.classList.add('result-error');
        resultText.textContent = result.message;
      } else if (result.kind === 'reached') {
        resultPanel.classList.add('result-success');
        resultText.textContent =
          'Target win rate ' + result.target + '% sudah tercapai dengan performa kamu saat ini.';
      } else if (result.kind === 'ok') {
        resultPanel.classList.add('result-success');
        resultText.textContent =
          'Kamu perlu memenangkan ' + result.matches + ' pertandingan berturut-turut untuk mencapai win rate ' +
          result.target + '%.';
      }
    });
  }

  /* =========================================================================
   * STAR POINT CALCULATOR (Magic Wheel / Zodiac, shared component)
   * root: [data-js="star-point-calculator"] data-compute-fn="magicWheelDiamond|zodiacDiamond"
   *       data-max-slider="199|99"
   * ========================================================================= */
  function initStarPointCalculator(root) {
    var computeFnName = root.getAttribute('data-compute-fn');
    var maxSlider = Number(root.getAttribute('data-max-slider')) || 0;
    var fn = DIAMOND_FORMULAS[computeFnName];

    var slider = root.querySelector('[data-role="poin-slider"]');
    var poinValueEl = root.querySelector('[data-role="poin-value"]');
    var diamondValueEl = root.querySelector('[data-role="diamond-value"]');

    if (slider) {
      slider.max = String(maxSlider);
    }

    function render() {
      var poin = slider ? Number(slider.value) : 0;
      var diamond = fn ? fn(poin) : 0;
      if (poinValueEl) poinValueEl.textContent = String(poin);
      if (diamondValueEl) diamondValueEl.textContent = String(diamond);
    }

    if (slider) {
      slider.addEventListener('input', render);
    }

    render();
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-js="winrate-calculator"]').forEach(function (el) {
      initWinrateCalculator(el);
    });
    document.querySelectorAll('[data-js="star-point-calculator"]').forEach(function (el) {
      initStarPointCalculator(el);
    });
  });
})();
