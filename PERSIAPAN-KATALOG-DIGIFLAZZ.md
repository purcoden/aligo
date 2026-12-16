# Persiapan Katalog Digiflazz — ALIGO

Tanggal: 2026-10-16 · **STATUS: SEBAGIAN SELESAI — BELUM FINAL**

Legenda: ✅ dibaca ulang langsung dari dashboard oleh koordinator setelah reload (seller valid, Harga Max > 0, sakelar ON) · 📝 hanya laporan agent (belum dibaca ulang koordinator). VIPReseller, kode produksi, transaksi, saldo, mode Production, webhook, dan whitelist IP tidak disentuh. Tidak ada transaksi nyata. Stok semua seller "Unlimited" menurut dashboard — **bukan jaminan**; semua SKU = "perlu verifikasi stok".

## 1. Ringkasan hasil

| Bagian | Hasil | Verifikasi |
|---|---|---|
| Telkomsel 2.000 `pre34880578` | seller api SSP2 PT*** Rp 2.545, Harga Max 2.700, ON | ✅ |
| Pulsa Telkomsel | 19 baris, semua ON, seller valid (10 baru + 8 lama + pilot) | ✅ |
| Pulsa Indosat | 16 baris ON | ✅ |
| Pulsa XL | 12 baris ON | ✅ |
| Pulsa Axis | 12 baris ON | ✅ |
| Pulsa Smartfren | 11 baris ON | ✅ |
| Pulsa by.U | 11 baris ON | ✅ |
| Pulsa Tri | total 23 baris; halaman 1: 11 ON, **9 "Invalid Seller"/OFF** (duplikat tak sengaja) | ✅ (kondisi), duplikat belum dihapus |
| PLN | 10 SKU (5k–1jt) ON | ✅ |
| E-Money | tab terbaca 10/10 ON (GoPay); GoPay 8 + DANA 8 baru menurut agent, DANA/lainnya belum dibaca ulang per brand | ✅ sebagian / 📝 |
| 8 SKU Telkomsel lama: seller diganti (harga lama→baru, Harga Max baru) | 5k 6.300→4.850 (5145); 10k 10.160→9.820 (10410); 15k 14.759→14.445 (15315); 20k 21.010→19.065 (20210); 25k 25.004→24.055 (25500); 30k 29.555→29.100 (30850); 50k 49.605→47.175 (50010); 100k 104.290→94.775 (100465) | ✅ |
| Game (Agent 1) | 15 judul, 187 baris ON (≈178 baru + 9 lama): ML Umum 35, ML Indonesia 2, ML Membership 1, FF 33 + Membership 2, PUBG 20, Garena Shells 4, Genshin 7, HSR 6, Valorant 6, Point Blank 7, CODM 12, AoV 10, HoK 9, Super Sus 6, Eggy Party 8, Blood Strike 6, Magic Chess 13 | ✅ CODM 12 & Valorant 6 cocok; sisanya 📝 (tabel ML/FF/PUBG terpaginasi 20) |
| Voucher | **0** dari maks. 20 jenis — belum dikerjakan | — |
| Data/Paket internet, Paket SMS & Telpon, Masa Aktif, Aktivasi Perdana, TV | belum dikerjakan | — |
| OVO, LinkAja, ShopeePay (baru) | tidak ditambahkan (seller 2–3, terlalu sedikit) | — |

Total SKU baru yang dilaporkan agent: ≈178 (game) + 96 (Agent 2) + 1 pilot.

## 2. Kendala & keputusan yang dibutuhkan dari pemilik

1. **Penambahan massal Mobile Legends ditolak pengaman izin** (loop otomatis ±362 SKU ML Umum; kategori "Real-World Transactions"). Tidak diakali. Putuskan: izinkan penambahan massal bertahap, atau lanjut batch kecil (dashboard membatasi ±10 produk/aksi massal untuk beberapa kategori).
2. **Baris duplikat Tri** (`pre34883580–590`, "Invalid Seller", OFF) akibat penambahan dobel; Tri 80k/100k memakai dua di antaranya; baris asli `pre34883486/487` masih Invalid Seller. Tidak dihapus — menunggu keputusan penghapusan (tombol *Hapus Produk yang Dipilih*).
3. **Zona Telkomsel belum terkonfirmasi** untuk seller pengganti 8 SKU lama dan 10 SKU Telkomsel baru: tidak ada seller Multi=Ya yang eksplisit menulis "all zona/nasional" (hanya SSP2 pada Telkomsel 2.000 yang eksplisit). **Pantau transaksi pertama**; jika gagal di luar zona, kembali ke seller yang lebih eksplisit.
4. **Penambahan gagal diam-diam**: Sausage Man (8), Delta Force (12), Free Fire Max (10), Identity V (4) tidak muncul — perlu diulang.
5. **Seller CV*** menolak simpan** (minta KTP/administrasi pajak) dan menggagalkan seluruh batch tanpa toast — dikeluarkan dari pemilihan; selalu verifikasi reload.
6. **Harga Max lama berisiko** (ML 5/10/12D, FF 12/50/70/140/355D: sama dengan harga seller) — belum diubah.
7. Konsistensi seller game perlu ditinjau (Genshin termurah vs Magic Chess berikutnya).
8. Cut-off/jam CS tidak tersimpan untuk 32 SKU ML pertama dan sebagian lain (lihat dashboard).
9. Penolakan: Razer Gold (Games hanya versi Malaysia), region luar negeri, "Cek Username"/"Cek Nama", ML Weekly Pass Umum (region tak terbukti; versi Indonesia dipakai), judul ber-seller sedikit (Lords Mobile, Stumble Guys, Ragnarok M/Origin, Zenless Zone Zero, Honkai Impact 3, Wild Rift), PLN 5.000.000 (1 seller), PLN pascabayar (tidak ada di daftar prabayar); seller ditolak karena Multi=Tidak, jabber, cut-off >90 mnt, harga anomali (mis. KC*** 5% di bawah pesaing), "produk promo tidak masuk komplain".
10. Agent 2 sempat terhenti oleh batas sesi API lalu dilanjutkan. Tidak ada OTP/CAPTCHA/login yang diminta sepanjang pekerjaan.

## 3. Sisa pekerjaan

Voucher (≤20 jenis); 362 SKU ML Umum; sisa PUBG/FF/CODM/AoV; ulang 4 judul gagal; judul game lain (baru 15 dari 35); Data/Paket internet, Paket SMS & Telpon, Masa Aktif, Aktivasi Perdana, TV; nominal pulsa tambahan (Telkomsel 6–9k, 65k, 85–95k, ≥150k; Indosat 35/45/55/65/85/125k, ≥250k); bersihkan duplikat Tri; tinjau Harga Max lama.

---

## 4. Detail Agent 1 — Game & Voucher (laporan agent apa adanya)

### Hasil Agent 1 (Game & Voucher) - 2026-10-16

Status: BERHENTI SEBELUM SELESAI. Ekspansi massal (ratusan SKU Mobile Legends via loop otomatis) ditolak oleh pengaman (kategori "Real-World Transactions"). Tidak ada upaya mengakali. Voucher BELUM dikerjakan sama sekali.

#### Verifikasi (reload /buyer-area/product, baca ulang tiap baris: seller valid + Harga Max > 0 + sakelar ON)
187 baris terbaca ON+seller valid+Harga Max>0 setelah reload (termasuk 9 SKU yang sudah ada sebelumnya: ML 5/10/12D, ML Weekly Diamond Pass (Umum), FF 12/50/70/140/355D; 5/10/12D & FF lama Harga Max = harga seller, tidak saya ubah). Yang saya tambahkan = ~178.

| Game / sub-tab | SKU terverifikasi ON |
|---|---|
| Mobile Legends Umum | 35 (32 baru + 3 lama) + Membership 1 (lama) |
| Mobile Legends Indonesia | 2 (Weekly Diamond Pass (Indonesia), Twilight Pass (Indonesia)) |
| PUBG Mobile (Umum) | 20 |
| Free Fire Umum | 33 (28 baru + 5 lama); Membership 2 (Mingguan, Bulanan) |
| Garena Shells | 4 |
| Genshin Impact | 6 kristal + Welkin Moon = 7 |
| Honkai Star Rail | 6 |
| Valorant | 6 |
| Point Blank | 7 |
| Call of Duty Mobile | 12 |
| Arena of Valor | 10 |
| Honor of Kings | 9 |
| Super Sus | 6 |
| Eggy Party | 8 |
| Blood Strike | 6 |
| Magic Chess Go Go | 13 |
Total judul game aktif: 15 (dari batas 35). Voucher: 0.

#### Metode pemilihan seller
Seller termurah yang lolos: stok bukan 0, deskripsi tanpa zonasi/gangguan/region luar, cut-off <= 90 mnt (00:00-00:00 dibaca "tanpa cut-off", TIDAK terjamin), jam CS >= 10 jam. Harga Max = harga seller x1.06 dibulatkan ke atas kelipatan 5. Stok semua seller "Unlimited" = BUKAN jaminan: semua SKU berstatus "perlu verifikasi stok" (tidak ada transaksi nyata dilakukan). Cut-off/jam CS per SKU untuk 32 SKU ML pertama dan sebagian lain tidak tersimpan di log; baca di dashboard (tidak terverifikasi di file ini). Zona: game top-up by ID, tidak ada zonasi seller; deskripsi seller ML menyebut "All Region" (akun apa pun), Indonesia = sub-tab Umum/Indonesia.

#### Daftar SKU (kode seller | harga seller | Harga Max | ON terverifikasi=ya semua)
Format: SKU: seller(kode, nama tersamar) harga/max. Tipe i=IP, a=api.
### Garena Shells (cut-off 23:30-00:30)
33 Shell i:VGR10 Sa* 9015/9560; 66 i:GARENA20P PP* 18055/19140; 165 i:GARENA50P PP* 44085/46735; 330 i:VGR100 Sa* 81975/86895. (Seller CV*** sebelumnya ditolak sistem: "wajib KTP untuk administrasi perpajakan".)
### Mobile Legends Umum
5D i:MLB5 Ae* 1565/1565 (lama); 10D a:ML-10 JO* 3139/3139 (lama); 12D i:HML12 Mi* 3681/3681 (lama); 19D a:di-ml-19 FA* 5747/6095; 28D i:ML28 ZB* 8555/9070; 36D i:GML36 op* 10750/11395; 44D a:di-ml-44 FA* 12545/13300; 56D i:MLG56 BA* 15910/16865; 59D i:MLG59 BA* 16510/17505; 74D i:MLD74 IS* 21315/22595; 85D i:ML85 ZB* 24560/26035; 86D a:GML86 PT* 24500/25970; 100D a:ML100 Ku* 28551/30265; 112D a:GML112 PT* 31100/32970; 140D a:GML140 PT* 37900/40175; 170D i:ML170 ZB* 48525/51440; 172D a:GML172 PT* 47500/50350; 185D a:di-ml-185 FA* 52771/55940; 222D i:MLD222 IS* 63100/66890; 240D a:ML240 Ku* 66331/70315; 257D a:GML257 PT* 69900/74095; 284D a:ML284 Ku* 78799/83530; 296D a:di-ml-296 FA* 83562/88580; 344D a:GML344 PT* 94500/100170; 370D i:MLD370 IS* 103863/110095; 408D a:di-ml-408 FA* 114945/121845; 429D a:MLI_429 Ga* 121565/128860; 514D a:GML514 PT* 134450/142520; 568D a:di-ml-568 FA* 156745/166150; 600D a:MLBB_ID_600 Ga* 166498/176490; 706D a:GML706 PT* 183110/194100; 875D i:MLD875 IS* 240600/255040; 1159D i:ML1159 SM* 320500/339730; 2010D i:MBL2010 Me* 522850/554225; 4830D a:ML4830 Ku* 1257933/1320165. Weekly Diamond Pass (Umum, lama, region tidak terbukti) i:MLDW7 DF* 30495/30495.
### Mobile Legends Indonesia
Weekly Diamond Pass (Indonesia) a:sncy3817438 KA* 28343/30045 (cut 00:00-00:00, CS 11:00-03:59); Twilight Pass (Indonesia) a:S69969825 PT* 145317/154040 (CS 08:00-23:00).
### PUBG Mobile (deskripsi seller: "PUBG MOBILE INDONESIA")
60 i:GVIPI60 MG* 15394/16320; 120 i:GVIPI120 30777/32625; 180 i:GVIPI180 42840/45415; 240 i:GVIPI240 57104/60535; 325 a:-UCPUBGM300_25 La* 77125/81755; 385 a:PUBG385 Ku* 91569/97065; 445 Ku* 107339/113780; 505 Ku* 123109/130500; 565 Ku* 138879/147215; 660 Ku* 152437/161585; 720 Ku* 168299/178400; 780 Ku* 184069/195115; 840 i:GVIPI840 MG* 187023/198245; 900 MG* 201285/213365; 985 a:PUBG985 Ku* 228299/242000; 1320 i:GVIPI1320 MG* 288416/305725; 1500 a:PUBG1500 PT* 328050/347735; 1800 a:-UCPUBGM1500_300 La* 388725/412050; 3850 a:PUBG3850 Ku* 764124/809975; 8100 i:GVIPI8100 MG* 1453930/1541170.
### Free Fire Umum (baru; harga seller/max)
5 i:FF5 ZB* 724/770; 10 i:FF10 ZB* 1448/1535; 20 i:FF20 ZB* 2896/3070; 25 i:FF25 ZB* 3620/3840; 30 i:FF30 ZB* 4344/4605; 40 i:KFF40 KH* 5600/5940; 55 i:FFL55 TE* 6482/6875; 60 a:ff60 pa* 7209/7645; 75 i:LFFP75 li* 8585/9105 (seller termurah 6005 ditolak: anomali jauh di bawah kompetitor); 80 i:FFL80 TE* 9359/9925; 90 i:KFF90 KH* 10615/11255; 100 KFF100 KH* 11470/12160; 120 i:FFK120 BA* 13470/14280; 150 KFF150 17205/18240; 160 KFF160 17905/18980; 190 i:FFL190 TE* 21592/22890; 200 KFF200 22985/24365; 210 KFF210 23440/24850; 280 KFF280 31605/33505; 300 a:ff300 pa* 33908/35945 (termurah ditolak anomali); 500 KFF500 56000/59360; 720 i:FFD720 op* 79500/84270; 1000 i:FFL1000 TE* 110800/117450; 1450 i:FFD1450 op* 160230/169845; 2000 i:PFF2000 WU* 223325/236725; 2180 i:FFD2180 op* 240550/254985; 3640 i:FFL3640 TE* 397532/421385; 7290 i:FFL7290 TE* 796485/844275. Lama (tidak diubah): 12 a:FF_ID_12 NE* 1599/1601; 50 i:SFF50 Se* 7105/7105; 70 a:4830.6 HE* 8488/8488; 140 a:FF_ID_140 T4* 15826/15868; 355 i:KP_FF355 PT* 39336/39365 (Harga Max lama nyaris sama dengan harga seller; berisiko gagal bila harga naik).
Membership: Mingguan i:PFFKM WU* 24192/25645; Bulanan i:PFFKB WU* 72525/76880.
### Arena of Valor (seller api AOV_ID_* ON*, cut-off 00:00-00:00)
40 8003/8485; 90 16005/16970; 230 40011/42415; 470 79996/84800; 950 159966/169565; 1430 239936/254335; 2390 399876/423870; 4800 800737/848785; 24050 a:AOV24050 Ku* 4066974/4310995; 48200 a:AOV48200 Ku* 8211829/8704540.
### Call of Duty Mobile
31 a:CODM_ID_31 ON* 3998/4240; 63 i:CODM63 Di* 8100/8590; 128 Di* 16200/17175; 321 Di* 40500/42930; 645 Di* 81000/85860; 800 Di* 97200/103035; 1373 a:CODM_ID_1373 ON* 159728/169315; 2060 i:CODM2060 Di* 243000/257580; 2750 a:CODM2750 Ku* 303074/321260; 3564 a:CODM_ID_3564 ON* 399283/423240; 5618 a:CODM5618 Ku* 582199/617135; 7656 a:CODM7656 Ku* 797524/845380.
### Valorant (Indonesia)
475 a:-VAL475 La* 51700/54805; 1000 103374/109580; 2050 206723/219130; 3650 358979/380520; 5350 515848/546800; 11000 a:VR11000 Ku* 999861/1059855.
### Genshin Impact (Umum, seller MG*: "ID SAJA = ASIA")
60 i:GVIGI60 10733/11380; 300+30 GVIGI330 58256/61755; 980+110 GVIGI1090 177235/187870; 1980+260 GVIGI2240 384023/407065; 3280+600 GVIGI3880 590942/626400; 6480+1600 GVIGI8080 1182143/1253075; Welkin Moon GVIGI1 58747/62275. Catatan: harga MG* 25% di bawah seller lain; dipakai karena konsisten dan penjelasan jelas, tetap perlu dipantau.
### Honkai Star Rail
60 a:HSROS60_S31 MA* 15281/16200; 300+30 75424/79950; 980+110 237674/251935; 1980+260 i:KP_HSR1980 PT* 450927/477985; 3280+600 i:KP_HSR3280 752139/797270; 6480+1600 a:HSROS6480_S31 1520130/1611340.
### Point Blank (seller UPPB* Ha*, cut-off 00:00-00:00)
1.200 PB 8600/9120; 2.400 17200/18235; 6.000 43000/45580; 12.000 86000/91160; 24.000 172000/182320; 36.000 258000/273480; 60.000 430000/455800.
### Honor of Kings
16 T i:GHOK16 2916/3095; 80 i:HFK80 14210/15065; 240 HFK240 42275/44815; 400 HFK400 71875/76190; 560 HFK560 98425/104335; 800 LHOK800 146000/154760; 1.200 a:HOK1200 217100/230130; 2.400 a:HOK2400 435100/461210; 4.000 LHOK4000 720075/763280.
### Super Sus
100 i:GVISP6 10030/10635; 310 GVISP7 29839/31630; 520 SUS520 49925/52925; 1.060 GVISP9 101695/107800; 2.180 GVISP10 208930/221470; 5.600 SUS5600 534025/566070.
### Eggy Party
60C a:di-EP60 11792/12500; 120C EGGPRT120 23110/24500; 300C EGGPRT300 58775/62305; 700C a:EGGY_757 137197/145430; 1380C a:EGGY_1524 270469/286700; 2080C EGGPRT2080 381275/404155; 3450C EGGPRT3450 636275/674455; 6880C EGGPRT6880 1259580/1335155.
### Blood Strike
100G a:BS_ID_100 12626/13385; 300 37872/40145; 500 63104/66895; 1.000 126183/133755; 2.000 252340/267485; 5.000 630813/668665.
### Magic Chess Go Go (seller termurah MG* GVIMC* ditolak oleh aturan anomali >12%, dipakai seller berikutnya; tidak konsisten dengan keputusan Genshin - tinjau)
5D a:MCGG5-S5 1517/1610; 12 i:GVIMC2 3335/3540; 19 GVIMC3 4863/5155; 28 GVIMC4 7289/7730; 44 a:di-mc-44id 11520/12215; 59 a:MCGG59-S5 16118/17090; 85 di-mc-85id 22938/24315; 170 di-mc-170id 45158/47870; 240 di-mc-240id 62899/66675; 296 di-mc-296id 77414/82060; 408 di-mc-408id 107341/113785; 568 di-mc-568id 145152/153865; 875 di-mc-875id 225075/238580.

#### Ditolak / tidak ditambahkan
- Razer Gold (kategori Games): hanya Malaysia (RM), seller 2 -> ditolak (region). Voucher Razer belum diperiksa.
- Cek Username (semua game): dilewati.
- Sub-tab region luar (Malaysia, Singapore, Filipina, Thailand, Brazil, Global, Russia, Turkey, Vietnam, USA, dll.): tidak disentuh. ML Membership/Weekly Pass Umum (151 seller) tidak ditambahkan: region tidak terbukti; dipakai versi "(Indonesia)".
- Seller dengan harga anomali (>12% di bawah kompetitor berikutnya) ditolak otomatis kecuali Genshin (lihat catatan).
- Seller CV*** (CV SAGARAMOBILE): sistem menolak simpan, wajib KTP/administrasi pajak -> diblokir.
- Stok rendah/ditinjau: ML Starlight combo (4-12 seller), Lords Mobile (maks 13 seller), Stumble Guys (maks 16), Ragnarok M (<=19), Ragnarok Origin (<=14), Zenless Zone Zero (18), Honkai Impact 3 (12), Wild Rift (kebanyakan <5), PUBG Royale Pass/UC kecil (<15 seller), AOV nominal kecil (5 seller), Genshin/HSR paket multi 2x-5x (2-9 seller), Delta Force (belum dicek seller Indonesia vs Garena/Malaysia), Undawn, Tom and Jerry, Football Master 2, Identity V, Free Fire Max, Sausage Man: lihat di bawah.

#### Kendala / belum selesai
1. Ditambahkan tapi TIDAK muncul di /product (penambahan gagal diam-diam, perlu diulang): Sausage Man (8), Delta Force (12), Free Fire Max (10), Identity V (4). Belum diaktifkan; belum ada yang perlu dihapus.
2. Beberapa simpan gagal diam-diam (tanpa toast) karena satu seller CV*** meminta KTP; semua perubahan dalam batch itu ikut batal. Diperbaiki, lalu diverifikasi reload.
3. Ekspansi ML: 362 SKU Umum dengan >=5 seller siap ditambahkan, tetapi pengaman menolak loop otomatis penambahan massal. Belum dilakukan. Sisa judul (PUBG ~160 SKU lain, Free Fire ~100 lain, CODM, AOV, dll.) dan seluruh Voucher belum dikerjakan.
4. Tidak ada OTP/CAPTCHA/login diminta. Tidak ada transaksi nyata.
5. Catatan teknis: skrip JS >45 detik memutus koneksi tetapi tetap jalan di halaman; pakai job latar + polling.

---

## 5. Detail Agent 2 — PLN, pulsa, e-money, ganti seller (laporan agent apa adanya)

### Hasil Agent 2 (PLN & digital) - 2026-10-16 (dalam proses)

#### PLN (terverifikasi reload: seller valid, Harga Max benar, sakelar ON) - 10 SKU
Metode: dialog Ubah Seller, urut harga naik, pilih termurah yang layak (Multi=Ya, cut-off <=90 mnt, CS wajar). Harga Max = harga x1.06 naik ke kelipatan 5. Stok semua "Unlimited" (bukan jaminan).
| Produk | SKU | Seller | Harga | Harga Max | Cut-off | Jam CS | Alasan |
|---|---|---|---|---|---|---|---|
| PLN 5.000 | pre34883047 | IP pln5 El*** | 5.805 | 6.155 | 23:30-00:30 | 08:00-21:30 | sama harga dengan Ag*** (cut-off 00:00-00:00 tak jelas), dipilih yg cut-off terdefinisi |
| PLN 10.000 | pre34883048 | IP PLN10 El*** | 10.805 | 11.455 | 23:30-00:30 | 08:00-21:30 | idem |
| PLN 15.000 | pre34883049 | IP P15 In*** | 15.830 | 16.780 | 23:45-00:30 | 07:00-23:00 | termurah layak |
| PLN 20.000 | pre34883050 | IP PLN20P Tw*** | 19.210 | 20.365 | 23:30-00:30 | 08:00-23:00 | termurah; "promo stok sendiri" (pantau) |
| PLN 25.000 | pre34883051 | IP P25 In*** | 25.830 | 27.380 | 23:45-00:30 | 07:00-23:00 | DI*** 25.809 selisih Rp21 ditolak (CS 00:35-23:30) |
| PLN 50.000 | pre34883052 | IP PLN50P Tw*** | 49.025 | 51.970 | 23:30-01:00 | 08:00-23:00 | termurah (promo, pantau) |
| PLN 100.000 | pre34883053 | IP PLX100 YO*** | 99.350 | 105.315 | 23:30-00:30 | 00:00-23:59 | PT*** jabber 97.825 ditolak: Multi=Tidak |
| PLN 200.000 | pre34883054 | IP PLN200 RS*** | 195.025 | 206.730 | 23:45-00:15 | 00:00-23:45 | Ja*** 199.999 ditolak cut-off 22:00-04:00 |
| PLN 500.000 | pre34883055 | IP PLN500 RS*** | 495.025 | 524.730 | 23:45-00:15 | 00:00-23:45 | idem |
| PLN 1.000.000 | pre34883056 | IP PLN1000 RS*** | 995.000 | 1.054.700 | 23:45-00:15 | 00:00-23:45 | idem |
Ditolak PLN: PLN 5.000.000 (1 seller), Cek Nama Token PLN (produk cek, bukan transaksi; dilewati). Pascabayar PLN: tidak ada di tab PLN produk prabayar (hanya "Umum", 12 baris).
Catatan: batas penambahan massal 10 produk per aksi.

#### E-Money (disimpan; verifikasi reload dilakukan di bagian akhir bila ada; konfirmasi dialog = semua Valid)
Seller sedikit (GoPay Customer 5, DANA 5-6, ShopeePay 3, OVO 2, LinkAja 2): OVO/LinkAja/ShopeePay TIDAK ditambahkan (stok rendah <5 seller). Sudah ada sebelumnya (bukan milik saya): Go Pay 50k & 100k (Lu***), DANA 20k & 50k (Lu***), Cek Nama DANA, ShopeePay 50k/100k (milik akun, tidak disentuh).
GoPay (seller IP R-GPK* TO***, harga=nominal+605..625, cut-off 23:30-00:30, CS 08:30-23:30; Lu*** 11.805 dan PT*** ditolak karena lebih mahal): 10k 10.605/Max 11.245 (pre34883204); 15k 15.610/16.550; 20k 20.610/21.850; 25k 25.610/27.150; 30k 30.625/32.465; 40k 40.625/43.065; 60k 60.625/64.265; 75k 75.625/80.165.
DANA (api dana* Lu***, cut-off 00:00-00:00, CS 00:00-00:00; PT*** DANA_xxxx 50-85 lebih murah ditolak: cut-off 23:30-01:30 >90 mnt): 10k 10.150/10.760 (pre34883215); 15k 15.150/16.060; 25k 25.150/26.660; 30k 30.150/31.960; 75k 75.150/79.660; 100k 100.150/106.160; 150k 150.150/159.160; 200k 200.150/212.160.
Verifikasi: sebelum simpan, vf menunjukkan seller, Harga Max, ON benar untuk 16 baris; dialog Konfirmasi 16 baris Valid, Simpan -> toast. Reload-verifikasi akhir: lihat bagian Verifikasi bawah.

E-Money: VERIFIKASI RELOAD SELESAI - GoPay 8 baru + DANA 8 baru semua seller valid, Harga Max benar, ON (16/16).

#### Pulsa Tri (disimpan & terverifikasi muncul setelah reload: ya)
Seller dipilih termurah dengan Multi=Ya, cut-off <=90 mnt. Seller jabber / Multi=Tidak ditolak.
15k RM15 AM*** 13.860/14.695 (cut 23:45-00:15, CS 00:01-23:59); 25k TP25 PP*** 23.948/25.385 (23:30-00:30, 05:00-00:30); 30k THX30 KA*** 28.300/30.000 (23:00-23:30, 05:00-21:30); 40k TP40 PP*** 36.423/38.610; 50k TP50 PP*** 46.348/49.130; 60k TP60 PP*** 56.198/59.570; 70k TP70 PP*** 65.198/69.110; 75k TP75 PP*** 70.350/74.575. Tri 5k/10k/20k sudah ada (tidak diubah).
Catatan kendala: penambahan Tri 10 SKU dilakukan 2x karena tampilan "Total Produk Anda" tidak menyegarkan; akibatnya ada 10 baris DUPLIKAT berstatus Invalid Seller/OFF (kode pre34883580-589, mis. Three 15.000..100.000). Tidak aktif, tidak dihapus (menunggu keputusan). Tri 80k/100k asli (pre34883486/487) belum diberi seller.
Tri tambahan setelah itu: 80k TP80 PP*** 74.298/78.760 (kode pre34883588), 100k TP100 PP*** 92.705/98.270 (pre34883589); disimpan (Konfirmasi Valid).

#### Pulsa Telkomsel baru (disimpan, reload terverifikasi untuk baris 3k..55k terbaca; baris 60k-80k Valid di dialog Konfirmasi)
Telkomsel zona-sensitif: seller yang deskripsinya menyebut Zona 1/zonasi ditolak; seller jabber/Multi=Tidak ditolak; CV*** ditolak.
3k TR3K Tu*** 3.555/3.770 (cut 23:45-00:15, CS 00:00-23:59); 4k TR4K Tu*** 4.555/4.830; 35k TMK35 DR*** 32.940/34.920 (cut 00:00-00:00, CS 24 jam, stok mochan mix; AM*** 32.225 ditolak Multi=Tidak); 40k HSP40 Zo*** 38.925/41.265 (23:30-00:30, 00:01-23:59); 45k TEO45 PT*** 44.324/46.985 (23:30-00:30, 00:30-23:30; CV*** 44.330 ditolak); 55k S55 PT*** 54.150/57.400 (23:30-00:30, 24 jam); 60k TEO60 PT*** 59.087/62.635; 70k TEO70 PT*** 68.932/73.070 (GX*** 68.900 selisih Rp32 ditolak); 75k SHPP75 PT*** 72.790/77.160 (23:40-00:25, 24 jam); 80k TEO80 PT*** 78.772/83.500 (KC*** 74.925 ditolak: anomali 5% di bawah pesaing).
Kode: pre34883299..308 (3k,4k,35k,40k,45k,55k,60k,70k,75k,80k).

#### Pulsa Indosat baru (disimpan; REVERSI reload terverifikasi: ya, 10/10 seller valid, Harga Max benar, ON)
12k IN12 Sp*** 11.460/12.150 (cut 23:50-00:10, CS 00:10-23:50); 15k PULRID15 MG*** 14.445/15.315 (cut 00:00-00:00, CS 07:30-00:30; hanya seller Multi=Ya terdekat); 40k PULRID40 MG*** 39.075/41.420; 60k INH60 KA*** 57.860/61.335 (23:00-23:30, 05:00-21:30); 70k INH70 KA*** 67.375/71.420; 80k INR80 SH*** 77.025/81.650 (23:15-00:15, 07:00-23:59); 90k PULRID90 MG*** 86.445/91.635; 100k IP100 RS*** 93.300/98.900 (23:45-00:15, 00:00-23:45); 150k DG_ISR150 ZA*** 140.445/148.875 (23:30-00:30, 24 jam); 200k DG_ISR200 ZA*** 189.759/201.150. Kode pre34883331..340 (12,15,40,60,70,80,90,100,150,200).
Seller jabber / Multi=Tidak ditolak di semua SKU Indosat. Indosat 5k,10k,20k,25k,30k,50k sudah ada sebelumnya (tidak diubah; 30k Multi=Tidak).

#### Pulsa XL baru (disimpan; reload terverifikasi: ya, 10/10)
Seller termurah Multi=Ya; "Pulsa Transfer" (Ba***) dan jabber ditolak. 15k XLS15 XA*** 14.100/14.950 (cut 23:45-00:15, CS 00:30-23:30); 25k XLS25 XA*** 23.450/24.860; 30k XN30 Sp*** 28.625/30.345 (23:50-00:10, 00:10-23:50); 40k XLS40 XA*** 39.650/42.030; 50k PULRXD7 MG*** 48.115/51.005 (00:00-00:00, 07:30-00:30); 60k XLS60 XA*** 59.550/63.125; 70k XLS70 XA*** 69.500/73.670; 80k XLS80 XA*** 79.600/84.380; 100k XLS100 XA*** 97.450/103.300; 150k AXP150 PP*** 149.745/158.730 (23:30-00:30, 05:00-00:30). Kode pre34883350..359. XL 5k/10k sudah ada (Multi=Tidak, tidak diubah).

#### Pulsa Axis baru (disimpan; reload terverifikasi: ya, 10/10)
15k AXS15 XA*** 14.100/14.950; 25k AXS25 XA*** 23.450/24.860; 30k AXS30 XA*** 29.550/31.325; 40k AXS40 XA*** 39.650/42.030; 50k XAA50 KA*** 47.650/50.510 (23:00-23:30, 05:00-21:30); 60k AXS60 XA*** 59.550/63.125; 100k XAA100 KA*** 96.800/102.610; 150k AXL150 TR*** 149.155/158.105 (23:30-00:30, 24 jam); 200k XA200 ZI*** (api) 199.160/211.110 (23:28-00:15, 00:15-23:30); 300k AXL300 TR*** 298.055/315.940. Kode pre34883367..376. Axis 5k/10k sudah ada.
Catatan: Tri 80k dan 100k dipakai dari baris duplikat pre34883588/589; baris asli pre34883486/487 serta pre34883580-587 dan 590 (duplikat) tetap Invalid Seller/OFF.

#### Pulsa Smartfren baru (disimpan; reload terverifikasi: ya, 10/10)
Seller termurah Multi=Ya; jabber/Multi=Tidak ditolak. 5k SMHH5 KA*** 4.350/4.615 (cut 23:00-23:30, CS 05:00-21:30); 12k PULRSC12 MG*** 11.766/12.475 (00:00-00:00, 07:30-00:30); 15k SMHH15 KA*** 14.150/15.000; 20k SMHH20 KA*** 18.600/19.720; 25k SMHH25 KA*** 23.100/24.490; 30k SMHH30 KA*** 28.650/30.370; 40k SMN40 Sp*** 38.625/40.945 (23:50-00:10, 00:10-23:50); 50k SMHH50 KA*** 46.900/49.715; 60k SMHH60 KA*** 56.600/60.000; 100k SMHH100 KA*** 94.000/99.640. Kode pre34896977..986. Smartfren 10k sudah ada (sm10 PT***).

#### Pulsa by.U baru (disimpan; reload terverifikasi: ya, 10/10)
5k BY5P PP*** 4.940/5.240 (23:30-00:30, 05:00-00:30; Si*** 4.900 "produk promo tidak masuk komplain" ditolak); 15k BY15P PP*** 14.688/15.570; 20k BY20P PP*** 19.673/20.855; 25k BY25P PP*** 24.629/26.110; 30k BYU30 Ae*** 29.425/31.195 (23:30-00:15, 06:00-23:00); 35k BYU35 Ae*** 34.505/36.580; 40k MKIOS40 Hi*** 39.099/41.445 (23:30-00:30, 06:00-00:00; Ae*** baris dengan kode ganjil dilewati); 45k DG_PBYU45 ZA*** 44.350/47.015 (23:30-00:30, 24 jam); 50k BYU50 AM*** 49.210/52.165 (23:45-00:15, 24 jam); 100k BUB100 BI*** 96.775/102.585 (23:45-00:15, 00:00-23:59). Kode pre34896988..997. by.U 10k sudah ada.

#### Seller diganti - 8 SKU Telkomsel lama (disimpan; reload terverifikasi: ya, 8/8; Harga Max lama = harga seller diganti ke harga baru x1,06 naik ke kelipatan 5)
Dasar: hanya seller Multi=Ya, cut-off <=90 mnt, CS wajar, bukan CV***/jabber, lebih murah dari seller lama. Catatan: baik seller lama maupun pengganti tidak menyebut "all zona/nasional" secara eksplisit di deskripsi yang terbaca (tidak ada seller Multi=Ya yang eksplisit nasional di 60 baris pertama), jadi keandalan zona TIDAK terverifikasi untuk keduanya - pantau transaksi pertama.
| SKU | Seller lama (harga) | Seller baru (kode) | Harga baru | Harga Max lama -> baru | Cut-off | Jam CS |
|---|---|---|---|---|---|---|
| 5k (s5) | api S151948 PT*** (6.300) | IP TU5 Ad*** | 4.850 | 6.300 -> 5.145 | 00:00-00:00 | 07:30-22:00 (Si*** 4.840 ditolak: "produk promo tidak masuk komplain") |
| 10k (s10) | IP S10 Ve*** (10.160) | IP TX10 Sp*** | 9.820 | 10.160 -> 10.410 | 23:50-00:10 | 00:10-23:50 |
| 15k (s15) | IP MOC15 BC*** (14.759) | IP HSP15 Zo*** | 14.445 | 14.764 -> 15.315 | 23:30-00:30 | 00:01-23:59 |
| 20k (s20) | api S21279 PT*** (21.010) | api TSP20 PT*** | 19.065 | 21.010 -> 20.210 | 23:29-00:16 | 00:15-23:30 |
| 25k (s25) | api 147 AG*** (25.004) | IP HSP25 Zo*** | 24.055 | 25.004 -> 25.500 | 23:30-00:30 | 00:01-23:59 |
| 30k (s30) | IP SL30 Me*** (29.555) | IP TX30 Sp*** | 29.100 | 29.555 -> 30.850 | 23:50-00:10 | 00:10-23:50 |
| 50k (s50) | IP TS50 Mi*** (49.605) | IP TN50 Sp*** | 47.175 | 49.605 -> 50.010 | 23:50-00:10 | 00:10-23:50 |
| 100k (s100) | api S21295 PT*** (104.290) | IP TN100 Sp*** | 94.775 | 104.290 -> 100.465 | 23:50-00:10 | 00:10-23:50 |
Telkomsel 2k (pre34880578) tidak diubah. Tidak ada SKU yang dihapus.

#### Belum dikerjakan (sisa)
Data/Paket internet, Paket SMS & Telpon, Masa Aktif, Aktivasi Perdana, TV: belum disentuh. E-Money OVO (2 seller), LinkAja (2), ShopeePay (3 seller) tidak ditambahkan karena stok seller sangat sedikit. Pascabayar PLN tidak ada di daftar produk prabayar. Nominal pulsa tambahan (Telkomsel 6-9k/65k/85k-95k/150k+, Indosat 35k/45k/55k/65k/85k/125k/250k+, dll.) belum.

#### Total SKU baru terverifikasi reload (sesi ini, Agent 2)
PLN 10, GoPay 8, DANA 8, Tri 10 (3 lama tidak diubah), Telkomsel 10, Indosat 10, XL 10, Axis 10, Smartfren 10, by.U 10 = 96 SKU.

#### (sisa, sebelumnya) Pulsa Telkomsel (10 SKU: 3k,4k,35k,40k,45k,55k,60k,70k,75k,80k) -> sudah selesai di atas; Indosat (12,15,40,60,70,80,90,100,150,200k), XL (15,25,30,40,50,60,70,80,100,150k), Axis (15,25,30,40,50,60,100,150,200,300k) sudah DITAMBAHKAN ke daftar (status Invalid Seller/OFF) tetapi seller belum dipilih -> belum aktif.

---

## 6. Telkomsel 2.000 (pilot, koordinator)

SKU pre34880578 · seller api SSP2 PT*** · Rp 2.545 · Harga Max 2.700 · stok Unlimited (indikator) · cut-off 23:25–00:30 · CS 07:00–23:00 · ON ✅. Seller lebih murah (SZ2A Rp 2.105 dst.) ditolak: terbatas zona; SSP2 eksplisit "ALL ZONA".
