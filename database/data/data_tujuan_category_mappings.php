<?php

/*
|--------------------------------------------------------------------------
| Mapping klasifikasi "Data Tujuan" per service_categories
|--------------------------------------------------------------------------
|
| Sumber: audit form order VIPayment (/order/game/<slug>, /order/<kategori>,
| /library/ajax/service-socmed) + audit katalog Aligo. Bukan tebakan substring —
| bila audit tidak yakin, kategori TIDAK dimasukkan ke sini (input_type NULL / REVIEW).
|
| Audit ronde 2 (2026-09-11):
|   - server_options tiap game_id_server dicek value-vs-label ke <option value> VIP:
|     tom-jerry (Asia|Asia Server), love-and-deepspace (Asia|81 dst), ace-racer
|     (label CJK -> value slug) diperbaiki; chimeraland/lifeafter/marvel-duel/tank-company
|     dienumerasi penuh.
|   - Game server list BESAR & tumbuh (Tower of Fantasy, Astral Guardians, Age of
|     Empires Mobile, Be The King, Dynasty Heroes, RagnaroK X, Dragon Nest 2) dipindah
|     ke game_id_server_text: VIP <option value> == label, jadi teks bebas yg diketik
|     PERSIS = payload identik dgn form VIP; menghindari dropdown ribuan opsi yg cepat
|     basi (server baru -> pelanggan tak bisa order).
|   - Kategori TETAP REVIEW (dibiarkan di luar mapping -> preset `generic`):
|       34 ChatGPT, 64 Getcontact Premium, 110 Perplexity AI, 120 Ragnarok Origin
|         -> tidak lagi terdaftar di VIP, form tak bisa diverifikasi.
|       37 Conquer Online (Point Card) -> VIP hanya field "Masukan Nomor" tanpa
|         keterangan; tak ada bukti nomor apa.
|
| Audit ronde 3 (2026-09-18) — Netflix Premium:
|   106 Netflix Premium sebelumnya REVIEW ("VIP butuh form khusus Nama Device +
|   Tipe Device, belum ada preset yg cocok"). Preset `device_type` dibuat khusus
|   untuk pola ini (config('vipayment.account_fields.presets.device_type')):
|   Data Tujuan = Nama Device (teks bebas), field kedua = Tipe Device (dropdown).
|   Opsi dropdown ["Android","iPhone","iPad","TV","Laptop/PC"] mengikuti daftar
|   Tipe Login yang diminta untuk produk ini — VIP membedakan alur fulfillment
|   per tipe (lihat note produk NTFLXSHARE30D...: "KHUSUS TV = kode login TV",
|   "KHUSUS LAPTOP/PC = link login"). Label==value (bare string): belum ada
|   akses form order VIP berlogin untuk memverifikasi kode `<option value>`
|   internalnya (halaman /order/game/<slug> mewajibkan login reseller) — kalau
|   ternyata provider memakai kode berbeda dari labelnya, perbaiki jadi
|   "Label|value" di sini seperti Love and Deepspace/Tom and Jerry Chase di
|   bawah, JANGAN diam-diam menebak.
|
| Dipakai `php artisan data-tujuan:populate` (idempotent, ada --dry-run).
|
|   key            = service_categories.id (seed database/aligo.sql)
|   name           = untuk verifikasi; kalau beda dgn DB -> dilewati (ambiguous)
|   input_type     = kunci preset config('vipayment.account_fields.presets')
|   server_options = HANYA game yang server/region-nya sudah diverifikasi dari
|                    form order VIPayment. Tiap elemen "Label|value" atau bare
|                    (label == value). Kolom vip_services.server (indeks SKU
|                    provider) TIDAK pernah dipakai.
*/

return [
    1 => ['name' => 'Mobile Legends', 'input_type' => 'game_id_zone'],
    3 => ['name' => 'Tower of Fantasy', 'input_type' => 'game_id_server_text'], // VIP: dropdown 127 server (Asia Pacific-*/Europe-*), tumbuh terus -> teks bebas, dikirim verbatim
    4 => ['name' => 'Voucher Roblox', 'input_type' => 'voucher_no_target'],
    5 => ['name' => 'PUBG Mobile (GLOBAL)', 'input_type' => 'game_id'],
    6 => ['name' => 'Call of Duty Mobile (Indonesia)', 'input_type' => 'game_id'],
    7 => ['name' => 'Arena Breakout', 'input_type' => 'game_id'],
    8 => ['name' => 'Honkai: Star Rail', 'input_type' => 'game_id_server', 'server_options' => ['America', 'Asia', 'Europe', 'TW_HK_MO']],
    10 => ['name' => 'PUBG Mobile (ID)', 'input_type' => 'game_id'],
    11 => ['name' => 'Honor of Kings Global', 'input_type' => 'game_id'],
    12 => ['name' => 'Tarisland (ASIA)', 'input_type' => 'game_id_server_text'],
    13 => ['name' => 'Zenless Zone Zero (ZZZ)', 'input_type' => 'game_id_server', 'server_options' => ['Asia', 'America', 'Europe', 'TW,HK,MO|TW_HK_MO']],
    14 => ['name' => 'King of Avalon', 'input_type' => 'game_id'],
    15 => ['name' => 'Magic Chess: Go Go', 'input_type' => 'game_id_zone'],
    16 => ['name' => 'Marvel Rivals', 'input_type' => 'game_id'],
    17 => ['name' => 'Arena Breakout: Infinite (PC)', 'input_type' => 'game_id'],
    // VIP: <select> label CJK -> value slug ('asia','korea',...). Label VIP tidak dipakai (multibahasa), label bersih kita sendiri.
    18 => ['name' => 'Ace Racer', 'input_type' => 'game_id_server', 'server_options' => ['ASIA|asia', 'KOREA|korea', 'JAPAN|japan', 'NORTH AMERICA|northamerica', 'EUROPE|europe']],
    19 => ['name' => 'AFK Journey', 'input_type' => 'game_id'],
    20 => ['name' => 'Astral Guardians: Cyber Fantasy', 'input_type' => 'game_id_server_text'], // VIP: dropdown 634 server (S1-Capricorn ...) -> teks bebas
    22 => ['name' => 'Amazon Prime Video', 'input_type' => 'email_profile'],
    23 => ['name' => 'Age of Empires Mobile', 'input_type' => 'game_id_server_text'], // VIP: dropdown 512 server (Realm/Kingdom/Empire #NNN) -> teks bebas
    24 => ['name' => 'Arena of Valor', 'input_type' => 'game_id'],
    25 => ['name' => 'Apex Legends Mobile', 'input_type' => 'game_id'],
    26 => ['name' => 'Blockman Go', 'input_type' => 'game_id'],
    27 => ['name' => 'Bstation Premium', 'input_type' => 'email'],
    // VIP: <select> WAJIB dengan satu opsi "Blood Strike" -> dropdown 1 opsi (pola sama Eggy Party).
    28 => ['name' => 'Blood Strike', 'input_type' => 'game_id_server', 'server_options' => ['Blood Strike']],
    29 => ['name' => 'Be The King', 'input_type' => 'game_id_server_text'], // VIP: dropdown 127 server (Asia-S1..Asia-S127), berurutan & tumbuh -> teks bebas
    31 => ['name' => 'Canva Pro', 'input_type' => 'email'],
    32 => ['name' => 'CapCut Pro', 'input_type' => 'phone'],
    33 => ['name' => 'Castle Duels', 'input_type' => 'game_id_server', 'server_options' => ['Android', 'iOS']],
    // VIP: <select> 21 server, value == label.
    35 => ['name' => 'Chimeraland', 'input_type' => 'game_id_server', 'server_options' => [
        'DeathQuay', 'CrosRiver', 'Buckland', 'BurntPlan', 'JadeCoast', 'PadHill', 'RoniLand',
        'BeautyLake', 'BlizzardBay', 'LushField', 'DustyPlan', 'IceRiver', 'GreenGuilty', 'AzureField',
        'EosBeach', 'TwilightBay', 'Gray Plain', 'SandSnow', 'Craglslet', 'SkyotHill', 'GreenHill',
    ]],
    36 => ['name' => 'Call of Duty Mobile', 'input_type' => 'game_id'],
    38 => ['name' => 'Delta Force (Garena)', 'input_type' => 'game_id'],
    39 => ['name' => 'Delta Force', 'input_type' => 'game_id'],
    40 => ['name' => 'Disney Hotstar', 'input_type' => 'phone'], // VIP: nomor WhatsApp, akun + OTP dikirim via WA
    41 => ['name' => 'Dragon Nest 2 Evolution', 'input_type' => 'game_id_server_text'], // VIP: dropdown 36 server (Saints Haven-sN/Lake Island-sN ...), berurutan -> teks bebas
    42 => ['name' => 'Dragon Raja', 'input_type' => 'game_id'],
    43 => ['name' => 'Dynasty Heroes', 'input_type' => 'game_id_server_text'], // VIP: dropdown ~1099 server (SamKok-N) -> teks bebas
    44 => ['name' => 'Dynasty Warriors: Overlords', 'input_type' => 'game_id'],
    46 => ['name' => 'Eggy Party', 'input_type' => 'game_id_server', 'server_options' => ['Global']],
    52 => ['name' => 'EA SPORTS FC Mobile', 'input_type' => 'game_id'],
    53 => ['name' => 'Free Fire', 'input_type' => 'game_id'],
    54 => ['name' => 'Free Fire Global', 'input_type' => 'game_id'],
    55 => ['name' => 'Free Fire Max', 'input_type' => 'game_id'],
    56 => ['name' => 'Free Fire Max Global', 'input_type' => 'game_id'],
    57 => ['name' => 'Free Fire Promo', 'input_type' => 'game_id'],
    59 => ['name' => 'Farlight 84', 'input_type' => 'game_id'],
    60 => ['name' => 'Football Master 2', 'input_type' => 'game_id'],
    61 => ['name' => 'Voucher Fortnite V Bucks', 'input_type' => 'voucher_no_target'],
    62 => ['name' => 'Apple Gift Card', 'input_type' => 'voucher_no_target'],
    63 => ['name' => 'Gemini', 'input_type' => 'email'],
    65 => ['name' => 'Genshin Impact', 'input_type' => 'game_id_server', 'server_options' => ['America', 'Asia', 'Europe', 'TW_HK_MO']],
    66 => ['name' => 'Voucher Garena Shell', 'input_type' => 'voucher_no_target'], // VIP: field nomor HP utk pengiriman, kode ke Riwayat Pesanan
    68 => ['name' => 'Growtopia', 'input_type' => 'game_id'],
    69 => ['name' => 'Garena Undawn', 'input_type' => 'game_id'],
    70 => ['name' => 'Honkai Star Rail', 'input_type' => 'game_id_server', 'server_options' => ['America', 'Asia', 'Europe', 'TW_HK_MO']],
    71 => ['name' => 'Honkai Impact 3', 'input_type' => 'game_id'],
    72 => ['name' => 'Infinite Borders', 'input_type' => 'game_id'],
    73 => ['name' => 'Identity V', 'input_type' => 'game_id_server', 'server_options' => ['ASIA', 'NA and EU']],
    74 => ['name' => 'iQIYI Premium', 'input_type' => 'email'],
    75 => ['name' => 'Warp Plus', 'input_type' => 'voucher_no_target'], // VIP: field nomor HP; provider kirim KODE promo yg dimasukkan customer di app Warp (bukan target)
    // VIP: <select> 38 server (region-suffixed, value == label).
    76 => ['name' => 'LifeAfter', 'input_type' => 'game_id_server', 'server_options' => [
        'MiskaTown (NA)', 'SandCastle (NA)', 'MouthSwamp (NA)', 'RedwoodTown (NA)', 'Obelisk (NA)',
        'ChaosOutpost (NA)', 'IronStride (NA)', 'FallForest (AU)', 'MountSnow (AU)', 'NancyCity (SEA)',
        'CharlesTown (SEA)', 'SnowHighlands (SEA)', 'Santopany (SEA)', 'LevinCity (SEA)', 'ChaosCity (SEA)',
        'TwinIslands (SEA)', 'HopeWall (SEA)', 'NewLand (NA)', 'CrystalthornSea (NA)', 'MileStone (SEA)',
        'LabyrinthSea (SEA)', '파플래닛 (KR)', '미스카대학 (KR)', '희망의골짜기 (KR)', '다베트설산 (KR)',
        '가을빛산림 (KR)', '스노우힐 (KR)', '사막의요새 (KR)', 'FallForest (EU)', 'HopeValley (EU)',
        'SandCastle (EU)', 'MountSnow (EU)', 'St.Rona (EU)', 'Oasis (EU)', 'SilentIsland (EU)',
        'ArkCity (EU)', 'EasySurvival (SEA)', 'SimpleSurvival (NA)',
    ]],
    77 => ['name' => 'Likee', 'input_type' => 'game_id'],
    78 => ['name' => 'Lita', 'input_type' => 'game_id'],
    79 => ['name' => 'Lords Mobile', 'input_type' => 'game_id'],
    // VIP: <select> value NUMERIK (Asia=81, America=82, Europe=83), BUKAN label. "Server ID" di VIP = placeholder.
    80 => ['name' => 'Love and Deepspace', 'input_type' => 'game_id_server', 'server_options' => ['Asia|81', 'America|82', 'Europe|83']],
    81 => ['name' => 'League of Legends', 'input_type' => 'game_id'],
    82 => ['name' => 'Light of Thel', 'input_type' => 'game_id'],
    83 => ['name' => 'Light of Thel: New Era', 'input_type' => 'game_id'],
    84 => ['name' => 'Magic Chess: Go Go (Global)', 'input_type' => 'game_id_zone'],
    85 => ['name' => 'Voucher Megaxus', 'input_type' => 'voucher_no_target'], // VIP: field nomor HP utk pengiriman, kode ke Riwayat Pesanan
    99 => ['name' => 'Steam Wallet Code', 'input_type' => 'voucher_no_target'],
    // VIP: <select> 20 server, value == label. 'Mímisbrunnr' di VIP ter-encode 'MÃmisbrunnr' -> value HARUS byte itu.
    100 => ['name' => 'Marvel Duel', 'input_type' => 'game_id_server', 'server_options' => [
        'Asgard', 'Bifrost', 'Breakland', 'Ginnungagap', 'Gladsheim', 'Halls of Fear', 'Hindi',
        'Hvergelmir', 'Isle of Silence', 'Knowhere', 'Midgard', 'Mímisbrunnr|MÃmisbrunnr', 'Nastrond',
        'Nidavellir', 'Plains of Ida', 'Ringsfjord', 'Sea of Mist', 'Urdarbrunnr', 'Valhalla', 'Yggdrasill',
    ]],
    101 => ['name' => 'Marvel Snap', 'input_type' => 'game_id'],
    102 => ['name' => 'Metal Slug Awakening', 'input_type' => 'game_id'],
    103 => ['name' => 'Marvel Super War', 'input_type' => 'game_id'],
    104 => ['name' => 'NBA Infinite (Europe)', 'input_type' => 'game_id_server', 'server_options' => ['Europe']],
    105 => ['name' => 'PUBG : New State Mobile', 'input_type' => 'game_id'],
    // Lihat "Audit ronde 3" di atas untuk alasan preset device_type + asal opsi.
    106 => ['name' => 'Netflix Premium', 'input_type' => 'device_type', 'server_options' => ['Android', 'iPhone', 'iPad', 'TV', 'Laptop/PC']],
    107 => ['name' => 'Omega Legends', 'input_type' => 'game_id'],
    108 => ['name' => 'One Punch Man', 'input_type' => 'game_id_server_text'],
    109 => ['name' => 'Point Blank (ID)', 'input_type' => 'game_id'],
    111 => ['name' => 'PicsArt Pro', 'input_type' => 'phone'],
    112 => ['name' => 'PO Garena Shell', 'input_type' => 'voucher_no_target'],
    113 => ['name' => 'PUBGM GLOBAL', 'input_type' => 'game_id'],
    115 => ['name' => 'RCTI Plus', 'input_type' => 'phone'],
    116 => ['name' => 'Resso Premium', 'input_type' => 'email_profile'],
    117 => ['name' => 'Ragnarok M Eternal Love (SEA)', 'input_type' => 'game_id_server', 'server_options' => ['Eternal Love', 'Midnight Party', 'Memory Of Faith', 'Valhalla', 'Port City']],
    119 => ['name' => 'Ragnarok Origin Classic', 'input_type' => 'payment_link'],
    121 => ['name' => 'RagnaroK X Next Generation', 'input_type' => 'game_id_server_text'], // VIP: dropdown 68 server (nama unik) -> teks bebas
    122 => ['name' => 'RagnaroK X Razer Link', 'input_type' => 'payment_link'], // VIP: field "Masukkan Link Pembayaran"
    123 => ['name' => 'PUBGM INDO A', 'input_type' => 'game_id'],
    124 => ['name' => 'Rush Royale', 'input_type' => 'game_id'],
    125 => ['name' => 'Revelation Infinite Journey', 'input_type' => 'game_id'],
    126 => ['name' => 'Voucher Razer Gold', 'input_type' => 'voucher_no_target'],
    127 => ['name' => 'Sausage Man', 'input_type' => 'game_id'],
    128 => ['name' => 'State of Survival: Zombie War', 'input_type' => 'game_id'],
    129 => ['name' => 'Spotify Premium', 'input_type' => 'email_profile'],
    130 => ['name' => 'Super Sus', 'input_type' => 'game_id'],
    131 => ['name' => 'Tank Company', 'input_type' => 'game_id_server', 'server_options' => ['SEA', 'SA', 'EU', 'CIS', 'NA']], // VIP: <select> value == label
    132 => ['name' => 'Telegram Premium', 'input_type' => 'phone'], // VIP: field "Nomor Telegram" (nomor HP akun)
    133 => ['name' => 'Youtube Premium', 'input_type' => 'email'], // VIP: field email, akun/invite ke Riwayat Pesanan
    134 => ['name' => 'TikTok Music', 'input_type' => 'email_profile'],
    // VIP: <select> label "Asia" -> value "Asia Server" (BUKAN "Asia").
    135 => ['name' => 'Tom and Jerry Chase', 'input_type' => 'game_id_server', 'server_options' => ['Asia|Asia Server']],
    136 => ['name' => 'Tarisland (NA:EU)', 'input_type' => 'game_id_server_text'],
    137 => ['name' => 'PUBGM INDO B', 'input_type' => 'game_id'],
    138 => ['name' => 'Valorant', 'input_type' => 'game_id'],
    139 => ['name' => 'Voucher PB Zepetto', 'input_type' => 'voucher_no_target'],
    140 => ['name' => 'Garena Shell Murah', 'input_type' => 'voucher_no_target'],
    141 => ['name' => 'Vidio Premier', 'input_type' => 'email'],
    142 => ['name' => 'Vision Plus', 'input_type' => 'phone'],
    143 => ['name' => 'Viu Premium', 'input_type' => 'phone'],
    144 => ['name' => 'Voucher PSN', 'input_type' => 'voucher_no_target'],
    145 => ['name' => 'PlayStation Network (PSN)', 'input_type' => 'voucher_no_target'],
    146 => ['name' => 'Voucher Valorant', 'input_type' => 'voucher_no_target'],
    147 => ['name' => 'WeTV Premium', 'input_type' => 'email'],
    148 => ['name' => 'Watcher Of Realms', 'input_type' => 'game_id_server_text'],
    149 => ['name' => 'War Robots', 'input_type' => 'game_id_server', 'server_options' => ['Android', 'IOS', 'Steam']],
    150 => ['name' => 'Whiteout Survival', 'input_type' => 'game_id'],
    151 => ['name' => 'Zepeto', 'input_type' => 'game_id'],
    152 => ['name' => 'Zenless Zone Zero', 'input_type' => 'game_id_server', 'server_options' => ['Asia', 'America', 'Europe', 'TW,HK,MO|TW_HK_MO']],
    153 => ['name' => 'AXIS', 'input_type' => 'phone'],
    154 => ['name' => 'BAKMI GM', 'input_type' => 'voucher_no_target'],
    155 => ['name' => 'BRI BRIZZI', 'input_type' => 'customer_id'], // kartu e-money fisik -> nomor kartu (BUKAN nomor HP)
    156 => ['name' => 'BY.U', 'input_type' => 'phone'],
    157 => ['name' => 'CELCOM', 'input_type' => 'phone'],
    158 => ['name' => 'CHINA TOPUP', 'input_type' => 'phone'],
    159 => ['name' => 'DANA', 'input_type' => 'phone'],
    160 => ['name' => 'DIGI', 'input_type' => 'phone'],
    161 => ['name' => 'TRI', 'input_type' => 'phone'],
    162 => ['name' => 'SMART', 'input_type' => 'phone'],
    163 => ['name' => 'GLOBE', 'input_type' => 'phone'],
    164 => ['name' => 'TELKOMSEL', 'input_type' => 'phone'],
    165 => ['name' => 'GO PAY', 'input_type' => 'phone'],
    166 => ['name' => 'GO PAY DRIVER', 'input_type' => 'phone'],
    167 => ['name' => 'GRAB', 'input_type' => 'phone'],
    168 => ['name' => 'GRAB DRIVER', 'input_type' => 'phone'],
    169 => ['name' => 'INDOSAT', 'input_type' => 'phone'],
    170 => ['name' => 'ITUNES', 'input_type' => 'voucher_no_target'],
    171 => ['name' => 'K-VISION DAN GOL', 'input_type' => 'customer_id'], // decoder TV satelit -> nomor kartu/ID pelanggan decoder
    172 => ['name' => 'LIKEE', 'input_type' => 'game_id'],
    173 => ['name' => 'LINKAJA', 'input_type' => 'phone'],
    174 => ['name' => 'MANDIRI E-TOLL', 'input_type' => 'customer_id'], // kartu e-money fisik -> nomor kartu
    175 => ['name' => 'MAXIM', 'input_type' => 'phone'], // e-wallet Maxim by nomor HP (paritas DANA/OVO: form VIP identik)
    176 => ['name' => 'DOKU', 'input_type' => 'phone'], // e-wallet DOKU by nomor HP (paritas DANA/OVO)
    177 => ['name' => 'MAXIS', 'input_type' => 'phone'],
    178 => ['name' => 'NEX PARABOLA', 'input_type' => 'customer_id'], // decoder TV satelit -> nomor kartu/ID pelanggan decoder
    179 => ['name' => 'ORANGE TV', 'input_type' => 'customer_id'], // decoder TV satelit -> nomor kartu/ID pelanggan decoder
    180 => ['name' => 'OVO', 'input_type' => 'phone'],
    181 => ['name' => 'PHILIPPINES - SMART', 'input_type' => 'phone'],
    182 => ['name' => 'PLN', 'input_type' => 'pln'],
    183 => ['name' => 'PLN Promo', 'input_type' => 'pln'],
    184 => ['name' => 'ROBLOX', 'input_type' => 'voucher_no_target'],
    185 => ['name' => 'SHOPEE PAY', 'input_type' => 'phone'],
    186 => ['name' => 'SINGTEL', 'input_type' => 'phone'],
    187 => ['name' => 'SMARTFREN', 'input_type' => 'phone'],
    188 => ['name' => 'SMART PINOY', 'input_type' => 'phone'],
    189 => ['name' => 'STARHUB', 'input_type' => 'phone'],
    190 => ['name' => 'SUN TELECOM', 'input_type' => 'phone'],
    191 => ['name' => 'TAPCASH BNI', 'input_type' => 'customer_id'], // kartu e-money fisik -> nomor kartu
    192 => ['name' => 'THAILAND TOPUP', 'input_type' => 'phone'],
    193 => ['name' => 'TIX ID', 'input_type' => 'phone'],
    194 => ['name' => 'TUNETALK', 'input_type' => 'phone'],
    195 => ['name' => 'UMOBILE', 'input_type' => 'phone'],
    196 => ['name' => 'ALFAMART VOUCHER', 'input_type' => 'voucher_no_target'],
    197 => ['name' => 'CARREFOUR / TRANSMART', 'input_type' => 'voucher_no_target'],
    198 => ['name' => 'VIDIO', 'input_type' => 'phone'],
    199 => ['name' => 'VIETNAM TOPUP', 'input_type' => 'phone'],
    200 => ['name' => 'INDOMARET', 'input_type' => 'voucher_no_target'],
    201 => ['name' => 'JUNGLELAND', 'input_type' => 'voucher_no_target'],
    202 => ['name' => 'RAZER GOLD', 'input_type' => 'voucher_no_target'],
    203 => ['name' => 'SPOTIFY', 'input_type' => 'voucher_no_target'],
    204 => ['name' => 'ANCOL', 'input_type' => 'voucher_no_target'],
    205 => ['name' => 'XL', 'input_type' => 'phone'],
    206 => ['name' => 'YOSHINOYA', 'input_type' => 'voucher_no_target'],
    207 => ['name' => 'WIFI ID', 'input_type' => 'phone'],
    208 => ['name' => 'XOX', 'input_type' => 'phone'],
    209 => ['name' => 'Telegram Post View', 'input_type' => 'social_content'],
    210 => ['name' => 'Instagram Likes Asing S2 [ Refill / Garansi ]', 'input_type' => 'social_content'],
    211 => ['name' => 'TikTok Live Stream', 'input_type' => 'social_live'],
    212 => ['name' => 'Facebook Video Views', 'input_type' => 'social_content'],
    213 => ['name' => 'Instagram Followers Asing S2 [ Refill / Garansi ]', 'input_type' => 'social_profile'],
    214 => ['name' => 'Instagram Followers Asing S2 [ No Refill - Low Quality ]', 'input_type' => 'social_profile'],
    215 => ['name' => 'Facebook Live Stream S2', 'input_type' => 'social_live'],
    216 => ['name' => 'Telegram Channnel Members / Group', 'input_type' => 'social_profile'],
    217 => ['name' => 'TikTok Likes', 'input_type' => 'social_content'],
    218 => ['name' => 'Youtube Likes / Dislikes', 'input_type' => 'social_content'],
    219 => ['name' => 'TikTok Followers [ New Update ]', 'input_type' => 'social_profile'],
    220 => ['name' => 'Facebook Group Members', 'input_type' => 'social_profile'],
    221 => ['name' => 'Facebook Post Likes / Emoticon S2', 'input_type' => 'social_content'],
    222 => ['name' => 'Instagram Followers Asing S2 [ New After Update ]', 'input_type' => 'social_profile'],
    223 => ['name' => 'TikTok Followers', 'input_type' => 'social_profile'],
    224 => ['name' => 'Facebook Profile Followers / Friends S2', 'input_type' => 'social_profile'],
    225 => ['name' => 'Instagram Likes Asing S2', 'input_type' => 'social_content'],
    226 => ['name' => 'Twitch Followers', 'input_type' => 'social_profile'],
    227 => ['name' => 'Telegram Reactions', 'input_type' => 'social_content'],
    228 => ['name' => 'Instagram Likes Indonesia', 'input_type' => 'social_content'],
    229 => ['name' => 'Instagram Followers Indonesia [REAL AKTIF] [PACKAGES - SLOW]', 'input_type' => 'social_profile'],
    231 => ['name' => 'Instagram Likes Asing S1', 'input_type' => 'social_content'],
    // VIP service-socmed: semua layanan di kategori ini = "Instagram Story Views" (+ Profile Visits).
    // Story tidak punya permalink -> target = username/link PROFIL, bukan link postingan.
    232 => ['name' => 'Instagram Story / Impressions / Saves', 'input_type' => 'social_profile'],
    233 => ['name' => 'TikTok Views', 'input_type' => 'social_content'],
    234 => ['name' => 'Facebook Story', 'input_type' => 'social_content'],
    235 => ['name' => 'Facebook Profile Followers / Friends S1', 'input_type' => 'social_profile'],
    236 => ['name' => 'Facebook Pages Followers / Likes S1', 'input_type' => 'social_profile'],
    237 => ['name' => 'Facebook Reels', 'input_type' => 'social_content'],
    238 => ['name' => 'Facebook Post Likes / Emoticon S1', 'input_type' => 'social_content'],
    239 => ['name' => 'Facebook Live Stream S1', 'input_type' => 'social_live'],
    240 => ['name' => 'Youtube Watch Time [ Jam Tayang ]', 'input_type' => 'social_content'],
    241 => ['name' => 'Youtube Views', 'input_type' => 'social_content'],
    242 => ['name' => 'Youtube Short Likes', 'input_type' => 'social_content'],
    243 => ['name' => 'Youtube Live Stream / Premier', 'input_type' => 'social_live'],
    244 => ['name' => 'Twitch Live Stream / Views', 'input_type' => 'social_live'],
    245 => ['name' => 'Youtube Social Shares', 'input_type' => 'social_content'],
    246 => ['name' => 'Threads Followers', 'input_type' => 'social_profile'],
    247 => ['name' => 'Instagram Followers Asing S3 [ Refill / Garansi ]', 'input_type' => 'social_profile'],
    248 => ['name' => 'Instagram Followers Indonesia', 'input_type' => 'social_profile'],
    249 => ['name' => 'Shopee Followers', 'input_type' => 'social_profile'],
    252 => ['name' => 'Google Play Us Region', 'input_type' => 'voucher_no_target'], // VIP: voucher/kode gift card, field nomor HP utk pengiriman
];
