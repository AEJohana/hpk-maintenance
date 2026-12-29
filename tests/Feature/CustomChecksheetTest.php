<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Branch;
use App\Models\Checklist;
use App\Models\Department;
use App\Models\Inspection;
use App\Models\Location;
use App\Models\Machine;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\UserModule;
use App\Services\ChecklistSchema;
use Database\Seeders\DailyChecksheetTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CustomChecksheetTest extends TestCase
{
    use RefreshDatabase;

    private Branch $branch;

    private Department $dept;

    private Location $loc;

    private User $admin;

    private User $mtcUser;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 6, 15)->setTime(9, 0));

        $this->branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $this->dept = Department::create(['name' => 'Produksi', 'branch_id' => $this->branch->id]);
        $this->loc = Location::create(['name' => 'Line 1 Subframe', 'area' => 'Pabrik 1', 'branch_id' => $this->branch->id]);

        $this->admin = User::create([
            'name' => 'Admin HPK',
            'username' => 'admin.hpk',
            'email' => 'admin@hpk.test',
            'password' => Hash::make('password1234'),
            'is_admin' => true,
            'active' => true,
            'branch_id' => null,
        ]);

        $this->mtcUser = User::create([
            'name' => 'Pradana MTC',
            'username' => 'pradana.mtc',
            'email' => 'pradana@hpk.test',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'active' => true,
            'position' => 'Kepala Maintenance',
            'branch_id' => $this->branch->id,
        ]);
        UserModule::create(['user_id' => $this->mtcUser->id, 'module' => 'daily_checksheets']);

        $this->operator = User::create([
            'name' => 'Ali Rachman Hakim',
            'username' => 'ali.rachman',
            'email' => 'ali@hpk.test',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'active' => true,
            'position' => 'Kepala Regu',
            'branch_id' => $this->branch->id,
            'department_id' => $this->dept->id,
            'location_id' => $this->loc->id,
        ]);
        UserModule::create(['user_id' => $this->operator->id, 'module' => 'daily']);
    }

    public function test_maintenance_module_grants_checksheet_access_without_exposing_other_admin_tabs(): void
    {
        $this->actingAs($this->mtcUser)
            ->get(route('checksheets.index'))
            ->assertOk()
            ->assertSee('Custom Daily Checksheet');

        $this->get(route('checksheets.create'))->assertOk();
        $this->get(route('checksheets.reports.index'))->assertOk();

        // Must NOT have access to users, locations, or machines master CRUD; departments tab removed (404)
        $this->get('/admin?tab=users')->assertForbidden();
        $this->get('/admin?tab=departments')->assertNotFound();
        $this->get('/admin?tab=locations')->assertForbidden();
        $this->get('/admin?tab=machines')->assertForbidden();

        // Operator without daily_checksheets is forbidden
        $this->actingAs($this->operator)->get(route('checksheets.index'))->assertForbidden();
        $this->get(route('checksheets.reports.index'))->assertForbidden();

        // Admin can assign daily_checksheets module to a personal account
        $this->actingAs($this->admin)->post('/admin/users', [
            'name' => 'Staff MTC',
            'username' => 'staff.mtc',
            'email' => 'staff.mtc@hpk.test',
            'password' => 'password1234',
            'position' => 'Teknisi Maintenance',
            'is_admin' => 0,
            'active' => 1,
            'modules' => ['daily_checksheets'],
        ])->assertRedirect();

        $staffMtc = User::where('username', 'staff.mtc')->firstOrFail();
        $this->assertTrue($staffMtc->hasModule('daily_checksheets'));
        $this->assertTrue($staffMtc->can('checklists.assign'));
        $this->assertTrue($staffMtc->can('checklists.report'));
    }

    public function test_builder_supports_single_and_grouped_items_clone_preview_and_bulk_assign(): void
    {
        $m1 = Machine::create([
            'name' => 'GMAW',
            'code' => 'GMAW-003',
            'qr_value' => 'GMAW / GMAW-003 / ...',
            'department_id' => $this->dept->id,
            'location_id' => $this->loc->id,
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);
        $m2 = Machine::create([
            'name' => 'GMAW',
            'code' => 'GMAW-004',
            'qr_value' => 'GMAW / GMAW-004 / ...',
            'department_id' => $this->dept->id,
            'location_id' => $this->loc->id,
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);

        $payload = [
            'name' => 'PRD Maintenance - GMAW',
            'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)',
            'description' => 'Template GMAW standar',
            'active' => 1,
            'items' => [
                [
                    'is_group' => 0,
                    'title' => 'Gas Argon Mix',
                    'standard' => 'Tidak ada suara asing pada selang',
                    'type' => 'condition',
                    'allow_na' => 0,
                    'photo_rule' => 'required_on_ng',
                ],
                [
                    'is_group' => 0,
                    'title' => 'Cooling fan (Ada / NA)',
                    'standard' => 'Suara putaran kipas halus',
                    'type' => 'condition',
                    'allow_na' => 1,
                    'photo_rule' => 'optional',
                ],
                [
                    'is_group' => 1,
                    'title' => 'Kebersihan Mesin dan Area sekitarnya',
                    'children' => [
                        ['title' => 'Bersih dari chip, debu, beram', 'type' => 'condition'],
                        ['title' => 'Bersih dari sarang laba-laba', 'type' => 'condition'],
                    ],
                ],
            ],
        ];

        $this->actingAs($this->mtcUser)
            ->post(route('checksheets.store'), $payload)
            ->assertRedirect(route('checksheets.index'));

        $checklist = Checklist::where('name', 'PRD Maintenance - GMAW')->firstOrFail();
        $this->assertCount(3, $checklist->normalizedItems());
        $this->assertCount(4, $checklist->flatItems());
        $this->assertTrue(ChecklistSchema::hasAllowNa($checklist->items));

        // Preview renders both mobile simulation and MTC-Fo-001 preview
        $this->get(route('checksheets.preview', $checklist))
            ->assertOk()
            ->assertSee('Gas Argon Mix')
            ->assertSee('Cooling fan (Ada / NA)')
            ->assertSee('Bersih dari chip, debu, beram');

        // Clone template creates an editable duplicate
        $this->post(route('checksheets.clone', $checklist))->assertRedirect();
        $cloned = Checklist::where('name', 'PRD Maintenance - GMAW (Salinan)')->firstOrFail();
        $this->assertCount(4, $cloned->flatItems());
        $this->assertDatabaseHas(ActivityLog::class, ['action' => 'checklist_cloned']);

        // Bulk assign links multiple machines and preserves original printed QR sticker values
        $this->post(route('checksheets.assign', $checklist), [
            'machine_ids' => [$m1->id, $m2->id],
            'weekdays' => [1, 2, 3, 4, 5, 6],
        ])->assertRedirect(route('checksheets.index'));

        $this->assertSame('PRD Maintenance - GMAW', $m1->fresh()->form_name);
        $this->assertSame('GMAW / GMAW-003 / ...', $m1->fresh()->qr_value);
        $this->assertDatabaseHas(MaintenanceSchedule::class, ['machine_id' => $m1->id, 'checklist_id' => $checklist->id, 'period' => 'daily']);
        $this->assertDatabaseHas(MaintenanceSchedule::class, ['machine_id' => $m2->id, 'checklist_id' => $checklist->id, 'period' => 'daily']);
        $this->assertDatabaseHas(ActivityLog::class, ['action' => 'checklist_bulk_assigned']);
    }

    public function test_operator_submission_validates_na_rules_photo_rules_and_monthly_mtc_fo_001_report(): void
    {
        Storage::fake('local');

        $checklist = Checklist::create([
            'branch_id' => $this->branch->id,
            'name' => 'PRD Maintenance - GMAW',
            'document_code' => 'MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)',
            'active' => true,
            'items' => ChecklistSchema::normalize([
                [
                    'key' => 'gas_argon',
                    'is_group' => false,
                    'title' => 'Gas Argon Mix',
                    'standard' => 'Tidak ada suara asing pada selang',
                    'type' => 'condition',
                    'allow_na' => false,
                    'photo_rule' => 'required_on_ng',
                ],
                [
                    'key' => 'cooling_fan',
                    'is_group' => false,
                    'title' => 'Cooling fan (Ada / NA)',
                    'standard' => 'Suara putaran kipas halus',
                    'type' => 'condition',
                    'allow_na' => true,
                    'photo_rule' => 'optional',
                ],
                [
                    'key' => 'kebersihan',
                    'is_group' => true,
                    'title' => 'Kebersihan Mesin dan Area sekitarnya',
                    'children' => [
                        ['key' => 'kebersihan_1', 'title' => 'Bersih dari chip, debu, beram', 'type' => 'condition'],
                        ['key' => 'kebersihan_2', 'title' => 'Bersih dari sarang laba-laba', 'type' => 'condition'],
                    ],
                ],
            ]),
        ]);

        $machine = Machine::create([
            'name' => 'GMAW',
            'code' => 'GMAW-003',
            'qr_value' => 'GMAW / GMAW-003 / PRD Maintenance - GMAW',
            'form_name' => $checklist->name,
            'department_id' => $this->dept->id,
            'location_id' => $this->loc->id,
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);

        MaintenanceSchedule::create([
            'machine_id' => $machine->id,
            'checklist_id' => $checklist->id,
            'period' => 'daily',
            'starts_on' => '2026-06-01',
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'active' => true,
        ]);

        // Scan QR to open today's inspection
        $this->actingAs($this->operator)
            ->post(route('daily.scan'), ['code' => $machine->qr_value, 'lookup' => 'qr'])
            ->assertRedirect();

        $inspection = Inspection::firstOrFail();
        $this->get(route('inspections.show', $inspection))
            ->assertOk()
            ->assertSee('V · OK')
            ->assertSee('X · NG')
            ->assertSee('Cooling fan (Ada / NA)')
            ->assertSee('Bersih dari chip, debu, beram')
            ->assertSee('check-sticky-bar', false)
            ->assertSee('Belum diisi')
            ->assertSee('check-detail-toggle', false)
            ->assertSee('aria-expanded="false"', false)
            ->assertDontSee('—');

        // NA on non-NA item (index 0) must fail
        $this->post(route('inspections.save', $inspection), [
            'action' => 'submit',
            'answers' => [
                0 => ['value' => 'NA', 'note' => ''],
                1 => ['value' => 'NA', 'note' => ''],
                2 => ['value' => 'OK', 'note' => ''],
                3 => ['value' => 'OK', 'note' => ''],
            ],
        ])->assertSessionHasErrors('answers.0.value');

        // NG on index 0 without photo must fail because photo_rule is required_on_ng
        $this->post(route('inspections.save', $inspection), [
            'action' => 'submit',
            'answers' => [
                0 => ['value' => 'NG', 'note' => 'Selang bocor halus'],
                1 => ['value' => 'NA', 'note' => ''],
                2 => ['value' => 'OK', 'note' => ''],
                3 => ['value' => 'OK', 'note' => ''],
            ],
        ])->assertSessionHasErrors('photos.0');

        // Valid submit with NG + note + photo on index 0, NA on index 1, OK on sub-items 2 & 3 + completion proof photo
        $tmpPng = tempnam(sys_get_temp_dir(), 'chk');
        file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+a2ioAAAAASUVORK5CYII='));
        $this->post(route('inspections.save', $inspection), [
            'action' => 'submit',
            'answers' => [
                0 => ['value' => 'NG', 'note' => 'Selang bocor halus'],
                1 => ['value' => 'NA', 'note' => ''],
                2 => ['value' => 'OK', 'note' => ''],
                3 => ['value' => 'OK', 'note' => ''],
            ],
            'photos' => [
                0 => new UploadedFile($tmpPng, 'bocor.png', 'image/png', null, true),
            ],
            'completion_photo' => UploadedFile::fake()->image('bukti-selesai.jpg', 400, 300),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertTrue($inspection->fresh()->hasNg());

        // Monthly report & MTC-Fo-001 print view accessible by MTC user with daily_checksheets module
        $this->actingAs($this->mtcUser)
            ->get(route('machines.monthly-report', ['machine' => $machine->id, 'month' => 6, 'year' => 2026]))
            ->assertOk()
            ->assertSee('GMAW-003')
            ->assertSee('Selang bocor halus')
            ->assertSee('ARH');

        $this->get(route('machines.monthly-report.print', [
            'machine' => $machine->id,
            'month' => 6,
            'year' => 2026,
            'kasie_produksi' => 'Budi Santoso',
            'kasie_mtc' => 'Pradana',
        ]))
            ->assertOk()
            ->assertSee('PT HYDRAXLE PERKASA')
            ->assertSee('Daftar Pemeriksaan Harian Mesin dan Peralatan')
            ->assertSee('MTC-Fo-001, Ver 1.3 / 14-01-2014 (1/1)')
            ->assertSee('Not Available')
            ->assertSee('ARH')
            ->assertSee('15/06: Selang bocor halus')
            ->assertSee('Budi Santoso')
            ->assertSee('Pradana');
    }

    public function test_smart_template_seeder_only_applies_templates_matching_existing_master_machines(): void
    {
        // Only seed GMAW and Swing Crane in master machines (NO SMAW, NO Robot, NO CO2 Rotary, NO SHUIPO1)
        $existingGmawChecklist = Checklist::create([
            'branch_id' => $this->branch->id,
            'name' => 'PRD Maintenance - GMAW',
            'items' => [['label' => 'Default Lama', 'type' => 'condition', 'unit' => '']],
            'active' => true,
        ]);

        $gmawMachine = Machine::create([
            'name' => 'GMAW',
            'code' => 'GMAW-003',
            'form_name' => 'PRD Maintenance - GMAW',
            'department_id' => $this->dept->id,
            'location_id' => $this->loc->id,
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);

        $craneMachine = Machine::create([
            'name' => 'Swing Crane',
            'code' => 'SC-001',
            'form_name' => 'PRD Maintenance - Swing Crane',
            'department_id' => $this->dept->id,
            'location_id' => $this->loc->id,
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);

        (new DailyChecksheetTemplateSeeder)->run();

        // Must ONLY have 2 checklists (updated existing GMAW + newly populated Swing Crane)
        $this->assertSame(2, Checklist::count());

        // Existing GMAW checklist was updated in place (not duplicated) with all 15 numbered items (18 flat rows)
        $updatedGmaw = $existingGmawChecklist->fresh();
        $this->assertCount(15, $updatedGmaw->normalizedItems());
        $this->assertCount(18, $updatedGmaw->flatItems());

        // Swing Crane created with 10 numbered items (10 flat rows) and schedule linked
        $craneChecklist = Checklist::where('name', 'PRD Maintenance - Swing Crane')->firstOrFail();
        $this->assertCount(10, $craneChecklist->normalizedItems());
        $this->assertDatabaseHas(MaintenanceSchedule::class, [
            'machine_id' => $craneMachine->id,
            'checklist_id' => $craneChecklist->id,
            'period' => 'daily',
        ]);
        $this->assertDatabaseHas(MaintenanceSchedule::class, [
            'machine_id' => $gmawMachine->id,
            'checklist_id' => $updatedGmaw->id,
            'period' => 'daily',
        ]);

        // Unmatched machines (like SHUIPO1, SMAW, Robot Welding, Las CO2 Rotary) MUST NOT have orphan templates created
        $this->assertDatabaseMissing(Checklist::class, ['name' => 'PRD Maintenance - Irregular Dished Head Folding Machine']);
        $this->assertDatabaseMissing(Checklist::class, ['name' => 'PRD Maintenance - SMAW/Gouging/Submerged']);
        $this->assertDatabaseMissing(Checklist::class, ['name' => 'PRD Maintenance - Robot Welding']);
        $this->assertDatabaseMissing(Checklist::class, ['name' => 'PRD Maintenance - Las CO2 Rotary']);
    }

    public function test_redesigned_ui_renders_grouped_navigation_mobile_quick_bar_and_no_em_dashes(): void
    {
        $guestRes = $this->get('/login');
        $guestRes->assertOk()->assertDontSee('—');

        $adminPages = [
            route('home'),
            route('dashboard'),
            route('my-assets'),
            route('reviews'),
            route('ppm.index'),
            route('checksheets.index'),
            route('checksheets.reports.index'),
            route('admin', ['tab' => 'machines']),
            route('audit'),
        ];

        $this->actingAs($this->admin);
        foreach ($adminPages as $url) {
            $res = $this->get($url);
            $res->assertOk();
            $res->assertDontSee('—');
            $res->assertSee('sidebar-collapse-btn', false);
            $res->assertSee('mobile-bottom-nav', false);
            $res->assertSee('Operasional');
        }

        $this->actingAs($this->operator)
            ->get(route('daily'))
            ->assertOk()
            ->assertDontSee('—')
            ->assertSee('mobile-bottom-nav', false);
    }

    public function test_transfer_button_disables_and_shows_in_progress_status_after_request(): void
    {
        $otherLine = Location::create(['name' => 'Line 2 Body', 'area' => 'Pabrik 1', 'branch_id' => $this->branch->id]);
        $checklist = Checklist::create([
            'branch_id' => $this->branch->id,
            'name' => 'PRD Maintenance - GMAW',
            'items' => [['title' => 'Nozzle', 'standard' => 'Tanpa kerak', 'type' => 'condition']],
            'active' => true,
        ]);
        $machine = Machine::create([
            'name' => 'GMAW',
            'code' => 'GMAW-TRF-1',
            'qr_value' => 'GMAW / GMAW-TRF-1 / PRD Maintenance - GMAW',
            'department_id' => $this->dept->id,
            'location_id' => $otherLine->id,
            'branch_id' => $this->branch->id,
            'active' => true,
        ]);
        MaintenanceSchedule::create([
            'machine_id' => $machine->id,
            'checklist_id' => $checklist->id,
            'period' => 'daily',
            'starts_on' => '2026-06-01',
            'weekdays' => [1, 2, 3, 4, 5, 6, 7],
            'active' => true,
        ]);

        // Operator in Line 1 scans machine registered in Line 2
        $this->actingAs($this->operator)
            ->post(route('daily.scan'), ['code' => $machine->qr_value, 'lookup' => 'qr'])
            ->assertRedirect();
        $inspection = Inspection::where('machine_id', $machine->id)->firstOrFail();

        // Before requesting transfer: submit button is active
        $this->get(route('inspections.show', $inspection))
            ->assertOk()
            ->assertSee('Ajukan perpindahan ke lokasi saya');

        // Submit transfer request
        $this->post(route('inspections.transfer', $inspection))
            ->assertRedirect();

        // After requesting transfer: button is disabled & shows "Dalam proses verifikasi", active submit button gone
        $this->get(route('inspections.show', $inspection))
            ->assertOk()
            ->assertSee('Dalam proses verifikasi')
            ->assertSee('disabled aria-disabled="true"', false)
            ->assertDontSee('Ajukan perpindahan ke lokasi saya');

        // Repeated POST stays idempotent with only 1 pending transfer
        $this->post(route('inspections.transfer', $inspection))->assertRedirect();
        $this->assertDatabaseCount(\App\Models\TransferRequest::class, 1);
    }

    public function test_pwa_manifest_icons_service_worker_and_meta_tags_are_valid(): void
    {
        $manifestPath = public_path('manifest.webmanifest');
        $this->assertFileExists($manifestPath);
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));

        $manifest = json_decode(file_get_contents($manifestPath), true);
        $this->assertIsArray($manifest);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertContains('fullscreen', $manifest['display_override']);
        $this->assertSame('#0F2544', $manifest['theme_color']);
        $this->assertSame('#0F2544', $manifest['background_color']);

        foreach ($manifest['icons'] as $icon) {
            $iconFile = public_path(ltrim($icon['src'], '/'));
            $this->assertFileExists($iconFile);
        }

        $this->get('/login')
            ->assertOk()
            ->assertSee('manifest.webmanifest', false)
            ->assertSee('content="#0F2544"', false)
            ->assertSee('mobile-web-app-capable', false)
            ->assertSee('apple-touch-icon.png', false)
            ->assertDontSee('—');
    }
}
