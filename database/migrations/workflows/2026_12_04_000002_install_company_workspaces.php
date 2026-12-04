<?php

use App\Tenancy\CompanyTables;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('companies')) {
            Schema::create('companies', function (Blueprint $t) {
                $t->id(); $t->string('name', 120); $t->string('code', 24)->unique();
                $t->string('plan', 24)->default('free'); $t->string('status', 16)->default('active');
                $t->unsignedInteger('site_limit')->default(3); $t->timestamps();
            });
        }
        if (!Schema::hasTable('company_events')) {
            Schema::create('company_events', function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('company_id')->index(); $t->unsignedBigInteger('actor_id')->nullable();
                $t->string('action', 60); $t->json('details')->nullable(); $t->timestamp('created_at')->useCurrent();
            });
        }
        if (!Schema::hasTable('company_email_owners')) {
            Schema::create('company_email_owners', function (Blueprint $t) { $t->string('email_hash',64)->primary(); $t->unsignedBigInteger('company_id'); });
        }
        DB::table('users')->where('user_email','<>','')->orderBy('user_id')->chunkById(200, function ($rows) {
                foreach ($rows as $row) { DB::table('company_email_owners')->insertOrIgnore(['email_hash'=>hash('sha256',strtolower(trim($row->user_email))),'company_id'=>$row->company_id ?? 1]); }
        }, 'user_id');
        if (!DB::table('companies')->where('id', 1)->exists()) {
            $settings = DB::table('settings')->where('settings_status', 1)->first();
            DB::table('companies')->insert(['id'=>1,'name'=>$settings->settings_company ?? 'Aashish Infra Projects',
                'code'=>config('tenancy.legacy_code'), 'plan'=>'legacy', 'status'=>'active',
                'site_limit'=>max(100, DB::table('projects')->where('project_trash', 1)->count()), 'created_at'=>now(),'updated_at'=>now()]);
        }
        // Resumable additive backfill. New company creation stays disabled until the final marker.
        foreach (CompanyTables::KEYS as $table=>$key) {
            if (!Schema::hasTable($table)) { continue; }
            if (!Schema::hasColumn($table, 'company_id')) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    $t->unsignedBigInteger('company_id')->default(1)->index();
                    if ($table==='users') { $t->unique(['company_id','user_lname'], 'company_username_unique'); }
                });
            }
        }
        if (!Schema::hasColumn('users', 'is_platform_admin')) {
            Schema::table('users', fn (Blueprint $t) => $t->boolean('is_platform_admin')->default(false));
        }
        if (!Schema::hasColumn('roles', 'is_company_admin')) {
            Schema::table('roles', fn (Blueprint $t) => $t->boolean('is_company_admin')->default(false));
            DB::table('roles')->where('role_id', 1)->update(['is_company_admin'=>true]);
        }
        if (!Schema::hasColumn('roles', 'role_key')) {
            Schema::table('roles', fn (Blueprint $t) => $t->string('role_key',32)->nullable()->index());
        }
        foreach ([1=>'admin',2=>'md',3=>'engineer',4=>'sales',5=>'qms',6=>'accounts',7=>'incharge'] as $id=>$key) {
            DB::table('roles')->where('company_id',1)->where('role_id',$id)->whereNull('role_key')->update(['role_key'=>$key]);
        }
        // Explicit bootstrap identity only. Newly signed-up admins never receive platform access.
        DB::table('users')->where('company_id', 1)->where('user_lname', 'admin')->where('user_role', 1)->where('user_status', 1)->update(['is_platform_admin'=>true]);
        if (!Schema::hasTable('company_installations')) {
            Schema::create('company_installations', function (Blueprint $t) { $t->unsignedInteger('version')->primary(); $t->timestamp('installed_at')->useCurrent(); });
        }
        DB::table('company_installations')->insertOrIgnore(['version'=>1]);
    }

    public function down(): void
    {
        throw new RuntimeException('Company migrations are forward-only. Restore a reviewed backup rather than dropping company ownership.');
    }
};
