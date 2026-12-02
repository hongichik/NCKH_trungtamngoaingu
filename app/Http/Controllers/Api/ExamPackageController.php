<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExamPackage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * API gói đề MÃ HOÁ (v3). Web chỉ lưu & phát blob đã mã hoá — KHÔNG giải mã, KHÔNG giữ đề rõ.
 * Đặc tả: dac-ta-ma-hoa-de-thi.md mục 5.1–5.4.
 */
class ExamPackageController extends Controller
{
    private function disk()
    {
        return Storage::disk((string) config('exampkg.disk', 'local'));
    }

    /** POST /api/council/exams/{examId}/packages — hội đồng upload gói đã mã hoá. */
    public function upload(Request $request, string $examId)
    {
        $contents = $this->readUpload($request);
        if ($contents === null) {
            return response()->json(['ok' => false, 'message' => 'Thiếu dữ liệu gói (field "package" hoặc body thô).'], 422);
        }
        $max = (int) config('exampkg.max_bytes');
        if (strlen($contents) > $max) {
            return response()->json(['ok' => false, 'message' => "Gói vượt giới hạn {$max} byte."], 413);
        }

        // 5.3: kiểm gói hợp lệ (đủ header/manifest/payload, format EXAMPKG, version hỗ trợ).
        $err = $this->validatePackage($contents, $examId);
        if ($err !== null) {
            return response()->json(['ok' => false, 'message' => $err], 422);
        }
        $header = json_decode($this->tarFile($contents, 'header.json'), true);

        $version = (int) (ExamPackage::where('exam_id', $examId)->max('version') ?? 0) + 1;
        $sha = hash('sha256', $contents);
        $path = 'exam_packages/'.$this->safe($examId).'_v'.$version.'.pkg';
        $this->disk()->put($path, $contents);

        $pkg = ExamPackage::create([
            'exam_id' => $examId,
            'version' => $version,
            'exam_start_at' => $header['exam_start_at'] ?? null,
            'size_bytes' => strlen($contents),
            'sha256' => $sha,
            'storage_path' => $path,
            'uploaded_by' => $request->attributes->get('exam_actor', 'council'),
            'status' => 'active',
        ]);
        // Bản cũ hơn cùng kỳ -> superseded.
        ExamPackage::where('exam_id', $examId)->where('id', '<>', $pkg->id)
            ->where('status', 'active')->update(['status' => 'superseded']);

        $this->audit($request, 'upload', $examId.' v'.$version);

        return response()->json(['ok' => true, 'version' => $version, 'sha256' => $sha, 'size_bytes' => strlen($contents)]);
    }

    /** GET /api/exams?site={siteId} — máy chủ thi liệt kê gói đề (bản active). */
    public function index(Request $request)
    {
        $rows = ExamPackage::where('status', 'active')
            ->orderByDesc('exam_start_at')->orderByDesc('id')
            ->get(['exam_id', 'version', 'exam_start_at', 'size_bytes', 'sha256']);

        return response()->json(['ok' => true, 'exams' => $rows]);
    }

    /** GET /api/exams/{examId}/package — máy chủ thi tải gói mới nhất (đã mã hoá). */
    public function download(Request $request, string $examId)
    {
        $pkg = ExamPackage::where('exam_id', $examId)->where('status', 'active')
            ->orderByDesc('version')->first();
        if (! $pkg || ! $this->disk()->exists($pkg->storage_path)) {
            return response()->json(['ok' => false, 'message' => 'Không có gói đề cho kỳ này.'], 404);
        }
        $this->audit($request, 'download', $examId.' v'.$pkg->version);

        return response($this->disk()->get($pkg->storage_path), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="exam_'.$this->safe($examId).'.pkg"',
            'X-Exam-Version' => (string) $pkg->version,
            'X-Exam-Sha256' => $pkg->sha256,
        ]);
    }

    // ----- tiện ích -----

    /** Đọc nội dung gói: ưu tiên file upload "package", sau đó body thô. */
    private function readUpload(Request $request): ?string
    {
        if ($request->hasFile('package')) {
            return file_get_contents($request->file('package')->getRealPath());
        }
        $raw = $request->getContent();

        return $raw !== '' ? $raw : null;
    }

    /** validatePackage: gói phải là tar có header.json(format=EXAMPKG, version<=2) + manifest.json + payload.bin. */
    private function validatePackage(string $tar, string $examId): ?string
    {
        $hb = $this->tarFile($tar, 'header.json');
        if ($hb === null) {
            return 'Gói thiếu header.json (không phải gói EXAMPKG hợp lệ).';
        }
        $h = json_decode($hb, true);
        if (! is_array($h) || ($h['format'] ?? '') !== 'EXAMPKG') {
            return 'Không phải gói EXAMPKG.';
        }
        $ver = (int) ($h['version'] ?? 0);
        if ($ver < 1 || $ver > 2) {
            return 'Phiên bản gói không hỗ trợ ('.$ver.').';
        }
        if ($this->tarFile($tar, 'manifest.json') === null) {
            return 'Gói thiếu manifest.json.';
        }
        if ($this->tarFile($tar, 'payload.bin') === null) {
            return 'Gói thiếu payload.bin.';
        }

        return null;
    }

    /** tarFile: đọc nội dung 1 entry trong tar (ustar) mà không cần thư viện ngoài. */
    private function tarFile(string $tar, string $name): ?string
    {
        $off = 0;
        $len = strlen($tar);
        while ($off + 512 <= $len) {
            $hdr = substr($tar, $off, 512);
            $off += 512;
            if (trim($hdr) === '') {
                break; // khối rỗng = hết tar
            }
            $fname = rtrim(substr($hdr, 0, 100), "\0");
            $sizeOct = trim(substr($hdr, 124, 12), "\0 ");
            $size = $sizeOct === '' ? 0 : (int) octdec($sizeOct);
            $data = substr($tar, $off, $size);
            $off += (int) (ceil($size / 512) * 512);
            if ($fname === $name) {
                return $data;
            }
        }

        return null;
    }

    private function safe(string $s): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '-', $s) ?: 'x';
    }

    private function audit(Request $request, string $action, string $target): void
    {
        DB::table('audit_logs')->insert([
            'actor' => (string) $request->attributes->get('exam_actor', 'api'),
            'action' => $action,
            'target' => $target,
            'ip' => $request->ip(),
            'created_at' => now(),
        ]);
    }
}
