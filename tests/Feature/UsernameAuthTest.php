<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UsernameAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_displays_username_field(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('name="username"', false)
            ->assertSee('Username')
            ->assertDontSee('type="email"', false)
            ->assertDontSee('Email akun');
    }

    public function test_user_can_login_with_username_case_insensitively_and_without_email(): void
    {
        $branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $user = User::create([
            'name' => 'Operator Produksi',
            'username' => 'budi.operator',
            'email' => null,
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'active' => true,
            'branch_id' => $branch->id,
        ]);

        // Wrong password rejected with error on username
        $this->post('/login', [
            'username' => 'budi.operator',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();

        // Login with uppercase/spaces normalized to lowercase succeeds
        $this->post('/login', [
            'username' => '  BUDI.Operator  ',
            'password' => 'password1234',
        ])->assertRedirect('/');
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_with_email_instead_of_username_fails(): void
    {
        $branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        User::create([
            'name' => 'Operator Email',
            'username' => 'agus.las',
            'email' => 'agus@hpk.co.id',
            'password' => Hash::make('password1234'),
            'is_admin' => false,
            'active' => true,
            'branch_id' => $branch->id,
        ]);

        $this->post('/login', [
            'username' => 'agus@hpk.co.id',
            'password' => 'password1234',
        ])->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_admin_can_create_search_and_update_account_using_username_without_email(): void
    {
        $branch = Branch::firstOrCreate(['name' => 'Cabang Utama']);
        $loc = Location::create(['name' => 'Line Las 1', 'area' => 'Pabrik', 'branch_id' => $branch->id]);

        $admin = User::create([
            'name' => 'Admin Utama',
            'username' => 'admin.utama',
            'email' => null,
            'password' => Hash::make('password1234'),
            'is_admin' => true,
            'active' => true,
        ]);

        // Create account without email
        $this->actingAs($admin)->post(route('admin.save', 'users'), [
            'name' => 'Dedi Kurniawan',
            'username' => 'Dedi.Las_01',
            'email' => '',
            'position' => 'Kepala Regu Las',
            'password' => 'password1234',
            'is_admin' => 0,
            'active' => 1,
            'location_ids' => [$loc->id],
            'modules' => ['daily'],
        ])->assertRedirect(route('admin', ['tab' => 'users']));

        $created = User::where('username', 'dedi.las_01')->firstOrFail();
        $this->assertNull($created->email);
        $this->assertSame('dedi.las_01', $created->username);

        // Search by username in admin list
        $this->get(route('admin', ['tab' => 'users', 'q' => 'dedi.las_01']))
            ->assertOk()
            ->assertSee('Dedi Kurniawan')
            ->assertSee('dedi.las_01');

        // Duplicate username rejected (case-insensitively)
        $this->post(route('admin.save', 'users'), [
            'name' => 'Duplikat',
            'username' => 'DEDI.LAS_01',
            'password' => 'password1234',
            'is_admin' => 0,
            'active' => 1,
            'location_ids' => [$loc->id],
        ])->assertSessionHasErrors('username');

        // Invalid username characters rejected
        $this->post(route('admin.save', 'users'), [
            'name' => 'Invalid Space',
            'username' => 'user dengan spasi',
            'password' => 'password1234',
            'is_admin' => 0,
            'active' => 1,
            'location_ids' => [$loc->id],
        ])->assertSessionHasErrors('username');
    }

    public function test_create_maintenance_admin_command_uses_username(): void
    {
        $this->artisan('maintenance:admin', [
            'username' => 'Super.Admin',
            '--name' => 'Super Admin HPK',
        ])
            ->expectsQuestion('Kata sandi (minimal 10 karakter)', 'rahasia12345')
            ->expectsOutput('Administrator berhasil dibuat.')
            ->assertSuccessful();

        $admin = User::where('username', 'super.admin')->firstOrFail();
        $this->assertTrue($admin->is_admin);
        $this->assertNull($admin->email);
        $this->assertTrue(Hash::check('rahasia12345', $admin->password));
    }

    public function test_username_migration_backfills_existing_users_uniquely_and_makes_email_nullable(): void
    {
        $previous = DB::getDefaultConnection();
        config(['database.connections.username_mig' => [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('username_mig');

        try {
            (require database_path('migrations/2014_10_12_000000_create_users_table.php'))->up();
            (require database_path('migrations/2026_11_13_000001_create_maintenance_tables.php'))->up();
            (require database_path('migrations/2026_11_14_000001_add_authorization.php'))->up();
            (require database_path('migrations/2026_11_14_000002_use_personal_modules.php'))->up();
            (require database_path('migrations/2026_11_17_000001_apply_mstrs_trnks_table_prefixes.php'))->up();
            (require database_path('migrations/2026_11_17_000005_add_location_id_to_mstrs_users_table.php'))->up();

            $u1 = DB::table('mstrs_users')->insertGetId([
                'name' => 'Admin HPK',
                'email' => 'Admin@hpk.co.id',
                'password' => 'hash-1',
                'is_admin' => true,
                'active' => true,
            ]);
            $u2 = DB::table('mstrs_users')->insertGetId([
                'name' => 'Budi Satu',
                'email' => 'budi.santoso@hpk.co.id',
                'password' => 'hash-2',
                'is_admin' => false,
                'active' => true,
            ]);
            $u3 = DB::table('mstrs_users')->insertGetId([
                'name' => 'Budi Dua',
                'email' => 'budi.santoso@other.co.id',
                'password' => 'hash-3',
                'is_admin' => false,
                'active' => true,
            ]);

            (require database_path('migrations/2026_12_23_000001_add_username_to_mstrs_users_table.php'))->up();

            $this->assertSame('admin', DB::table('mstrs_users')->find($u1)->username);
            $this->assertSame('budi.santoso', DB::table('mstrs_users')->find($u2)->username);
            $this->assertSame('budi.santoso_2', DB::table('mstrs_users')->find($u3)->username);
            $this->assertSame('hash-1', DB::table('mstrs_users')->find($u1)->password);

            // Inserting a user without email now succeeds
            $u4 = DB::table('mstrs_users')->insertGetId([
                'name' => 'Tanpa Email',
                'username' => 'tanpa.email',
                'email' => null,
                'password' => 'hash-4',
                'is_admin' => false,
                'active' => true,
            ]);
            $this->assertNull(DB::table('mstrs_users')->find($u4)->email);
            $this->assertSame('tanpa.email', DB::table('mstrs_users')->find($u4)->username);
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('username_mig');
        }
    }
}
