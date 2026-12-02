<?php
declare(strict_types=1);

namespace App\Services;

use App\Models\Asset;

/** Bantuan AI untuk perpustakaan aset. Tidak pernah dipakai pada aset yang terkunci. */
final class AssetAI
{
    private const SYSTEM = <<<TXT
Anda adalah desainer produksi film (production designer & character designer) untuk MSA AI FILM STUDIO.
Tugas Anda membuat deskripsi visual TETAP yang bisa dipakai berulang kali di prompt AI gambar/video
agar tokoh, lokasi, dan properti terlihat sama di setiap adegan. Tulis dalam Bahasa Indonesia,
konkret, visual (warna, bentuk, bahan, posisi), tanpa kalimat puitis. Jangan meniru tokoh terkenal atau merek.
TXT;

    private static function fieldSchema(string $type): array
    {
        $props = ['name' => ['type' => 'STRING'], 'summary' => ['type' => 'STRING']];
        foreach (Asset::TYPES[$type]['fields'] as $k => $_) {
            $props[$k] = ['type' => 'STRING'];
        }
        return ['type' => 'OBJECT', 'properties' => $props, 'required' => ['name', 'summary']];
    }

    private static function fieldGuide(string $type): string
    {
        $lines = [];
        foreach (Asset::TYPES[$type]['fields'] as $k => [$label, $hint]) {
            $lines[] = "- $k: $label ($hint)";
        }
        return implode("\n", $lines);
    }

    /** Ekstrak tokoh, lokasi, dan properti penting dari outline yang disetujui. */
    public static function importFromOutline(array $project, string $outline): array
    {
        $schema = [
            'type' => 'OBJECT',
            'properties' => [
                'characters' => ['type' => 'ARRAY', 'items' => self::fieldSchema('character')],
                'locations' => ['type' => 'ARRAY', 'items' => self::fieldSchema('location')],
                'props' => ['type' => 'ARRAY', 'items' => self::fieldSchema('prop')],
            ],
            'required' => ['characters', 'locations', 'props'],
        ];
        $prompt = "Dari OUTLINE film berikut, buat daftar aset produksi dengan deskripsi visual tetap.\n"
            . "- characters: semua tokoh yang tampil.\n- locations: semua lokasi.\n"
            . "- props: benda penting yang muncul berulang atau penting untuk cerita (maksimal 10).\n"
            . "Gunakan nama persis seperti di outline. Ambil detail dari outline; bila outline tidak menyebut, "
            . "isi dengan pilihan yang wajar dan konsisten dengan gaya visual proyek. 'summary' = 1 kalimat ringkas.\n\n"
            . "FIELD KARAKTER:\n" . self::fieldGuide('character') . "\n\nFIELD LOKASI:\n" . self::fieldGuide('location')
            . "\n\nFIELD PROPERTI:\n" . self::fieldGuide('prop') . "\n\n"
            . "GAYA VISUAL PROYEK: " . ($project['visual_style'] ?: '-') . "\n\nOUTLINE:\n" . $outline;
        return Gemini::generateJson(self::SYSTEM, $prompt, [
            'schema' => $schema, 'temperature' => 0.4, 'max_tokens' => 8192,
            'project_id' => (int) $project['id'], 'purpose' => 'asset_import',
        ]);
    }

    /** Baca foto referensi → isi field deskripsi aset. */
    public static function describeImage(array $asset, string $path, string $mime): array
    {
        $type = $asset['type'];
        $label = mb_strtolower(Asset::TYPES[$type]['label']);
        $prompt = "Foto terlampir adalah referensi $label bernama \"{$asset['name']}\". "
            . "Tuliskan deskripsi visual tetap berdasarkan APA YANG TERLIHAT di foto, cukup detail agar AI gambar/video "
            . "bisa menggambar ulang $label yang sama persis. Jangan menebak hal yang tidak terlihat; kosongkan field itu.\n\n"
            . "FIELD:\n" . self::fieldGuide($type) . "\n- summary: 1 kalimat ringkas\n- name: tetap \"{$asset['name']}\"";
        return Gemini::generateJson(self::SYSTEM, $prompt, [
            'schema' => self::fieldSchema($type), 'temperature' => 0.2, 'max_tokens' => 4096,
            'images' => [[$mime, $path]], 'purpose' => 'asset_describe',
        ]);
    }
}
