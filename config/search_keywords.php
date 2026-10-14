<?php

/*
|--------------------------------------------------------------------------
| Kata kunci pencarian katalog storefront
|--------------------------------------------------------------------------
|
| Murni ALIAS PENCARIAN: singkatan, nama populer, mata uang in-game, varian
| tulis, dan salah ketik umum yang dipakai calon pembeli. Tidak menyentuh harga,
| SKU, provider, kategori, atau alur transaksi — hanya menambah teks yang dapat
| dicocokkan oleh kotak cari (GET /katalog/cari) dan pencarian katalog dasbor.
|
| Cara kerja (App\Support\SearchKeywords):
|   - `match`    : frasa (sudah dinormalkan: huruf kecil, tanpa tanda baca)
|                  yang harus ada sebagai KATA UTUH di nama/label kategori.
|                  Dicocokkan ke nama kategori, BUKAN ke id, jadi aman terhadap
|                  rebuild DB / sync provider. Kategori yang tidak ada di katalog
|                  otomatis diabaikan.
|   - `exclude`  : (opsional) frasa yang membatalkan entri ini.
|   - `keywords` : alias. Satu entri boleh cocok bersama entri lain (mis.
|                  "Free Fire Max" kena entri free fire + free fire max);
|                  duplikat digabung otomatis.
|
| Jenis kueri yang dicakup (tanpa klaim volume pencarian — riset hanya
| memvalidasi bahwa istilah ini dipakai di halaman top-up/marketplace Indonesia
| seperti Codashop, Lapakgaming, VCGamers, Itemku, Tokopedia, Telkomsel Dunia
| Games; lihat docs/riset-keyword-pencarian-2026-10-15.md):
|   - singkatan/nama populer (ml, ff, codm, hsr, hok)
|   - mata uang in-game (diamond, uc, vp, cp, genesis crystal, robux)
|   - intent transaksi ("top up", "beli", "isi") — hanya yang spesifik produk
|   - variasi tulis (freefire, pubgm, go pay, link aja)
|   - typo umum yang masuk akal (mobile legend, valoran, gensin)
|
| Aturan menambah: jangan masukkan kata generik tunggal ("top up", "game",
| "murah") — itu cocok ke SEMUA produk dan merusak urutan hasil. Jangan masukkan
| nama produk yang berbeda (mis. "free fire" di entri PUBG).
*/

return [

    // ------------------------------------------------------------------ GAME
    [
        'match' => ['mobile legends', 'mobile legend', 'mlbb'],
        'keywords' => [
            'ml', 'mlbb', 'mobile legend', 'mobile legends bang bang', 'mobil legend', 'mobile lejen',
            'diamond ml', 'dm ml', 'top up ml', 'topup ml', 'moonton', 'weekly diamond pass', 'wdp',
            'starlight member', 'twilight pass',
        ],
    ],
    [
        'match' => ['free fire'],
        'keywords' => [
            'ff', 'freefire', 'free fier', 'fri fire', 'diamond ff', 'dm ff', 'top up ff', 'topup ff',
            'garena', 'membership mingguan', 'membership bulanan',
        ],
    ],
    [
        'match' => ['free fire max'],
        'keywords' => ['ff max', 'ffmax', 'freefire max', 'diamond ff max', 'top up ff max'],
    ],
    [
        'match' => ['pubg', 'pubgm'],
        'exclude' => ['new state'],
        'keywords' => ['pubgm', 'pubg mobile', 'pubg m', 'uc pubg', 'unknown cash', 'top up pubg', 'topup pubg', 'pabji'],
    ],
    [
        'match' => ['new state'],
        'keywords' => ['pubg new state', 'nc', 'new state mobile'],
    ],
    [
        'match' => ['valorant'],
        'keywords' => [
            'valo', 'valoran', 'valorent', 'vp', 'valorant points', 'vp valorant', 'riot', 'riot cash',
            'top up valorant', 'topup valorant', 'voucher valorant',
        ],
    ],
    [
        'match' => ['call of duty', 'codm'],
        'keywords' => ['codm', 'cod mobile', 'cod m', 'cp', 'cod point', 'call of duty mobile', 'top up codm'],
    ],
    [
        'match' => ['genshin'],
        'keywords' => [
            'gi', 'gensin', 'genshin impak', 'genesis crystal', 'crystal genesis', 'welkin', 'welkin moon',
            'blessing of the welkin moon', 'hoyoverse', 'top up genshin',
        ],
    ],
    [
        'match' => ['honkai star rail', 'star rail'],
        'keywords' => ['hsr', 'honkai starrail', 'honkai sr', 'oneiric shard', 'star rail', 'hoyoverse', 'top up hsr'],
    ],
    [
        'match' => ['honkai impact'],
        'keywords' => ['hi3', 'honkai impact 3', 'honkai impact 3rd', 'honkai', 'crystal hi3', 'hoyoverse'],
    ],
    [
        'match' => ['zenless zone zero', 'zzz'],
        'keywords' => ['zzz', 'zenless', 'monochrome', 'film zzz', 'hoyoverse', 'top up zzz'],
    ],
    [
        'match' => ['honor of kings'],
        'keywords' => ['hok', 'honor of king', 'honor kings', 'token hok', 'top up hok', 'tencent'],
    ],
    [
        'match' => ['magic chess'],
        'keywords' => ['mcgg', 'magic chess gogo', 'magic chess go go', 'magicchess', 'diamond magic chess'],
    ],
    [
        'match' => ['efootball'],
        'keywords' => ['pes', 'e football', 'efootbal', 'efootball coin', 'koin efootball'],
    ],
    [
        'match' => ['fc mobile', 'ea sports fc'],
        'keywords' => ['fc mobile', 'fifa mobile', 'fifa', 'fc points', 'ea fc', 'sepak bola'],
    ],
    [
        'match' => ['arena breakout'],
        'keywords' => ['ab', 'bonds', 'bond ab'],
    ],
    [
        'match' => ['arena breakout infinite'],
        'keywords' => ['abi', 'ab infinite', 'arena breakout pc'],
    ],
    [
        'match' => ['league of legends'],
        'keywords' => ['lol', 'riot points', 'rp lol', 'wild rift'],
    ],
    [
        'match' => ['arena of valor'],
        'keywords' => ['aov', 'arena of valour', 'voucher aov'],
    ],
    [
        'match' => ['age of empires'],
        'keywords' => ['aoe', 'aoem', 'age of empire'],
    ],
    [
        'match' => ['ragnarok'],
        'keywords' => ['rom', 'ro', 'ragnarok m', 'ragnarok mobile', 'zeny'],
    ],
    [
        'match' => ['lords mobile'],
        'keywords' => ['lm', 'lordsmobile', 'lord mobile'],
    ],
    [
        'match' => ['state of survival'],
        'keywords' => ['sos', 'stateofsurvival'],
    ],
    [
        'match' => ['love and deepspace'],
        'keywords' => ['deepspace', 'love deepspace'],
    ],
    [
        'match' => ['blood strike'],
        'keywords' => ['bloodstrike', 'gold blood strike', 'top up blood strike'],
    ],
    [
        'match' => ['marvel rivals'],
        'keywords' => ['marvel rival', 'lattice', 'rivals'],
    ],
    [
        'match' => ['point blank'],
        'keywords' => ['pb', 'pointblank', 'pb zepetto', 'cash pb', 'cash point blank', 'zepetto'],
    ],
    [
        'match' => ['clash of clans'],
        'keywords' => ['coc', 'clash of clan', 'gems coc'],
    ],
    [
        'match' => ['clash royale'],
        'keywords' => ['cr', 'clash royal', 'gems clash royale'],
    ],
    [
        'match' => ['brawl stars'],
        'keywords' => ['brawl', 'brawlstars', 'bs', 'gems brawl stars'],
    ],
    [
        'match' => ['stumble guys'],
        'keywords' => ['stumble', 'gems stumble guys'],
    ],
    [
        'match' => ['delta force'],
        'keywords' => ['df', 'deltaforce', 'delta coin'],
    ],
    [
        'match' => ['identity v'],
        'keywords' => ['idv', 'identity 5', 'echoes idv'],
    ],
    [
        'match' => ['growtopia'],
        'keywords' => ['gt', 'grow topia', 'growtopia gems'],
    ],

    // --------------------------------------------------------------- VOUCHER
    [
        'match' => ['roblox'],
        'keywords' => ['robux', 'rbx', 'roblok', 'robloks', 'roblox gift card', 'voucher roblox', 'top up robux'],
    ],
    [
        'match' => ['steam'],
        'keywords' => ['steam wallet', 'steam wallet code', 'wallet steam', 'swc', 'voucher steam', 'dota 2', 'cs2'],
    ],
    [
        'match' => ['psn', 'playstation'],
        'keywords' => ['ps', 'ps4', 'ps5', 'playstation', 'playstation network', 'psn card', 'voucher ps', 'ps store'],
    ],
    [
        'match' => ['google play'],
        'keywords' => ['gplay', 'play store', 'voucher google play', 'gift card google play', 'saldo google play'],
    ],
    [
        'match' => ['apple', 'itunes'],
        'keywords' => ['app store', 'itunes', 'apple id', 'apple gift card', 'voucher apple', 'voucher itunes'],
    ],
    [
        'match' => ['razer gold'],
        'keywords' => ['razer', 'zgold', 'razer gold pin', 'voucher razer'],
    ],
    [
        'match' => ['garena shell', 'shell'],
        'keywords' => ['shell', 'garena', 'voucher garena', 'voucher shell', 'garena shell'],
    ],
    [
        'match' => ['megaxus'],
        'keywords' => ['mega xus', 'voucher megaxus', 'ragnarok', 'ro'],
    ],
    [
        'match' => ['alfamart'],
        'keywords' => ['alfa', 'voucher alfamart', 'voucher belanja alfamart'],
    ],
    [
        'match' => ['indomaret'],
        'keywords' => ['indomart', 'voucher indomaret', 'voucher belanja indomaret'],
    ],

    // ------------------------------------------------------ PULSA & PAKET DATA
    [
        'match' => ['telkomsel'],
        'keywords' => [
            'tsel', 'telkomsl', 'simpati', 'kartu halo', 'kartuhalo', 'kartu as', 'loop',
            'pulsa telkomsel', 'paket data telkomsel', 'kuota telkomsel',
        ],
    ],
    [
        'match' => ['indosat', 'im3', 'ooredoo'],
        'keywords' => [
            'isat', 'indosat ooredoo', 'indosat oredoo', 'im3', 'im 3', 'mentari', 'matrix', 'freedom',
            'pulsa indosat', 'paket data indosat', 'kuota indosat',
        ],
    ],
    [
        'match' => ['xl'],
        'keywords' => ['xl axiata', 'xl prioritas', 'pulsa xl', 'paket data xl', 'kuota xl', 'xtra combo'],
    ],
    [
        'match' => ['axis'],
        'keywords' => ['axis', 'pulsa axis', 'paket data axis', 'kuota axis', 'bronet'],
    ],
    [
        'match' => ['tri', 'three'],
        'keywords' => ['3', 'three', 'tri', 'pulsa tri', 'paket data tri', 'kuota tri', 'always on', 'alwayson'],
    ],
    [
        'match' => ['smartfren'],
        'keywords' => ['smart', 'smartfern', 'smart fren', 'pulsa smartfren', 'paket data smartfren', 'kuota smartfren', 'unlimited'],
    ],
    [
        'match' => ['by u', 'byu'],
        'keywords' => ['byu', 'by u', 'pulsa by u', 'kuota by u', 'telkomsel by u'],
    ],
    [
        'match' => ['pulsa'],
        'keywords' => ['pulsa', 'isi pulsa', 'beli pulsa', 'top up pulsa', 'pulsa reguler', 'pulsa transfer', 'pulsa all operator'],
    ],
    [
        'match' => ['data', 'internet', 'kuota'],
        'keywords' => ['paket data', 'kuota', 'kuota internet', 'paket internet', 'data internet', 'beli kuota'],
    ],

    // ------------------------------------------------------------- PLN LISTRIK
    [
        'match' => ['pln', 'token listrik'],
        'keywords' => [
            'pln', 'token pln', 'token listrik', 'listrik', 'listrik prabayar', 'pln prabayar', 'pulsa listrik',
            'beli token listrik', 'token', 'tokn listrik', 'meteran listrik',
        ],
    ],

    // ---------------------------------------------------------------- E-WALLET
    [
        'match' => ['dana'],
        'keywords' => ['saldo dana', 'isi dana', 'top up dana', 'topup dana', 'dompet digital', 'e wallet'],
    ],
    [
        'match' => ['ovo'],
        'keywords' => ['saldo ovo', 'isi ovo', 'top up ovo', 'topup ovo', 'dompet digital', 'e wallet'],
    ],
    [
        'match' => ['gopay', 'go pay'],
        'keywords' => ['go pay', 'saldo gopay', 'isi gopay', 'top up gopay', 'gojek', 'dompet digital', 'e wallet'],
    ],
    [
        'match' => ['shopeepay', 'shopee pay'],
        'keywords' => ['shopee pay', 'spay', 'saldo shopeepay', 'isi shopeepay', 'top up shopeepay', 'shopee', 'dompet digital', 'e wallet'],
    ],
    [
        'match' => ['linkaja', 'link aja'],
        'keywords' => ['link aja', 'saldo linkaja', 'isi linkaja', 'top up linkaja', 'dompet digital', 'e wallet'],
    ],
    [
        'match' => ['e money', 'emoney', 'flazz', 'tapcash', 'brizzi'],
        'keywords' => ['emoney', 'e money', 'kartu e money', 'flazz bca', 'tapcash bni', 'brizzi bri', 'kartu tol', 'saldo tol'],
    ],
    [
        'match' => ['maxim', 'grab', 'gojek'],
        'keywords' => ['saldo driver', 'ojek online', 'ojol', 'saldo grab', 'saldo maxim'],
    ],

    // ------------------------------------------------- STREAMING / APLIKASI / TV
    [
        'match' => ['netflix'],
        'keywords' => ['nflx', 'netflix premium', 'akun netflix', 'langganan netflix'],
    ],
    [
        'match' => ['youtube premium'],
        'keywords' => ['yt premium', 'youtube', 'yt', 'langganan youtube'],
    ],
    [
        'match' => ['spotify'],
        'keywords' => ['spotify premium', 'musik', 'akun spotify'],
    ],
    [
        'match' => ['disney'],
        'keywords' => ['disney plus', 'disney+', 'hotstar', 'disney hotstar'],
    ],
    [
        'match' => ['vidio'],
        'keywords' => ['vidio premier', 'vidio platinum', 'akun vidio'],
    ],
    [
        'match' => ['chatgpt'],
        'keywords' => ['gpt', 'chat gpt', 'chatgpt plus', 'openai', 'ai'],
    ],
    [
        'match' => ['gemini'],
        'keywords' => ['google ai', 'google ai pro', 'gemini advanced', 'ai'],
    ],
    [
        'match' => ['canva'],
        'keywords' => ['canva pro', 'desain', 'akun canva'],
    ],
    [
        'match' => ['capcut'],
        'keywords' => ['cap cut', 'capcut pro', 'edit video', 'akun capcut'],
    ],
    [
        'match' => ['telegram'],
        'keywords' => ['tg', 'telegram premium'],
    ],
    [
        'match' => ['transvision', 'indovision', 'k vision', 'mnc vision', 'nex parabola', 'orange tv', 'vision'],
        'keywords' => ['tv', 'parabola', 'tv satelit', 'tv berlangganan', 'decoder', 'voucher tv'],
    ],

    // ------------------------------------------------------------ SOSIAL MEDIA
    [
        'match' => ['instagram'],
        'keywords' => ['ig', 'insta', 'followers ig', 'like ig', 'views ig'],
    ],
    [
        'match' => ['tiktok'],
        'keywords' => ['tik tok', 'tt', 'followers tiktok', 'like tiktok', 'views tiktok'],
    ],
    [
        'match' => ['youtube'],
        'exclude' => ['premium'],
        'keywords' => ['yt', 'subscriber youtube', 'views youtube', 'jam tayang'],
    ],
    [
        'match' => ['facebook'],
        'keywords' => ['fb', 'followers facebook', 'like facebook'],
    ],
    [
        'match' => ['twitter', 'x twitter'],
        'keywords' => ['followers twitter', 'tweet'],
    ],

    // ------------------------------------------- KESIAPAN: produk di dump DB (belum tentu aktif)
    // Alias dipetakan walau kategori nonaktif/belum tampil; kelayakan tampil tetap
    // ditentukan ServiceCategory::storefront() (is_active + layanan listable + bukan via-login).
    [
        'match' => ['tower of fantasy'],
        'keywords' => ['tof', 'tower fantasy', 'tof tanium'],
    ],
    [
        'match' => ['apex legends'],
        'keywords' => ['apex', 'alm', 'apex mobile'],
    ],
    [
        'match' => ['blockman go'],
        'keywords' => ['bmgo', 'blockmango', 'block man go', 'gcubes'],
    ],
    [
        'match' => ['whiteout survival'],
        'keywords' => ['wos', 'white out survival'],
    ],
    [
        'match' => ['king of avalon'],
        'keywords' => ['koa'],
    ],
    [
        'match' => ['one punch man'],
        'keywords' => ['opm'],
    ],
    [
        'match' => ['dragon nest'],
        'keywords' => ['dn2', 'dragon nest evolution'],
    ],
    [
        'match' => ['garena undawn'],
        'keywords' => ['undawn'],
    ],
    [
        'match' => ['fortnite'],
        'keywords' => ['vbucks', 'v bucks', 'fn', 'top up fortnite'],
    ],
    [
        'match' => ['pb zepetto'],
        'keywords' => ['pb', 'point blank', 'cash pb', 'zepetto'],
    ],
    [
        'match' => ['bstation', 'bilibili'],
        'keywords' => ['bilibili', 'bstation premium', 'bilibili premium', 'bstar'],
    ],
    [
        'match' => ['amazon prime'],
        'keywords' => ['prime video', 'amazon prime', 'prime'],
    ],
    [
        'match' => ['iqiyi'],
        'keywords' => ['iq', 'iqiyi vip', 'iqiyi premium'],
    ],
    [
        'match' => ['wetv'],
        'keywords' => ['we tv', 'wetv vip', 'tencent video'],
    ],
    [
        'match' => ['viu'],
        'keywords' => ['viu premium', 'viu vip'],
    ],
    [
        'match' => ['rcti plus'],
        'keywords' => ['rcti', 'rctiplus'],
    ],
    [
        'match' => ['resso'],
        'keywords' => ['resso premium', 'musik'],
    ],
    [
        'match' => ['perplexity'],
        'keywords' => ['pplx', 'perplexity pro', 'ai'],
    ],
    [
        'match' => ['picsart'],
        'keywords' => ['pics art', 'picsart pro', 'picsart gold'],
    ],
    [
        'match' => ['warp plus', 'warp'],
        'keywords' => ['warp', 'cloudflare warp', 'vpn'],
    ],
    [
        'match' => ['getcontact'],
        'keywords' => ['get contact', 'gcp', 'getcontact premium'],
    ],
    [
        'match' => ['zepeto'],
        'keywords' => ['zepeto coins', 'zem', 'zep'],
    ],
    [
        'match' => ['mandiri e toll', 'e toll'],
        'keywords' => ['etoll', 'e toll', 'emoney mandiri', 'kartu tol', 'saldo tol'],
    ],
    [
        'match' => ['tix id'],
        'keywords' => ['tix', 'tiket bioskop', 'voucher bioskop', 'nonton'],
    ],
    [
        'match' => ['wifi id'],
        'keywords' => ['wifi', 'wifi id voucher', 'internet wifi'],
    ],
    [
        'match' => ['yoshinoya', 'bakmi gm', 'ancol', 'carrefour', 'transmart', 'jungleland'],
        'keywords' => ['voucher', 'e voucher'],
    ],
    [
        'match' => ['celcom', 'digi', 'maxis', 'umobile', 'xox', 'tunetalk'],
        'keywords' => ['pulsa malaysia', 'topup malaysia', 'pulsa luar negeri', 'pulsa internasional'],
    ],
    [
        'match' => ['globe', 'smart pinoy', 'philippines', 'sun telecom'],
        'keywords' => ['pulsa filipina', 'topup philippines', 'pulsa luar negeri', 'pulsa internasional'],
    ],
    [
        'match' => ['singtel', 'starhub'],
        'keywords' => ['pulsa singapura', 'topup singapore', 'pulsa luar negeri', 'pulsa internasional'],
    ],
    [
        'match' => ['thailand topup'],
        'keywords' => ['pulsa thailand', 'topup thailand', 'pulsa luar negeri', 'pulsa internasional'],
    ],
    [
        'match' => ['vietnam topup'],
        'keywords' => ['pulsa vietnam', 'topup vietnam', 'pulsa luar negeri', 'pulsa internasional'],
    ],
    [
        'match' => ['china topup'],
        'keywords' => ['pulsa china', 'topup china', 'pulsa luar negeri', 'pulsa internasional'],
    ],
    [
        'match' => ['followers'],
        'keywords' => ['follower', 'pengikut', 'tambah followers'],
    ],
    [
        'match' => ['views', 'view', 'live stream'],
        'keywords' => ['viewers', 'penonton', 'tambah views'],
    ],
    [
        'match' => ['likes', 'like'],
        'keywords' => ['tambah likes', 'suka'],
    ],
    [
        'match' => ['threads'],
        'keywords' => ['thread', 'meta threads'],
    ],
    [
        'match' => ['twitch'],
        'keywords' => ['twitch tv'],
    ],
];
