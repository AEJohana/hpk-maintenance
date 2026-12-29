<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\Branch;
use App\Models\Department;
use App\Models\PmExcelTemplate;
use App\Models\PmForm;
use App\Models\User;
use App\Models\UserModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class PmExcelTemplateTest extends TestCase
{
    use RefreshDatabase;

    private User $templateAdmin;

    private PmForm $form;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $branchId = Branch::first()->id;
        $dept = Department::create(['name' => 'Maintenance', 'branch_id' => $branchId]);
        $this->templateAdmin = User::create([
            'name' => 'Admin Template',
            'username' => 'tpl_admin',
            'email' => 'tpl_admin@example.test',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'role' => 'maintenance',
            'active' => true,
            'role_id' => AccessRole::where('type', 'maintenance')->first()->id,
            'branch_id' => $branchId,
            'department_id' => $dept->id,
        ]);
        DB::table((new UserModule)->getTable())->insert(['user_id' => $this->templateAdmin->id, 'module' => 'pm_templates']);

        $this->form = PmForm::create([
            'branch_id' => $branchId,
            'code' => 'PM-COMP',
            'name' => 'Maintenance - Kompresor Screw',
            'supported_periods' => ['1_bulan', '3_bulan'],
            'schema' => [
                ['label' => 'Tekanan Udara', 'excel_tag' => 'Tekanan Udara', 'type' => 'number', 'unit' => 'bar', 'required' => true],
                ['label' => 'Kondisi V-Belt', 'excel_tag' => 'Kondisi V-Belt', 'type' => 'condition', 'required' => true],
            ],
            'active' => true,
        ]);
    }

    private function createTempXlsxUpload(array $cells, string $filename = 'template.xlsx'): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        foreach ($cells as $coord => $val) {
            $sheet->setCellValue($coord, $val);
        }

        $tmp = tempnam(sys_get_temp_dir(), 'pmtpl_').'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($tmp);

        return new UploadedFile(
            $tmp,
            $filename,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_upload_validates_tags_and_auto_versions_templates(): void
    {
        $uploadV1 = $this->createTempXlsxUpload([
            'A1' => 'Mesin: [nama_mesin]',
            'B1' => '[no_mesin]',
            'B2' => '[Tekanan Udara]',
            'B3' => '[Kondisi V-Belt]',
            'B4' => '[Diperiksa Oleh]',
            'B5' => '[tag_typo_tidak_ada]',
        ], 'kompresor_1b_v1.xlsx');

        $this->actingAs($this->templateAdmin)
            ->post(route('pm.templates.store'), [
                'pm_form_id' => $this->form->id,
                'period' => '1_bulan',
                'brand_filter' => 'WS 37',
                'name' => 'Lembar / 1 Bulan / Kompresor Screw / WS 37',
                'document_code' => 'MTC-Fo-020 Rev.01',
                'template_file' => $uploadV1,
            ])
            ->assertRedirect();

        $v1 = PmExcelTemplate::firstOrFail();
        $this->assertSame(1, $v1->version);
        $this->assertTrue($v1->active);
        $this->assertSame(['tag_typo_tidak_ada'], $v1->tag_validation['unmatched']);
        $this->assertCount(2, $v1->tag_validation['matched_fields']);
        $this->assertContains('nama_mesin', $v1->tag_validation['system_tags']);
        $this->assertContains('Diperiksa Oleh', $v1->tag_validation['system_tags']);

        // Upload revisi v2 dengan kombinasi (form, periode, brand_filter) sama -> otomatis nonaktifkan v1
        $uploadV2 = $this->createTempXlsxUpload([
            'A1' => '[nama_mesin]',
            'B2' => '[Tekanan Udara]',
            'B3' => '[Kondisi V-Belt]',
            'B4' => '[ttd_pemeriksa]',
        ], 'kompresor_1b_v2.xlsx');

        $this->actingAs($this->templateAdmin)
            ->post(route('pm.templates.store'), [
                'pm_form_id' => $this->form->id,
                'period' => '1_bulan',
                'brand_filter' => 'WS 37',
                'name' => 'Lembar / 1 Bulan / Kompresor Screw / WS 37',
                'document_code' => 'MTC-Fo-020 Rev.02',
                'template_file' => $uploadV2,
            ])
            ->assertRedirect();

        $v1->refresh();
        $v2 = PmExcelTemplate::where('version', 2)->firstOrFail();

        $this->assertFalse($v1->active);
        $this->assertTrue($v2->active);
        $this->assertSame([], $v2->tag_validation['unmatched']);

        // Unduh berkas asli v2 berhasil
        $this->actingAs($this->templateAdmin)
            ->get(route('pm.templates.download', $v2))
            ->assertOk();
    }
}
