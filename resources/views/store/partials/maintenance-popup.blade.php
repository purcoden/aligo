@php
    $maintPopupSetting = \App\Models\SiteMaintenanceSetting::current();
@endphp
@if ($maintPopupSetting->isPopupActiveNow())
    <div id="aligoMaintPopup"
         class="aligo-mpopup"
         data-popup-version="{{ $maintPopupSetting->popup_version }}"
         role="dialog"
         aria-modal="true"
         aria-labelledby="aligoMaintPopupTitle"
         hidden>
        <div class="aligo-mpopup__backdrop" data-mpopup-close></div>
        <div class="aligo-mpopup__dialog">
            <div class="aligo-mpopup__badge">Pengumuman ALIGO</div>
            @if (filled($maintPopupSetting->popup_title))
                <h2 id="aligoMaintPopupTitle" class="aligo-mpopup__title">{{ $maintPopupSetting->popup_title }}</h2>
            @endif
            @if (filled($maintPopupSetting->popup_message))
                <p class="aligo-mpopup__body">{{ $maintPopupSetting->popup_message }}</p>
            @endif
            <div class="aligo-mpopup__actions">
                <button type="button" class="aligo-mpopup__btn" id="aligoMaintPopupOk" data-mpopup-close>Mengerti</button>
            </div>
        </div>
    </div>
    <style>
        .aligo-mpopup { position: fixed; inset: 0; z-index: 9990; display: flex; align-items: center; justify-content: center; padding: 18px; }
        .aligo-mpopup[hidden] { display: none !important; }
        .aligo-mpopup__backdrop { position: absolute; inset: 0; background: rgba(9, 12, 17, 0.72); backdrop-filter: blur(3px); }
        .aligo-mpopup__dialog {
            position: relative; z-index: 1; width: 100%; max-width: 460px;
            background: #121721; border: 1px solid rgba(198, 198, 42, 0.32);
            border-radius: 18px; padding: 26px 24px 22px; color: #F1F5F9;
            box-shadow: 0 24px 60px rgba(0, 0, 0, 0.55);
        }
        .aligo-mpopup__badge {
            display: inline-block; padding: 4px 11px; border-radius: 999px;
            background: rgba(198, 198, 42, 0.14); border: 1px solid rgba(198, 198, 42, 0.35);
            color: #E8E85A; font-size: 11.5px; font-weight: 700; letter-spacing: 0.04em;
            text-transform: uppercase; margin-bottom: 12px;
        }
        .aligo-mpopup__title { margin: 0 0 10px; font-size: 19px; font-weight: 800; color: #FFFFFF; line-height: 1.3; }
        .aligo-mpopup__body { margin: 0 0 20px; font-size: 14px; line-height: 1.65; color: #CBD5E1; white-space: pre-line; }
        .aligo-mpopup__actions { display: flex; justify-content: flex-end; }
        .aligo-mpopup__btn {
            background: #C6C62A; color: #10242C; border: 0; border-radius: 10px;
            padding: 10px 22px; font-size: 14px; font-weight: 700; cursor: pointer;
            transition: background .15s ease, transform .12s ease;
        }
        .aligo-mpopup__btn:hover { background: #D7D73C; transform: translateY(-1px); }
    </style>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
    (function () {
        var el = document.getElementById('aligoMaintPopup');
        if (!el) return;
        var version = el.getAttribute('data-popup-version') || 'v1';
        var key = 'aligo_dismissed_popup_version';
        var dismissed = null;
        try { dismissed = localStorage.getItem(key); } catch (e) {}
        if (dismissed === version) return;

        el.hidden = false;

        function closePopup() {
            el.hidden = true;
            try { localStorage.setItem(key, version); } catch (e) {}
        }

        el.querySelectorAll('[data-mpopup-close]').forEach(function (node) {
            node.addEventListener('click', closePopup);
        });

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && !el.hidden) {
                closePopup();
            }
        });
    })();
    </script>
@endif
