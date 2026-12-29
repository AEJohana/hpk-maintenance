<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Location;
use App\Models\Machine;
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

class PmDataRoutingImportTest extends TestCase
{
    use RefreshDatabase;

    private int $branchId;

    private User $admin;

    private Machine $bandsaw98;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->branchId = Branch::first()->id;
        $dept = Department::create(['name' => 'Maintenance', 'branch_id' => $this->branchId]);
        $loc = Location::create(['name' => 'Line Cutting', 'area' => 'Gedung A', 'branch_id' => $this->branchId]);

        $this->admin = User::create([
            'name' => 'Import Admin',
            'username' => 'imp_admin',
            'email' => 'imp_admin@example.test',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'role' => 'maintenance',
            'active' => true,
            'role_id' => AccessRole::where('type', 'maintenance')->first()->id,
            'branch_id' => $this->branchId,
            'department_id' => $dept->id,
        ]);
        DB::table((new UserModule)->getTable())->insert(['user_id' => $this->admin->id, 'module' => 'pm_templates']);

        $this->bandsaw98 = Machine::create([
            'branch_id' => $this->branchId,
            'code' => 'BS98-02',
            'name' => 'Band Saw 98"',
            'qr_value' => 'Band Saw 98" / BS98-02 / Maintenance - Band Saw 98"',
            'form_name' => 'Maintenance - Band Saw 98"',
            'department_id' => $dept->id,
            'location_id' => $loc->id,
            'active' => true,
        ]);
    }

    private function buildDataRoutingUpload(): UploadedFile
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data Routing');

        // Header di baris 2 persis struktur Google Sheets
        $sheet->fromArray([
            ['No', 'Item Pemeriksaan', 'Nama Sheet', 'Kolom Form', 'Lembar / 1 Bulan / Band Saw 98"', 'Lembar / 3 Bulan / Band Saw 98"', 'Lembar / 1 Bulan / Shearing'],
            [1, 'Timestamp', 'Form Responses Band Saw 98"', 'A', 'B3', 'B3', ''],
            [2, 'Mesin', 'Form Responses Band Saw 98"', 'B', 'B4', 'B4', ''],
            [3, 'Cek Ketegangan Blade', 'Form Responses Band Saw 98"', 'C', 'F10', 'F10', ''],
            [4, 'Ganti Oli Hidrolik', 'Form Responses Band Saw 98"', 'D', '-', 'F14', ''],
            [5, 'Pertanyaan Lama Terhapus', 'Form Responses Band Saw 98"', '(-)', '-', '-', ''],
            [6, 'Cek Clearance Pisau', 'Form Responses Shearing', 'C', '', '', 'G11'],
        ], null, 'A2');

        $tmp = tempnam(sys_get_temp_dir(), 'pmimp_').'.xlsx';
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($tmp);

        return new UploadedFile(
            $tmp,
            'Data_Routing_Export.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true
        );
    }

    public function test_preview_and_commit_data_routing_excel_creates_forms_with_periods_and_links_machines(): void
    {
        $upload = $this->buildDataRoutingUpload();

        $this->actingAs($this->admin)
            ->post(route('pm.forms.import.preview'), ['routing_file' => $upload])
            ->assertRedirect(route('pm.forms.import.form'))
            ->assertSessionHas('pm_import_preview');

        $preview = session('pm_import_preview');
        $this->assertSame(2, $preview['total_forms']);
        $this->assertSame(3, $preview['total_items']); // Timestamp, Mesin, & (-) otomatis dilewati

        $this->actingAs($this->admin)
            ->post(route('pm.forms.import.commit'), [
                'selected_indices' => [0, 1],
                'auto_link_machines' => 1,
            ])
            ->assertRedirect(route('pm.forms.index'));

        $bs98Form = PmForm::where('name', 'Maintenance - Band Saw 98"')->firstOrFail();
        $this->assertSame(['1_bulan', '3_bulan'], $bs98Form->supported_periods);
        $this->assertCount(2, $bs98Form->schema);

        // Item "Ganti Oli Hidrolik" hanya muncul di periode 3_bulan
        $fields1B = array_column($bs98Form->fieldsForPeriod('1_bulan'), 'label');
        $fields3B = array_column($bs98Form->fieldsForPeriod('3_bulan'), 'label');
        $this->assertSame(['Cek Ketegangan Blade'], $fields1B);
        $this->assertSame(['Cek Ketegangan Blade', 'Ganti Oli Hidrolik'], $fields3B);

        // Auto-link ke mesin Band Saw 98" berhasil
        $this->assertTrue($bs98Form->machines()->where('mstrs_machines.id', $this->bandsaw98->id)->exists());
        $this->assertNotNull(PmForm::where('name', 'Maintenance - Shearing')->first());
    }
}
