<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Cek Anatomi & Gerakan — dijalankan sebelum gambar/video dibuat (tanpa AI, tanpa biaya).
 *
 * 1. Membaca isi adegan: benda apa yang DIPEGANG tiap tokoh dan gerakan tangan apa
 *    (melambai, menunjuk, mencicipi, ...) yang diminta.
 * 2. Membagi tangan kanan/kiri secara masuk akal (alat masak → kanan, HP → kiri, dst.).
 * 3. Memberi PERINGATAN bila tangan tidak cukup (mis. 3 benda untuk 2 tangan),
 *    bila gerakan terlalu banyak untuk durasi video, atau benda yang dipegang
 *    belum dicentang sebagai properti adegan.
 * 4. Menyusun blok "ANATOMI & GERAKAN" yang disisipkan ke prompt gambar & video:
 *    tangan benar-benar menggenggam benda (tidak melayang/menembus), 5 jari,
 *    tanpa tangan tambahan, gerakan bertahap & masuk akal.
 */
final class MotionCheck
{
    /** Benda yang lazim dipegang tangan → [nama tampilan, tangan pilihan]. */
    private const HELD = [
        'hp' => ['HP', 'kiri'], 'ponsel' => ['HP', 'kiri'], 'handphone' => ['HP', 'kiri'], 'telepon' => ['HP', 'kiri'],
        'sendok' => ['sendok', 'kanan'], 'sutil' => ['sutil', 'kanan'], 'spatula' => ['spatula', 'kanan'],
        'pisau' => ['pisau', 'kanan'], 'korek' => ['korek api', 'kanan'], 'gayung' => ['gayung', 'kanan'],
        'tangguk' => ['tangguk', 'kanan'], 'serok' => ['serok', 'kanan'], 'dayung' => ['dayung', 'kanan'],
        'senter' => ['senter', 'kanan'], 'kipas' => ['kipas', 'kanan'], 'payung' => ['payung', 'kanan'],
        'piring' => ['piring', 'kiri'], 'mangkuk' => ['mangkuk', 'kiri'], 'gelas' => ['gelas', 'kiri'],
        'cangkir' => ['cangkir', 'kiri'], 'buku' => ['buku', 'kiri'], 'keranjang' => ['keranjang', 'kiri'],
        'tutup panci' => ['tutup panci', 'kiri'], 'ikan' => ['ikan', 'kiri'], 'remote' => ['remote', 'kanan'],
        // Tutup tangki/jeriken/botol hanya dibuka lalu dilepas — bukan benda yang terus digenggam
        'tutup tangki' => ['', ''], 'tutup jeriken' => ['', ''], 'tutup botol' => ['', ''],
        'tutupnya' => ['tutup panci', 'kiri'], 'tutup' => ['tutup panci', 'kiri'],
        'jeriken' => ['jeriken', 'kanan'], 'corong' => ['corong', 'kiri'],
        'gagang kayu engkol' => ['engkol', 'kanan'], 'engkol' => ['engkol', 'kanan'],
    ];

    /** Kata kerja yang berarti benda DIPEGANG (benda disebut paling jauh 4 kata sesudahnya). */
    private const HOLD_VERBS = 'menuang(?:\s+\S+){0,4}? dari|membuka|menutup|menyingkap|memegang|menggenggam|mengangkat|mengarahkan|menyorotkan|menyodorkan|mendekatkan|membawa|menunjukkan|memperlihatkan|mengacungkan|menyalakan(?:nya)? dengan|mengaduk(?:nya)?(?:\s+\S+){0,4}? dengan|merekam(?:nya)? dengan|mencicipi(?:\s+\S+){0,3}? dengan|memotong(?:\s+\S+){0,3}? dengan|satu tangan memegang|tangan lain memegang';

    /** Gerakan yang memakai satu tangan sendiri (tanpa benda). */
    private const GESTURES = [
        'melambai' => 'melambai', 'menunjuk' => 'menunjuk', 'acungkan jempol' => 'mengacungkan jempol',
        'mengacungkan jempol' => 'mengacungkan jempol', 'menepuk' => 'menepuk', 'mengelus' => 'mengelus',
        'menutup mulut' => 'menutup mulut', 'memutar knop' => 'memutar knop', 'mengusap' => 'mengusap',
        'menahan rangka' => 'menahan rangka mesin', 'mengibas' => 'mengibas asap', 'tangan di pinggang' => 'bertolak pinggang', 'bertolak pinggang' => 'bertolak pinggang', 'berkacak pinggang' => 'bertolak pinggang',
    ];

    /**
     * Hasil cek satu adegan.
     * @return array{hands: array<string, array{kanan:?string,kiri:?string,gestures:array}>, warnings: string[], ok: bool}
     */
    public static function check(array $scene, array $assets, string $kind = 'image'): array
    {
        $chars = $assets['character'] ?? [];
        $props = $assets['prop'] ?? [];
        $visual = trim((string) ($scene['visual_description'] ?? ''));
        $action = trim((string) ($scene['character_action'] ?? ''));
        // Benda di tangan: video mulai dari gambar adegan, jadi pakai "Yang terlihat" + aksi video
        $text = $kind === 'video' && $action !== '' ? $visual . ' ' . $action : $visual;
        $hands = [];
        $warnings = [];

        $people = self::people($chars);
        $owned = self::ownText($text, $people);
        foreach ($people as $name) {
            $t = $owned[$name] ?? '';
            if ($t === '') {
                continue;
            }
            $held = self::heldObjects($t);
            $gest = self::gestures($t);
            $plan = self::assign($held);
            // Sisi yang DITULIS di adegan ("tangan kanan menggenggam HP", "tangan kiri melambai") selalu menang
            foreach (self::explicitSides($t) as $side => $what) {
                $other = $side === 'kanan' ? 'kiri' : 'kanan';
                if (isset($what['obj'])) {
                    if ($plan[$other] === $what['obj']) {
                        $plan[$other] = $plan[$side];
                    }
                    $plan[$side] = $what['obj'];
                }
                if (isset($what['gesture'])) {
                    if ($plan[$side] !== null && $plan[$other] === null) {
                        $plan[$other] = $plan[$side];
                    }
                    $plan[$side] = null;
                    $plan['fixed_' . $side] = $what['gesture'];
                }
            }
            $free = (int) ($plan['kanan'] === null) + (int) ($plan['kiri'] === null);
            if (count($held) > 2) {
                $warnings[] = mb_strtoupper($name) . ' memegang ' . count($held) . ' benda (' . implode(', ', $held) . ') padahal tangannya cuma dua. Letakkan salah satu (mis. piring di meja) atau pecah jadi dua adegan.';
            } elseif ($gest && count($gest) > $free && !preg_match('/\b(melepas|meletakkan|menaruh|menyandarkan)\b/u', mb_strtolower($t))) {
                $warnings[] = mb_strtoupper($name) . ' diminta ' . implode(' + ', $gest) . ' sambil memegang ' . implode(' & ', $held) . ' — tangan tidak cukup. Tulis tangan mana yang dipakai, atau kurangi satu aksi.';
            }
            if (preg_match('/\bmencicipi\b/u', $t) && !in_array('sendok', $held, true) && count($held) >= 2) {
                $warnings[] = mb_strtoupper($name) . ' mencicipi makanan, tapi kedua tangan sudah memegang ' . implode(' & ', $held) . '. Sebutkan cara mencicipinya (mis. menyuap dengan sendok di tangan kanan, HP diletakkan/disandarkan).';
            }
            $hands[$name] = $plan + ['gestures' => $gest, 'held' => $held];
        }

        // Benda yang dipegang tapi tidak dicentang sebagai properti → bentuknya bisa berubah-ubah
        $propText = mb_strtolower(implode(' | ', array_map(fn($p) => (string) $p['name'], $props)));
        foreach ($hands as $h) {
            foreach ($h['held'] as $obj) {
                $key = ['korek api' => 'korek', 'tutup panci' => 'panci'][$obj] ?? $obj;
                if ($propText !== '' && !str_contains($propText, mb_strtolower($key))) {
                    $warnings[] = 'Benda "' . $obj . '" dipegang tapi tidak ada di daftar properti adegan ini — bentuknya bisa tidak konsisten. Centang propertinya bila ada.';
                }
            }
        }

        if ($kind === 'video') {
            $sec = max(1, (int) ($scene['duration_sec'] ?? 8));
            $steps = self::steps($action !== '' ? $action : $visual);
            $max = max(3, (int) floor($sec / 2));
            if ($steps > $max) {
                $warnings[] = 'Aksi video berisi ±' . $steps . ' gerakan untuk ' . $sec . ' detik (wajar paling banyak ' . $max . '). Gerakan terlalu padat sering jadi patah-patah atau tangan "teleport". Ringkas aksinya.';
            }
            if (preg_match('/\b(berjalan masuk|berlari|melompat|berbalik|berputar|keluar dari)\b/u', $action) && $sec <= 6) {
                $warnings[] = 'Ada gerakan berpindah tempat dalam video ' . $sec . ' detik — pastikan pose awal sama dengan gambar adegan agar tidak meloncat.';
            }
        }

        return ['hands' => $hands, 'warnings' => array_values(array_unique($warnings)), 'ok' => !$warnings];
    }

    /** Blok aturan anatomi & gerakan untuk disisipkan ke prompt. */
    public static function promptBlock(array $scene, array $assets, string $kind): string
    {
        if (empty($assets['character'])) {
            return '';
        }
        $r = self::check($scene, $assets, $kind);
        $lines = ['ANATOMI & KONTAK TANGAN (wajib): setiap tokoh manusia punya tepat dua tangan dengan lima jari, proporsi wajar; tidak ada tangan, lengan, atau jari tambahan. Benda yang dipegang benar-benar DIGENGGAM — jari melingkari pegangan, telapak menempel; benda tidak melayang, tidak menembus tangan, tidak menempel tanpa dipegang. Satu tangan memegang paling banyak satu benda. Kaki menapak lantai; panci, piring, dan benda lain yang diletakkan bertumpu di permukaannya. Tangan HANYA melakukan aksi yang tertulis — tidak mengambil, membuka, mengangkat, atau menyentuh benda lain yang tidak disebut.'];
        $all = mb_strtolower(($scene['visual_description'] ?? '') . ' ' . ($scene['character_action'] ?? ''));
        if (preg_match('/\b(panci|periuk|kuali|wajan)\b/u', $all) && !preg_match('/\b(membuka|menutup|menyingkap|mengangkat)\s+(\S+\s+){0,2}tutup/u', $all)) {
            $lines[] = 'Tutup panci TIDAK dibuka atau diangkat oleh siapa pun: panci tetap seperti di gambar referensi (terbuka tanpa tutup, atau tutupnya tetap di tempat).';
        }
        foreach ($r['hands'] as $name => $h) {
            $parts = [];
            if ($h['kanan']) {
                $parts[] = 'tangan kanan menggenggam ' . $h['kanan'];
            }
            if ($h['kiri']) {
                $parts[] = 'tangan kiri menggenggam ' . $h['kiri'];
            }
            foreach (['kanan', 'kiri'] as $sd) {
                if (!empty($h['fixed_' . $sd])) {
                    $parts[] = 'tangan ' . $sd . ' ' . $h['fixed_' . $sd];
                    $h[$sd] = $h['fixed_' . $sd];
                    $h['gestures'] = array_values(array_diff($h['gestures'], [$h['fixed_' . $sd]]));
                }
            }
            foreach ($h['gestures'] as $g) {
                $side = $h['kanan'] === null ? 'kanan' : ($h['kiri'] === null ? 'kiri' : null);
                if ($side) {
                    $parts[] = 'tangan ' . $side . ' ' . $g;
                    $h[$side] = $g;
                }
            }
            if ($parts) {
                $lines[] = 'Pembagian tangan ' . mb_strtoupper($name) . ': ' . implode('; ', $parts) . '.';
            }
        }
        if ($kind === 'video') {
            $sec = max(1, (int) ($scene['duration_sec'] ?? 8));
            $lines[] = 'GERAKAN MASUK AKAL: mulai dari pose yang SAMA dengan gambar referensi; gerakan pelan, bertahap, dan wajar untuk ' . $sec . ' detik (paling banyak 2–3 gerakan utama). Benda tidak berpindah tangan, muncul, atau hilang sendiri; tangan yang memegang benda tetap memegangnya sampai akhir kecuali aksi menyebut meletakkannya. Tidak ada morphing wajah, tubuh, atau benda. Mulut bergerak hanya saat berbicara. Uap, api, dan air bergerak alami; kamera tidak menembus tubuh atau dinding.';
            $lines[] = 'LATAR TETAP: latar belakang (bangunan, dinding, atap, sungai, desa seberang, papan nama, pohon, langit) sama persis dengan gambar referensi dari awal sampai akhir video — tidak berubah warna, bentuk, posisi, atau jumlah; hanya air, daun, asap, dan awan yang boleh bergerak pelan.';
        }
        return implode("\n", $lines);
    }

    /** Nama tokoh manusia/hewan yang bisa beraksi (pakaian/bangunan dilewati). */
    /** Panggilan tiap tokoh (nama lengkap + awalan unik), diisi oleh people(). */
    private static array $alias = [];

    private static function people(array $chars): array
    {
        $out = [];
        self::$alias = [];
        foreach ($chars as $c) {
            $sum = mb_strtolower((string) ($c['summary'] ?? ''));
            if (str_contains($sum, 'bukan tokoh') || str_contains($sum, 'hanya pakaian')) {
                continue;
            }
            $out[] = (string) $c['name'];
            self::$alias[(string) $c['name']] = \App\Models\Asset::aliasesOf($c, $chars);
        }
        return $out;
    }

    /** Kalimat-kalimat milik tiap tokoh (pelaku = nama yang disebut pertama di kalimat). */
    private static function ownText(string $text, array $people): array
    {
        // Titik koma juga memisahkan pelaku: "Wak Wel memotret; Mikwo mengacungkan jempol"
        $sent = preg_split('/(?<=[.!?;])\s+/u', $text) ?: [];
        $own = [];
        $last = $people[0] ?? null;
        foreach ($sent as $x) {
            $best = null;
            $bestPos = PHP_INT_MAX;
            foreach ($people as $n) {
                foreach (self::$alias[$n] ?? [$n] as $call) {
                    $p = mb_stripos($x, $call);
                    if ($p !== false && $p < $bestPos) {
                        $bestPos = $p;
                        $best = $n;
                    }
                }
            }
            // Kalimat tanpa nama ("Ia mendekatkan HP ...") milik tokoh terakhir yang disebut
            $who = $best ?? (count($people) === 1 || preg_match('/\b(ia|dia|beliau|nenek|tangannya)\b/iu', $x) ? $last : null);
            if ($who !== null) {
                $own[$who] = trim(($own[$who] ?? '') . ' ' . $x);
                $last = $who;
            }
        }
        return $own;
    }

    /** "tangan kanan menggenggam HP" / "tangan kiri melambai" → [sisi => ['obj'=>..]|['gesture'=>..]] */
    private static function explicitSides(string $t): array
    {
        $low = mb_strtolower($t);
        $out = [];
        $nouns = implode('|', array_map(fn($k) => preg_quote($k, '/'), array_keys(self::HELD)));
        if (preg_match_all('/tangan\s*(kanan|kiri)(?:nya)?\s+(?:' . self::HOLD_VERBS . ')\s+(?:\S+\s+){0,4}?(' . $nouns . ')\b/u', $low, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                if (preg_match('/\b(tidak|tak|bukan|tanpa|jangan)\s+(?:' . self::HOLD_VERBS . ')/u', $x[0])) {
                    continue;
                }
                $out[$x[1]]['obj'] = self::HELD[$x[2]][0];
            }
        }
        foreach (self::GESTURES as $k => $label) {
            if (preg_match('/tangan\s*(kanan|kiri)(?:nya)?\s+(?:\S+\s+){0,2}?' . preg_quote($k, '/') . '(?!kan)/u', $low, $g)) {
                $out[$g[1]]['gesture'] = $label;
            }
            if (preg_match('/kedua\s+tangan(?:nya)?\s+(?:\S+\s+){0,2}?' . preg_quote($k, '/') . '(?!kan)/u', $low)) {
                $out['kanan']['gesture'] = $label;
                $out['kiri']['gesture'] = $label;
            }
        }
        return $out;
    }

    /** Benda yang dipegang (urut kemunculan, tanpa duplikat). */
    private static function heldObjects(string $t): array
    {
        $low = mb_strtolower($t);
        $found = [];
        $nouns = implode('|', array_map(fn($k) => preg_quote($k, '/'), array_keys(self::HELD)));
        if (preg_match_all('/(?:' . self::HOLD_VERBS . ')\s+(?:\S+\s+){0,4}?(' . $nouns . ')\b/u', $low, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[1] as $i => [$noun, $pos]) {
                // "TIDAK memegang HP" / "tanpa membawa HP" → benda TIDAK dipegang
                $start = $m[0][$i][1];
                $before = substr($low, max(0, $start - 16), min(16, $start));
                if (preg_match('/\b(tidak|tak|bukan|tanpa|jangan)\s+$/u', $before)) {
                    continue;
                }
                $label = self::HELD[$noun][0];
                if ($label !== '') {
                    $found[$pos] = $label;
                }
            }
        }
        // "satu tangan memegang piring ..., tangan lain memegang HP" sudah tertangkap di atas.
        ksort($found);
        return array_values(array_unique($found));
    }

    private static function gestures(string $t): array
    {
        $low = mb_strtolower($t);
        $out = [];
        foreach (self::GESTURES as $k => $label) {
            // "menunjuk" ya, "menunjukkan" (memperlihatkan) bukan gerakan menunjuk
            if (preg_match('/\b' . preg_quote($k, '/') . '(?!kan)/u', $low)) {
                $out[] = $label;
            }
        }
        return array_values(array_unique($out));
    }

    /** Bagi benda ke tangan kanan/kiri. */
    private static function assign(array $held): array
    {
        $plan = ['kanan' => null, 'kiri' => null];
        $pref = [];
        foreach (self::HELD as [$label, $side]) {
            $pref[$label] = $side;
        }
        foreach (array_slice($held, 0, 2) as $obj) {
            $side = $pref[$obj] ?? 'kanan';
            if ($plan[$side] !== null) {
                $side = $side === 'kanan' ? 'kiri' : 'kanan';
            }
            $plan[$side] = $obj;
        }
        return $plan;
    }

    /** Perkiraan jumlah gerakan utama dalam teks aksi. */
    private static function steps(string $t): int
    {
        $low = mb_strtolower($t);
        $verbs = preg_match_all('/\b(me[mn]?[a-z]{3,}|ber[a-z]{3,}|ter(?:tawa|senyum))\b/u', $low, $m);
        // kata kerja keadaan/deskripsi tidak dihitung sebagai gerakan
        $static = ['memakai', 'menyala', 'menampilkan', 'menghadap', 'mengapung', 'menempel', 'mengepul', 'berdiri', 'bermuatan', 'bertuliskan', 'berwarna', 'bergambar', 'berkarat', 'beratap', 'bercat', 'berteras', 'berawan', 'bersemangat', 'berisi', 'berkenop', 'memantulkan', 'menyoroti', 'memperlihatkan', 'tersenyum', 'tertawa', 'berbicara', 'bicara', 'menutup', 'menyapa', 'bermunculan', 'beriak', 'bergoyang', 'melaju', 'menarik', 'melintas', 'mengalir', 'menyinari'];
        $n = 0;
        foreach ($m[1] as $v) {
            if (!in_array($v, $static, true)) {
                $n++;
            }
        }
        return $n;
    }
}
