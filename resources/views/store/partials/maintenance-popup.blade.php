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
        <div class="aligo-mpopup__backdrop"></div>
        <div class="aligo-mpopup__dialog">
            <div class="aligo-mpopup__label">Pengumuman ALIGO</div>
            @if (filled($maintPopupSetting->popup_title))
                <h2 id="aligoMaintPopupTitle" class="aligo-mpopup__title">{{ $maintPopupSetting->popup_title }}</h2>
            @endif
            @if (filled($maintPopupSetting->popup_message))
                <div class="aligo-mpopup__body">{{ $maintPopupSetting->popup_message }}</div>
            @endif
            <div class="aligo-mpopup__actions">
                <button type="button" class="aligo-mpopup__btn" id="aligoMaintPopupOk">Mengerti</button>
            </div>
        </div>
    </div>
    <style>
        .aligo-mpopup {
            position: fixed; inset: 0; z-index: 9990;
            display: flex; align-items: center; justify-content: center;
            padding: 20px;
        }
        .aligo-mpopup[hidden] { display: none !important; }
        .aligo-mpopup__backdrop {
            position: absolute; inset: 0;
            background: rgba(9, 12, 17, 0.78);
            backdrop-filter: blur(4px);
        }
        .aligo-mpopup__dialog {
            position: relative; z-index: 1; width: 100%; max-width: 460px;
            background: #121721; border: 1px solid rgba(255, 255, 255, 0.12);
            border-radius: 18px; padding: 28px 26px 24px; color: #F1F5F9;
            box-shadow: 0 24px 64px rgba(0, 0, 0, 0.60); text-align: left;
        }
        .aligo-mpopup__label {
            font-size: 11.5px; font-weight: 700; letter-spacing: 0.08em;
            text-transform: uppercase; color: #C6C62A; margin-bottom: 10px;
        }
        .aligo-mpopup__title {
            margin: 0 0 12px; font-size: 20px; font-weight: 800;
            color: #FFFFFF; line-height: 1.35;
        }
        .aligo-mpopup__body {
            margin: 0 0 24px; font-size: 14.5px; line-height: 1.7;
            color: #CBD5E1; white-space: pre-line;
        }
        .aligo-mpopup__actions { display: flex; justify-content: flex-end; }
        .aligo-mpopup__btn {
            width: 100%; background: #C6C62A; color: #10242C; border: 0;
            border-radius: 12px; padding: 12px 22px; font-size: 14.5px;
            font-weight: 800; cursor: pointer;
            transition: background .15s ease, transform .12s ease;
        }
        .aligo-mpopup__btn:hover { background: #D7D73C; transform: translateY(-1px); }
        .aligo-mpopup__btn:focus-visible { outline: 2px solid #FFFFFF; outline-offset: 2px; }
        @media (max-width: 480px) {
            .aligo-mpopup__dialog { padding: 22px 20px 20px; border-radius: 16px; }
            .aligo-mpopup__title { font-size: 18px; }
            .aligo-mpopup__body { font-size: 14px; }
        }
    </style>
    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
    (function () {
        var el = document.getElementById('aligoMaintPopup');
        var okBtn = document.getElementById('aligoMaintPopupOk');
        if (!el || !okBtn) return;
        var version = el.getAttribute('data-popup-version') || 'v1';
        var key = 'aligo_dismissed_popup_version';
        var dismissed = null;
        try { dismissed = localStorage.getItem(key); } catch (e) {}
        if (dismissed === version) return;

        el.hidden = false;
        okBtn.focus();

        // Isolasi event backdrop & keyboard: klik backdrop, klik isi popup, maupun Escape tidak boleh menutup popup.
        var backdrop = el.querySelector('.aligo-mpopup__backdrop');
        if (backdrop) {
            ['click', 'mousedown', 'pointerdown'].forEach(function (evtName) {
                backdrop.addEventListener(evtName, function (e) {
                    e.preventDefault();
                    e.stopPropagation();
                });
            });
        }

        el.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
            }
        });

        // Popup HANYA boleh ditutup melalui klik tombol "Mengerti".
        okBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            el.hidden = true;
            try { localStorage.setItem(key, version); } catch (err) {}
        });
    })();
    </script>
@endif
