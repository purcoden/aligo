@php
    $ga4Id = trim((string) config('storefront.ga4_measurement_id', ''));
    $ga4Enabled = config('storefront.ga4_enabled');
    $ga4Active = $ga4Id !== '' && ($ga4Enabled === null ? app()->environment('production') : (bool) $ga4Enabled);
    $cspNonce = request()->attributes->get('csp_nonce');
@endphp
@if ($ga4Active)
    <script async src="https://www.googletagmanager.com/gtag/js?id={{ $ga4Id }}"></script>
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

                    document.addEventListener('click', function (ev) {
                        var skuBtn = ev.target && ev.target.closest ? ev.target.closest('[data-sku-id], .pp-sku, .pp-item') : null;
                        if (skuBtn) {
                            var price = Number(skuBtn.getAttribute('data-price') || skuBtn.getAttribute('data-sell-price') || 0) || 0;
                            var skuName = (skuBtn.getAttribute('data-name') || skuBtn.textContent || '').trim().slice(0, 80);
                            var skuCode = skuBtn.getAttribute('data-code') || skuBtn.getAttribute('data-sku-id') || slug;
                            selectedItem = { item_id: String(skuCode), item_name: skuName || catName, price: price, quantity: 1 };
                            track('select_item', {
                                item_list_name: catName,
                                currency: 'IDR',
                                value: price,
                                items: [selectedItem]
                            });
                            return;
                        }

                        var payBtn = ev.target && ev.target.closest ? ev.target.closest('[data-payment-channel], .pp-method, .pp-pay-method') : null;
                        if (payBtn) {
                            selectedPayment = payBtn.getAttribute('data-payment-channel') || payBtn.getAttribute('data-channel') || 'payment_method';
                            track('add_payment_info', {
                                currency: 'IDR',
                                value: selectedItem ? selectedItem.price : 0,
                                payment_type: String(selectedPayment),
                                items: selectedItem ? [selectedItem] : [{ item_id: slug, item_name: catName, quantity: 1 }]
                            });
                            return;
                        }

                        var submitBtn = ev.target && ev.target.closest ? ev.target.closest('#ppSubmitBtn, [data-role="checkout-submit"], .pp-submit-btn') : null;
                        if (submitBtn && !submitBtn.disabled) {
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
