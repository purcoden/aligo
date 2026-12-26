@php
    $ga4Id = trim((string) config('storefront.ga4_measurement_id', ''));
    $ga4Enabled = config('storefront.ga4_enabled');
    $ga4Active = $ga4Id !== '' && ($ga4Enabled === null ? app()->environment('production') : (bool) $ga4Enabled);
    $cspNonce = request()->attributes->get('csp_nonce');
@endphp
@if ($ga4Active)
    <script @if ($cspNonce) nonce="{{ $cspNonce }}" @endif>
        window.dataLayer = window.dataLayer || [];
        function gtag(){dataLayer.push(arguments);}
        gtag('js', new Date());
        gtag('set', 'allow_google_signals', false);
        gtag('set', 'allow_ad_personalization_signals', false);
        gtag('config', @json($ga4Id), {
            anonymize_ip: true,
            send_page_view: true
        });

        (function () {
            var ga4Loaded = false;
            var ga4Src = 'https://www.googletagmanager.com/gtag/js?id=' + @json($ga4Id);
            function loadGa4() {
                if (ga4Loaded) return;
                ga4Loaded = true;
                var s = document.createElement('script');
                s.async = true;
                s.src = ga4Src;
                document.head.appendChild(s);
            }
            function scheduleGa4() {
                setTimeout(function () {
                    if (typeof window.requestIdleCallback === 'function') {
                        window.requestIdleCallback(loadGa4, { timeout: 2000 });
                    } else {
                        loadGa4();
                    }
                }, 3500);
            }
            if (document.readyState === 'complete') {
                scheduleGa4();
            } else {
                window.addEventListener('load', scheduleGa4, { once: true });
            }
            ['pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(function (evt) {
                window.addEventListener(evt, loadGa4, { once: true, passive: true });
            });
            document.addEventListener('DOMContentLoaded', function () {
                if (document.querySelector('[data-ga4-purchase]')) {
                    loadGa4();
                }
            });

            function track(name, params) {
                if (typeof window.gtag !== 'function') return;
                window.gtag('event', name, params || {});
            }

            window.AligoAnalytics = { track: track };

            document.addEventListener('DOMContentLoaded', function () {
                var panel = document.querySelector('[data-pp-category-slug]') || document.querySelector('.pp-panel');
                var catName = document.querySelector('h1') ? document.querySelector('h1').textContent.trim() : document.title;
                var path = window.location.pathname || '';

                if (path.indexOf('/produk/') === 0) {
                    var slug = path.replace(/^\/produk\//, '').split('/')[0] || 'product';
                    track('view_item', {
                        currency: 'IDR',
                        items: [{ item_id: slug, item_name: catName, quantity: 1 }]
                    });

                    var selectedItem = null;
                    var selectedPayment = null;

                    function parseIdrPrice(text) {
                        var digits = String(text || '').replace(/\D+/g, '');
                        return digits ? Number(digits) : 0;
                    }

                    document.addEventListener('click', function (ev) {
                        var skuBtn = ev.target && ev.target.closest ? ev.target.closest('.pp-nominal-btn[data-nominal-id]:not([disabled])') : null;
                        if (skuBtn) {
                            var nameEl = skuBtn.querySelector('.pp-nominal-btn__name');
                            var priceEl = skuBtn.querySelector('.pp-nominal-btn__price');
                            var price = parseIdrPrice(priceEl ? priceEl.textContent : '');
                            var skuName = (nameEl ? nameEl.textContent : skuBtn.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 80);
                            var skuId = String(skuBtn.getAttribute('data-nominal-id') || slug);
                            selectedItem = { item_id: skuId, item_name: skuName || catName, price: price, quantity: 1 };
                            track('select_item', {
                                item_list_name: catName,
                                currency: 'IDR',
                                value: price,
                                items: [selectedItem]
                            });
                            return;
                        }

                        var payBtn = ev.target && ev.target.closest ? ev.target.closest('.pp-pay-tile[data-method-key]:not([disabled])') : null;
                        if (payBtn) {
                            var rawKey = String(payBtn.getAttribute('data-method-key') || 'payment_method').trim();
                            // Hanya simpan kode metode pembayaran yang aman (tanpa data akun/pribadi)
                            selectedPayment = rawKey.replace(/[^a-zA-Z0-9_:-]/g, '').slice(0, 48) || 'payment_method';
                            track('add_payment_info', {
                                currency: 'IDR',
                                value: selectedItem ? selectedItem.price : 0,
                                payment_type: selectedPayment,
                                items: selectedItem ? [selectedItem] : [{ item_id: slug, item_name: catName, quantity: 1 }]
                            });
                            return;
                        }

                        var submitBtn = ev.target && ev.target.closest ? ev.target.closest('[data-role="pp-confirm-submit"]:not([disabled])') : null;
                        if (submitBtn) {
                            track('begin_checkout', {
                                currency: 'IDR',
                                value: selectedItem ? selectedItem.price : 0,
                                items: selectedItem ? [selectedItem] : [{ item_id: slug, item_name: catName, quantity: 1 }]
                            });
                        }
                    });
                }

                var purchaseEl = document.querySelector('[data-ga4-purchase]');
                if (purchaseEl) {
                    try {
                        var payload = JSON.parse(purchaseEl.getAttribute('data-ga4-purchase') || '{}');
                        if (payload && payload.transaction_id) {
                            var dedupKey = 'aligo_ga4_purchase_' + payload.transaction_id;
                            if (!window.localStorage.getItem(dedupKey)) {
                                track('purchase', payload);
                                window.localStorage.setItem(dedupKey, '1');
                            }
                        }
                    } catch (e) {}
                }
            });
        })();
    </script>
@endif
