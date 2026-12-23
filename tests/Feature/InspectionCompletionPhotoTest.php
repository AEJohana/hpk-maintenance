<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\UserModule;
use App\Services\InspectionPhotoService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InspectionCompletionPhotoTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Department $dept;

    private Department $otherDept;

    private Location $line;

    private Machine $machine;

    private User $operator;

    private User $otherOperator;

    private User $verifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $this->dept = Department::create(['name' => 'Produksi', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->otherDept = Department::create(['name' => 'QC', 'branch_id' => $this->branch->id, 'active' => true]);
        $this->line = Location::create(['name' => 'Line 1 Body 4', 'area' => 'Pabrik', 'branch_id' => $this->branch->id, 'active' => true]);

        $checklist = Checklist::create([
            'branch_id' => $this->branch->id,
            'name' => 'PRD Maintenance - GMAW',
            'items' => [['key' => 'nozzle', 'title' => 'Nozzle', 'standard' => 'Tanpa kerak', 'type' => 'condition']],
            'active' => true,
        ]);

        $this->machine = Machine::create([
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->line->id,
            'code' => 'GMAW-003',
            'name' => 'GMAW',
            'form_name' => $checklist->name,
            'qr_value' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW',
            'active' => true,
        ]);

        MaintenanceSchedule::create([
            'machine_id' => $this->machine->id,
            'checklist_id' => $checklist->id,
            'period' => 'daily',
            'starts_on' => '2026-01-01',
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'active' => true,
        ]);

        $this->operator = User::create([
            'name' => 'Ali Rachman Hakim',
            'username' => 'ali.photo',
            'email' => 'ali.photo@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->line->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->operator->id, 'module' => 'daily']);

        $this->otherOperator = User::create([
            'name' => 'Operator QC',
            'username' => 'qc.photo',
            'email' => 'qc.photo@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'department_id' => $this->otherDept->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->otherOperator->id, 'module' => 'daily']);

        $this->verifier = User::create([
            'name' => 'Verifikator MTC',
            'username' => 'verif.photo',
            'email' => 'verif.photo@test.example',
            'password' => Hash::make('password1234'),
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);
        UserModule::create(['user_id' => $this->verifier->id, 'module' => 'verification']);
    }

    private function makeSolidWhiteUpload(string $filename = 'photo.jpg', int $w = 640, int $h = 480): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($img, 255, 255, 255);
        imagefilledrectangle($img, 0, 0, $w, $h, $white);
        $tmp = tempnam(sys_get_temp_dir(), 'hpkimg');
        imagejpeg($img, $tmp, 95);
        imagedestroy($img);

        return new UploadedFile($tmp, $filename, 'image/jpeg', null, true);
    }

    public function test_completion_photo_is_optional_for_draft_but_required_for_submit(): void
    {
        Storage::fake('local');

        $this->actingAs($this->operator)
            ->post(route('daily.scan'), ['lookup' => 'qr', 'code' => $this->machine->qr_value])
            ->assertRedirect();

        $inspection = Inspection::firstOrFail();

        // Draft can be saved without completion_photo
        $this->post(route('inspections.save', $inspection), [
            'action' => 'draft',
            'answers' => [['value' => 'OK', 'note' => '']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('draft', $inspection->fresh()->status);

        // Submit without completion_photo must fail with validation error
        $this->post(route('inspections.save', $inspection), [
            'action' => 'submit',
            'answers' => [['value' => 'OK', 'note' => '']],
        ])->assertSessionHasErrors('completion_photo');

        $this->assertSame('draft', $inspection->fresh()->status);
    }

    public function test_completion_and_item_photos_receive_timestamp_watermark_and_private_access_control(): void
    {
        Storage::fake('local');
        Carbon::setTestNow(Carbon::create(2026, 12, 22, 9, 30, 15, 'Asia/Jakarta'));

        try {
            $this->actingAs($this->operator)
                ->post(route('daily.scan'), ['lookup' => 'qr', 'code' => $this->machine->qr_value])
                ->assertRedirect();

            $inspection = Inspection::firstOrFail();

            // Verify watermark metadata lines content
            $lines = app(InspectionPhotoService::class)->buildWatermarkLines($inspection, $this->operator, now());
            $this->assertStringContainsString('22/12/2026 09:30:15 WIB', $lines[0]);
            $this->assertStringContainsString('GMAW-003', $lines[1]);
            $this->assertStringContainsString('Line 1 Body 4', $lines[2]);
            $this->assertStringContainsString('Ali Rachman Hakim', $lines[2]);

            // Submit with both item photo and completion proof photo
            $this->post(route('inspections.save', $inspection), [
                'action' => 'submit',
                'answers' => [['value' => 'OK', 'note' => '']],
                'photos' => [0 => $this->makeSolidWhiteUpload('item0.jpg')],
                'completion_photo' => $this->makeSolidWhiteUpload('bukti-selesai.jpg'),
            ])->assertSessionHasNoErrors()->assertRedirect();

            $inspection->refresh();
            $this->assertSame('pending', $inspection->status);
            $this->assertNotNull($inspection->completion_photo_path);
            $this->assertNotNull($inspection->completion_photo_taken_at);
            Storage::disk('local')->assertExists($inspection->completion_photo_path);
            Storage::disk('local')->assertExists($inspection->photos[0]);

            // Verify pixels on BOTH saved photos actually contain dark watermark bar at the bottom
            foreach ([$inspection->completion_photo_path, $inspection->photos[0]] as $savedPath) {
                $raw = Storage::disk('local')->get($savedPath);
                $gd = imagecreatefromstring($raw);
                $this->assertNotFalse($gd);
                $w = imagesx($gd);
                $h = imagesy($gd);

                // Top-left pixel stays near white (original canvas)
                $topRgb = imagecolorat($gd, 10, 10);
                $topR = ($topRgb >> 16) & 0xFF;
                $this->assertGreaterThan(240, $topR);

                // Bottom-right corner pixel is darkened by navy watermark backdrop (< 120 luminance)
                $botRgb = imagecolorat($gd, $w - 5, $h - 5);
                $botR = ($botRgb >> 16) & 0xFF;
                $botG = ($botRgb >> 8) & 0xFF;
                $botB = $botRgb & 0xFF;
                $this->assertLessThan(120, ($botR + $botG + $botB) / 3);
                imagedestroy($gd);
            }

            // Authorized operator & verifier can view completion photo; other dept cannot
            $this->actingAs($this->operator)
                ->get(route('inspections.completion-photo', $inspection))
                ->assertOk()
                ->assertHeader('X-Content-Type-Options', 'nosniff');

            $this->actingAs($this->verifier)
                ->get(route('inspections.completion-photo', $inspection))
                ->assertOk();

            $this->actingAs($this->verifier)
                ->get(route('inspections.show', $inspection))
                ->assertOk()
                ->assertSee('Foto Bukti Selesai Pemeriksaan')
                ->assertSee('Timestamp Watermark')
                ->assertDontSee('—');

            $this->actingAs($this->otherOperator)
                ->get(route('inspections.completion-photo', $inspection))
                ->assertForbidden();
        } finally {
            Carbon::setTestNow();
        }
    }
}
