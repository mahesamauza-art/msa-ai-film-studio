<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Audit;
use App\Core\Database;
use App\Core\Flash;
use App\Core\Http;
use App\Core\Storage;
use App\Core\View;
use App\Models\Project;
use App\Models\Scene;
use App\Services\AiProduction;
use App\Services\MotionCheck;
use App\Services\AIport;
use App\Services\AIportException;
use App\Services\Gemini;
use App\Services\GeminiException;

/** Produksi otomatis via AIport: estimasi → persetujuan Owner → kirim → pantau → pasang hasil. */
final class AiController
{
    public function budget(string $uuid): void
    {
        $p = $this->project($uuid);
        $idr = (int) preg_replace('/\D/', '', Http::input('budget'));
        AiProduction::setBudget((int) $p['id'], min($idr, 100000000));
        Audit::log('ai_budget_set', 'project', (int) $p['id'], ['budget_idr' => $idr]);
        Flash::set('success', 'Batas anggaran AI proyek: Rp ' . number_format($idr, 0, ',', '.'));
        Http::back("/projects/$uuid/storyboard");
    }

    /** Pengaturan konsistensi: master ruangan + tokoh/properti yang selalu ada. */
    public function consistency(string $uuid): void
    {
        $p = $this->project($uuid);
        $pid = (int) $p['id'];
        $master = (int) Http::input('master_scene');
        if ($master && !Database::value('SELECT COUNT(*) FROM scenes WHERE id = ? AND project_id = ? AND image_id IS NOT NULL', [$master, $pid])) {
            $master = 0;
        }
        AiProduction::setMasterScene($pid, $master);
        $ids = array_map('intval', array_keys((array) ($_POST['always'] ?? [])));
        $notes = (array) ($_POST['note'] ?? []);
        $pa = \App\Models\Asset::forProject($pid);
        $allowed = array_column(array_merge($pa['character'], $pa['prop']), 'type', 'id');
        $map = [];
        foreach ($ids as $id) {
            if (isset($allowed[$id]) && $allowed[$id] !== 'location') {
                $map[$id] = mb_substr(trim((string) ($notes[$id] ?? '')), 0, 200);
            }
        }
        AiProduction::setAlwaysMap($pid, $map);
        Audit::log('settings_updated', 'project', $pid, ['master_scene' => $master, 'always' => array_keys($map)]);
        Flash::set('success', 'Konsistensi disimpan' . ($master ? ': gambar adegan master dipakai sebagai contoh ruangan untuk semua adegan lain.' : '.') . ' Prompt adegan Draft disusun ulang otomatis.');
        Http::back("/projects/$uuid/storyboard");
    }

    /** Mode "hanya karakter": latar/interior & properti tidak dikirim ke AI. */
    public function mode(string $uuid): void
    {
        $p = $this->project($uuid);
        $on = Http::input('chars_only') === '1';
        AiProduction::setCharsOnly((int) $p['id'], $on);
        Audit::log('settings_updated', 'project', (int) $p['id'], ['ai_chars_only' => $on]);
        Flash::set('success', $on
            ? 'Mode "Hanya karakter" aktif: AI hanya menerima CUCUNG & MIKWO; interior/lokasi & properti tidak dikirim. Latar mengikuti judul adegan.'
            : 'Mode lengkap aktif: lokasi & properti terkunci ikut dikirim ke AI.');
        Http::back("/projects/$uuid/storyboard");
    }

    /** Halaman estimasi biaya — belum ada biaya yang dikeluarkan. */
    public function confirm(string $uuid): void
    {
        $p = $this->project($uuid);
        $kind = Http::input('kind') === 'video' ? 'video' : 'image';
        $provider = $this->provider($kind);
        $sceneParam = Http::input('scene');
        $regen = Http::input('regen') === '1';
        [$items, $skipped] = $this->plan($p, $kind, $sceneParam, $regen, $provider);
        $total = array_sum(array_column($items, 'estimate'));
        $balance = null;
        $balanceError = null;
        if ($provider === 'aiport' && AIport::configured()) {
            try {
                $balance = AIport::balance()['balance'];
            } catch (AIportException $e) {
                $balanceError = $e->getMessage();
            }
        }
        $budget = AiProduction::budget((int) $p['id']);
        $spent = AiProduction::spent((int) $p['id']);
        $checks = $this->motionChecks($items, $kind);
        View::render('ai/confirm', [
            'checks' => $checks,
            'title' => 'Konfirmasi biaya AI',
            'p' => $p, 'kind' => $kind, 'sceneParam' => $sceneParam, 'regen' => $regen,
            'items' => $items, 'skipped' => $skipped, 'total' => $total,
            'budget' => $budget, 'spent' => $spent, 'balance' => $balance, 'balanceError' => $balanceError,
            'provider' => $provider,
            'configured' => $provider === 'gemini' ? Gemini::configured() : AIport::configured(),
            'modelLabel' => $provider === 'gemini' ? Gemini::VIDEO_MODELS[Gemini::videoModel()][0] : ($kind === 'video' ? AIport::VIDEO_MODELS[AIport::videoModel()][0] : AIport::IMAGE_MODELS[AIport::imageModel()][0]),
            'resolution' => $provider === 'gemini' ? Gemini::videoResolution() : ($kind === 'video' ? AIport::videoResolution() : AIport::imageResolution()),
        ]);
    }

    /** Owner menyetujui biaya → kirim job ke AIport. */
    public function run(string $uuid): void
    {
        $p = $this->project($uuid);
        $kind = Http::input('kind') === 'video' ? 'video' : 'image';
        $provider = $this->provider($kind);
        $sceneParam = Http::input('scene');
        $regen = Http::input('regen') === '1';
        $back = '/projects/' . $uuid . '/ai/confirm?' . http_build_query(['kind' => $kind, 'provider' => $provider, 'scene' => $sceneParam, 'regen' => $regen ? '1' : '']);
        if (empty($_POST['agree'])) {
            Flash::set('error', 'Centang persetujuan biaya terlebih dahulu.');
            Http::redirect($back);
        }
        [$items] = $this->plan($p, $kind, $sceneParam, $regen, $provider);
        $total = array_sum(array_column($items, 'estimate'));
        // Cek Anatomi & Gerakan: bila ada peringatan, Owner wajib menyatakan sudah memeriksanya
        $warned = array_filter($this->motionChecks($items, $kind), fn($c) => !$c['ok']);
        if ($warned && empty($_POST['anatomy_ok'])) {
            Flash::set('error', 'Ada peringatan Cek Anatomi & Gerakan. Perbaiki adegannya, atau centang "Saya sudah memeriksa" bila tetap ingin lanjut.');
            Http::redirect($back);
        }
        if ($warned) {
            Audit::log('ai_anatomy_override', 'project', (int) $p['id'], ['scenes' => array_keys($warned), 'kind' => $kind]);
        }
        if (!$items) {
            Flash::set('error', 'Tidak ada adegan yang bisa diproses.');
            Http::redirect($back);
        }
        if ($total !== (int) Http::input('expected_total')) {
            Flash::set('error', 'Perkiraan biaya berubah sejak halaman dibuka. Periksa lagi lalu setujui.');
            Http::redirect($back);
        }
        $budget = AiProduction::budget((int) $p['id']);
        $spent = AiProduction::spent((int) $p['id']);
        // Sekali klik: Owner menyetujui biaya + kenaikan batas yang tertulis di halaman persetujuan
        $raise = (int) Http::input('raise_budget');
        if ($raise > 0 && ($budget <= 0 || $spent + $total > $budget) && $raise === AiProduction::budgetNeeded($spent, $total)) {
            AiProduction::setBudget((int) $p['id'], min($raise, 100000000));
            Audit::log('ai_budget_set', 'project', (int) $p['id'], ['budget_idr' => $raise, 'via' => 'confirm']);
            $budget = $raise;
        }
        if ($budget <= 0) {
            Flash::set('error', 'Atur batas anggaran AI proyek ini terlebih dahulu.');
            Http::redirect($back);
        }
        if ($spent + $total > $budget) {
            Flash::set('error', 'Melebihi batas anggaran: terpakai Rp ' . number_format($spent, 0, ',', '.') . ' + perkiraan Rp ' . number_format($total, 0, ',', '.') . ' > batas Rp ' . number_format($budget, 0, ',', '.') . '.');
            Http::redirect($back);
        }
        if ($provider === 'aiport') {
            try {
                $bal = AIport::balance()['balance'];
                if ($bal < $total) {
                    Flash::set('error', 'Saldo AIport (Rp ' . number_format($bal, 0, ',', '.') . ') tidak cukup. Isi saldo di aiport.id.');
                    Http::redirect($back);
                }
            } catch (AIportException $e) {
                Flash::set('error', $e->getMessage());
                Http::redirect($back);
            }
        }
        @set_time_limit(600);
        $ok = 0;
        $errors = [];
        foreach ($items as $i => $it) {
            try {
                if ($provider === 'gemini') {
                    AiProduction::submitGeminiVideo($p, $it['scene'], $it['estimate']);
                } elseif ($kind === 'video') {
                    AiProduction::submitVideo($p, $it['scene'], $it['estimate']);
                } else {
                    AiProduction::submitImage($p, $it['scene'], $it['estimate']);
                }
                $ok++;
            } catch (AIportException | GeminiException $e) {
                $errors[] = 'Adegan ' . (int) $it['scene']['scene_number'] . ': ' . $e->getMessage();
            }
        }
        if ($ok) {
            Flash::set('success', "$ok permintaan " . ($kind === 'video' ? 'video' : 'gambar') . ' dikirim ke ' . ($provider === 'gemini' ? 'Gemini (Veo)' : 'AIport') . '. Hasil masuk otomatis ke adegan dalam beberapa menit — halaman adegan menampilkan progresnya.');
        }
        foreach (array_slice($errors, 0, 5) as $e) {
            Flash::set('error', $e);
        }
        Http::redirect(count($items) === 1 ? '/projects/' . $uuid . '/scenes/' . $items[0]['scene']['id'] . '#ai' : '/projects/' . $uuid . '/storyboard');
    }

    /** Antrekan gambar Gemini untuk semua adegan yang bisa disunting & belum punya gambar. */
    public function geminiBatch(string $uuid): void
    {
        $p = $this->project($uuid);
        if (\App\Services\Gemini::imageModel() === '') {
            Flash::set('error', 'Pilih dulu "Model gambar" Gemini di API Connections.');
            Http::redirect("/projects/$uuid/storyboard");
        }
        $regen = Http::input('regen') === '1';
        $n = 0;
        foreach (Scene::forProject((int) $p['id']) as $s) {
            $busy = (bool) Database::value("SELECT COUNT(*) FROM ai_jobs WHERE scene_id = ? AND kind = 'image' AND status IN ('pending','processing','done')", [$s['id']]);
            if ($busy || !Scene::editable($s) || ($s['image_id'] && !$regen)) {
                continue;
            }
            AiProduction::queueGemini($p, $s);
            $n++;
        }
        Flash::set($n ? 'success' : 'error', $n
            ? "$n adegan masuk antrean Gemini. Gambar dibuat satu per satu (±30 dtk per adegan) dan muncul sendiri di Storyboard."
            : 'Tidak ada adegan yang perlu dibuat (semua sudah punya gambar, terkunci, atau sedang diproses).');
        Http::redirect("/projects/$uuid/storyboard");
    }

    /** Status job (JSON) untuk polling halaman adegan. */
    /** Pasang ulang hasil yang sudah dibayar tetapi belum terpasang. Tidak ada biaya baru. */
    public function reimport(string $uuid, string $id): void
    {
        $p = $this->project($uuid);
        $job = Database::one('SELECT * FROM ai_jobs WHERE id = ? AND project_id = ?', [(int) $id, $p['id']]);
        if (!$job) {
            Flash::set('error', 'Job tidak ditemukan.');
            Http::redirect('/projects/' . $uuid);
            return;
        }
        try {
            AiProduction::reimport($job);
            Audit::log('ai_reimport', 'project', (int) $p['id'], ['job' => (int) $job['id']]);
            Flash::set('success', 'Hasil berhasil dipasang ulang. Tidak ada biaya baru.');
        } catch (\Throwable $e) {
            Database::update('ai_jobs', ['error' => mb_substr('Gagal pasang ulang: ' . $e->getMessage(), 0, 480)], 'id = ?', [(int) $job['id']]);
            Flash::set('error', 'Belum berhasil dipasang: ' . $e->getMessage());
        }
        $sceneId = (int) ($job['scene_id'] ?? 0);
        Http::redirect($sceneId ? '/projects/' . $uuid . '/scenes/' . $sceneId . '#ai' : '/projects/' . $uuid);
    }

    public function job(string $uuid, string $id): void
    {
        $p = $this->project($uuid);
        $job = Database::one('SELECT * FROM ai_jobs WHERE id = ? AND project_id = ?', [(int) $id, $p['id']]);
        header('Content-Type: application/json');
        if (!$job) {
            http_response_code(404);
            echo json_encode(['error' => 'not_found']);
            return;
        }
        session_write_close();
        $job = AiProduction::refresh($job);
        echo json_encode([
            'status' => $job['status'],
            'done' => in_array($job['status'], ['imported', 'failed'], true),
            'error' => $job['error'],
            'credits_used' => $job['credits_used'],
        ]);
    }

    /** Status job tanpa proyek (mis. kartun aset). */
    public function jobAny(string $id): void
    {
        $job = Database::one('SELECT * FROM ai_jobs WHERE id = ?', [(int) $id]);
        header('Content-Type: application/json');
        if (!$job) {
            http_response_code(404);
            echo json_encode(['error' => 'not_found', 'done' => true, 'status' => 'failed']);
            return;
        }
        session_write_close();
        $job = AiProduction::refresh($job);
        echo json_encode(['status' => $job['status'], 'done' => in_array($job['status'], ['imported', 'failed'], true), 'error' => $job['error']]);
    }

    public function video(string $id): void
    {
        $s = Database::one('SELECT s.video_path, p.uuid FROM scenes s JOIN projects p ON p.id = s.project_id WHERE s.id = ?', [(int) $id]);
        $path = ($s && $s['video_path']) ? Storage::resolve($s['uuid'], $s['video_path']) : null;
        if (!$path) {
            http_response_code(404);
            exit;
        }
        Storage::stream($path, (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'video/mp4');
    }

    // ------------------------------------------------------------------

    /** @return array{0:array,1:array} [item yang akan diproses, yang dilewati + alasan] */
    /** Cek Anatomi & Gerakan per adegan yang akan diproses: [scene_number => hasil]. */
    private function motionChecks(array $items, string $kind): array
    {
        $out = [];
        foreach ($items as $it) {
            $s = $it['scene'];
            $c = MotionCheck::check($s, AiProduction::aiAssets($s), $kind) + ['id' => (int) $s['id']];
            if ($kind === 'video') {
                // Video mengikuti gambar: gambar yang belum diperiksa / bermasalah ikut diperingatkan
                $extra = \App\Services\ImageReview::videoWarnings($s);
                if ($extra) {
                    $c['warnings'] = array_merge($extra, $c['warnings']);
                    $c['ok'] = false;
                }
            }
            $out[(int) $s['scene_number']] = $c;
        }
        return $out;
    }

    private function provider(string $kind): string
    {
        return $kind === 'video' && Http::input('provider') === 'gemini' ? 'gemini' : 'aiport';
    }

    private function plan(array $p, string $kind, string $sceneParam, bool $regen, string $provider = 'aiport'): array
    {
        $scenes = Scene::forProject((int) $p['id']);
        if ($sceneParam !== 'all') {
            // Satu id atau beberapa id dipisah koma (mis. scene=29,30,46)
            $want = array_map('intval', array_filter(explode(',', $sceneParam), 'strlen'));
            $scenes = array_values(array_filter($scenes, fn($s) => in_array((int) $s['id'], $want, true)));
        }
        $items = $skipped = [];
        foreach ($scenes as $s) {
            $n = (int) $s['scene_number'];
            $pending = (bool) Database::value("SELECT COUNT(*) FROM ai_jobs WHERE scene_id = ? AND kind = ? AND status IN ('pending','processing','done')", [$s['id'], $kind]);
            if ($pending) {
                $skipped[] = [$n, 'masih diproses AIport'];
                continue;
            }
            if ($kind === 'image') {
                if (!Scene::editable($s)) {
                    $skipped[] = [$n, 'adegan sudah disetujui/terkunci'];
                    continue;
                }
                if ($regen && $sceneParam === 'all' && (int) $s['id'] === AiProduction::masterSceneId((int) $p['id'])) {
                    $skipped[] = [$n, 'adegan master latar (tidak ikut dibuat ulang)'];
                    continue;
                }
                if ($s['image_id'] && !$regen) {
                    $skipped[] = [$n, 'sudah punya gambar (centang "buat ulang" bila ingin)'];
                    continue;
                }
                $items[] = ['scene' => $s, 'estimate' => AIport::imagePrice(), 'detail' => '1 gambar ' . AIport::imageResolution()];
            } else {
                if (!in_array($s['status'], ['approved', 'completed'], true)) {
                    $skipped[] = [$n, 'setujui adegan dulu (status: ' . Scene::STATUSES[$s['status']][0] . ')'];
                    continue;
                }
                if (!$s['image_id']) {
                    $skipped[] = [$n, 'belum ada gambar adegan'];
                    continue;
                }
                if ($s['video_path'] && !$regen) {
                    $skipped[] = [$n, 'sudah punya video (centang "buat ulang" bila ingin)'];
                    continue;
                }
                if ($provider === 'gemini') {
                    $sec = Gemini::videoSeconds((int) $s['duration_sec']);
                    $usd = Gemini::VIDEO_MODELS[Gemini::videoModel()][1][Gemini::videoResolution()];
                    $items[] = ['scene' => $s, 'estimate' => Gemini::videoPriceIdr($sec), 'detail' => $sec . ' dtk × $' . $usd . ' × kurs Rp ' . number_format(Gemini::usdRate(), 0, ',', '.') . ' (' . Gemini::videoResolution() . ')'];
                } else {
                    $sec = AIport::videoSeconds((int) $s['duration_sec']);
                    $items[] = ['scene' => $s, 'estimate' => AIport::videoPrice($sec), 'detail' => $sec . ' dtk × Rp ' . number_format(AIport::videoPrice(1), 0, ',', '.') . ' (' . AIport::videoResolution() . ')'];
                }
            }
        }
        return [$items, $skipped];
    }

    private function project(string $uuid): array
    {
        $p = Project::findByUuid($uuid);
        if (!$p || $p['archived_at']) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Proyek tidak ditemukan']);
            exit;
        }
        return $p;
    }
}
