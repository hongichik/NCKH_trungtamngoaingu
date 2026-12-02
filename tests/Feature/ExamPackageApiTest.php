<?php

namespace Tests\Feature;

use App\Models\ExamPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExamPackageApiTest extends TestCase
{
    use RefreshDatabase;

    private string $token = 'test-exam-token-abcdefghijklmnopqrstuvwxyz0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        config(['exampkg.token' => $this->token, 'exampkg.disk' => 'local']);
        Storage::fake('local');
    }

    private function auth(): array
    {
        return ['Authorization' => 'Bearer '.$this->token];
    }

    /** Dựng 1 gói EXAMPKG tối thiểu hợp lệ (tar ustar: header.json + manifest.json + payload.bin). */
    private function pkg(string $examId, string $startAt = '2026-12-15T07:30:00+07:00'): string
    {
        $header = json_encode(['format' => 'EXAMPKG', 'version' => 2, 'exam_id' => $examId, 'exam_start_at' => $startAt]);
        $manifest = json_encode(['chunk_size' => 65536, 'files' => []]);
        return $this->tar([
            'header.json' => $header,
            'manifest.json' => $manifest,
            'payload.bin' => random_bytes(128),
        ]);
    }

    private function tar(array $files): string
    {
        $out = '';
        foreach ($files as $name => $data) {
            $out .= $this->tarEntry($name, $data);
        }
        return $out.str_repeat("\0", 1024);
    }

    private function tarEntry(string $name, string $data): string
    {
        $h = str_pad(substr($name, 0, 100), 100, "\0");  // name
        $h .= str_pad('000644 ', 8, "\0");               // mode
        $h .= str_pad('000000 ', 8, "\0");               // uid
        $h .= str_pad('000000 ', 8, "\0");               // gid
        $h .= sprintf('%011o', strlen($data))."\0";      // size (12)
        $h .= sprintf('%011o', 0)."\0";                  // mtime (12)
        $h .= '        ';                                // chksum placeholder (8)
        $h .= '0';                                       // typeflag
        $h .= str_repeat("\0", 100);                     // linkname
        $h .= "ustar\0";                                 // magic
        $h .= '00';                                      // version
        $h .= str_repeat("\0", 32);                      // uname
        $h .= str_repeat("\0", 32);                      // gname
        $h .= str_repeat("\0", 8);                       // devmajor
        $h .= str_repeat("\0", 8);                       // devminor
        $h .= str_repeat("\0", 155);                     // prefix
        $h .= str_repeat("\0", 12);                      // pad -> 512

        $sum = 0;
        for ($i = 0; $i < 512; $i++) {
            $sum += ord($h[$i]);
        }
        $h = substr_replace($h, sprintf('%06o', $sum)."\0 ", 148, 8);

        $pad = (512 - (strlen($data) % 512)) % 512;
        return $h.$data.str_repeat("\0", $pad);
    }

    public function test_requires_token(): void
    {
        $this->getJson('/api/exams')->assertUnauthorized();
        $this->get('/api/exams')->assertStatus(401);
    }

    public function test_upload_list_download_roundtrip(): void
    {
        $bytes = $this->pkg('THI-2026-TIN');
        $sha = hash('sha256', $bytes);

        // Upload (hội đồng).
        $resp = $this->call('POST', '/api/council/exams/THI-2026-TIN/packages', [], [], [], $this->serverAuth(), $bytes);
        $resp->assertOk()->assertJson(['ok' => true, 'version' => 1, 'sha256' => $sha]);

        $this->assertDatabaseHas('exam_packages', ['exam_id' => 'THI-2026-TIN', 'version' => 1, 'status' => 'active']);

        // List (máy chủ thi).
        $this->getJson('/api/exams', $this->auth())->assertOk()
            ->assertJsonFragment(['exam_id' => 'THI-2026-TIN', 'version' => 1]);

        // Download trả đúng byte + header version/sha.
        $dl = $this->call('GET', '/api/exams/THI-2026-TIN/package', [], [], [], $this->serverAuth());
        $dl->assertOk();
        $this->assertSame($sha, $dl->headers->get('X-Exam-Sha256'));
        $this->assertSame($bytes, $dl->getContent());
    }

    public function test_second_upload_supersedes_first(): void
    {
        $this->call('POST', '/api/council/exams/THI-A/packages', [], [], [], $this->serverAuth(), $this->pkg('THI-A'));
        $this->call('POST', '/api/council/exams/THI-A/packages', [], [], [], $this->serverAuth(), $this->pkg('THI-A'));

        $this->assertSame(1, ExamPackage::where('exam_id', 'THI-A')->where('status', 'active')->count());
        $this->assertSame(2, (int) ExamPackage::where('exam_id', 'THI-A')->max('version'));
        $this->assertDatabaseHas('exam_packages', ['exam_id' => 'THI-A', 'version' => 1, 'status' => 'superseded']);
    }

    public function test_rejects_non_exampkg(): void
    {
        $this->call('POST', '/api/council/exams/THI-X/packages', [], [], [], $this->serverAuth(), 'khong phai tar')
            ->assertStatus(422);
        $this->assertDatabaseCount('exam_packages', 0);
    }

    public function test_download_missing_is_404(): void
    {
        $this->call('GET', '/api/exams/KHONG-CO/package', [], [], [], $this->serverAuth())->assertStatus(404);
    }

    private function serverAuth(): array
    {
        return ['HTTP_AUTHORIZATION' => 'Bearer '.$this->token, 'CONTENT_TYPE' => 'application/octet-stream'];
    }
}
