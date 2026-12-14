<?php

use App\Services\OperationsAccess;
use App\Tenancy\CompanyContext;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $create = function ($name, $fields) {
            if (!Schema::hasTable($name)) {
                Schema::create($name, function (Blueprint $t) use ($fields) {
                    $t->id(); $t->unsignedBigInteger('company_id')->index(); $fields($t);
                });
            }
        };
        $create('ops_mutations', function (Blueprint $t) {
            $t->uuid('submission_key'); $t->string('action',60); $t->string('request_hash',64);
            $t->unsignedBigInteger('actor_id'); $t->unsignedBigInteger('resource_id'); $t->timestamp('created_at');
            $t->unique(['company_id','submission_key']);
        });
        $create('ops_events', function (Blueprint $t) {
            $t->string('resource',32); $t->unsignedBigInteger('resource_id'); $t->unsignedBigInteger('project_id')->nullable()->index();
            $t->string('action',40); $t->json('before_data')->nullable(); $t->json('after_data');
            $t->text('reason')->nullable(); $t->unsignedBigInteger('actor_id'); $t->timestamp('created_at');
            $t->index(['company_id','resource','resource_id']);
        });
        $create('ops_files', function (Blueprint $t) {
            $t->string('resource',32); $t->unsignedBigInteger('resource_id'); $t->unsignedBigInteger('project_id')->nullable()->index();
            $t->string('path'); $t->string('name'); $t->string('mime',80); $t->unsignedBigInteger('created_by'); $t->timestamp('created_at');
        });
        $create('attendance_events', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->index(); $t->unsignedBigInteger('tracker_id')->index();
            $t->json('before_data')->nullable(); $t->json('after_data'); $t->text('reason')->nullable();
            $t->unsignedInteger('revision'); $t->unsignedBigInteger('actor_id'); $t->timestamp('created_at');
        });
        $create('delivery_cases', function (Blueprint $t) {
            $t->unsignedBigInteger('order_id')->index(); $t->unsignedBigInteger('delivery_id')->unique();
            $t->decimal('arrived_qty',16,4); $t->decimal('rejected_qty',16,4); $t->decimal('replaced_qty',16,4)->default(0);
            $t->date('replacement_due')->nullable(); $t->string('supplier_status',20)->default('pending');
            $t->string('supplier_contact',160)->nullable(); $t->text('supplier_note')->nullable(); $t->text('notes')->nullable();
            $t->unsignedInteger('revision')->default(1); $t->unsignedBigInteger('created_by'); $t->timestamps();
        });
        $create('material_transfers', function (Blueprint $t) {
            $t->unsignedBigInteger('from_project_id')->index(); $t->unsignedBigInteger('to_project_id')->index();
            $t->unsignedBigInteger('material_id'); $t->unsignedBigInteger('unit_id'); $t->date('dispatched_on');
            $t->decimal('quantity',16,4); $t->decimal('received_qty',16,4)->default(0); $t->string('reference',120);
            $t->string('status',16)->default('in_transit'); $t->text('notes')->nullable(); $t->unsignedBigInteger('created_by'); $t->timestamps();
        });
        $create('transfer_receipts', function (Blueprint $t) {
            $t->unsignedBigInteger('transfer_id')->index(); $t->unsignedBigInteger('project_id')->index();
            $t->date('received_on'); $t->decimal('quantity',16,4); $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by'); $t->timestamp('created_at');
        });
        $create('site_material_movements', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('material_id'); $t->unsignedBigInteger('unit_id');
            $t->date('movement_date'); $t->decimal('quantity',16,4); $t->string('kind',16);
            $t->unsignedBigInteger('transfer_id'); $t->unsignedBigInteger('receipt_id')->nullable();
            $t->unsignedBigInteger('created_by'); $t->timestamp('created_at');
            $t->index(['project_id','material_id','movement_date'],'site_movement_lookup');
        });
        $create('client_changes', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->index(); $t->string('title',200); $t->text('description');
            $t->string('location',200)->nullable(); $t->string('requested_by',160); $t->date('requested_on');
            $t->decimal('quantity',16,4); $t->string('unit',40); $t->decimal('rate',16,4)->nullable();
            $t->string('state',16)->default('proposed'); $t->unsignedInteger('revision')->default(1);
            $t->string('client_confirmation',200)->nullable(); $t->text('decision_note')->nullable();
            $t->unsignedBigInteger('boq_id')->nullable(); $t->unsignedBigInteger('reviewed_by')->nullable(); $t->timestamp('reviewed_at')->nullable();
            $t->unsignedBigInteger('created_by'); $t->timestamps();
        });
        $create('measurements', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->index(); $t->unsignedBigInteger('boq_id')->index();
            $t->date('measured_on'); $t->string('description',200); $t->string('location',200);
            $t->string('method',16); $t->decimal('count',12,4); $t->decimal('length',12,4)->nullable();
            $t->decimal('width',12,4)->nullable(); $t->decimal('height',12,4)->nullable();
            $t->decimal('quantity',16,4); $t->string('unit',40); $t->text('notes')->nullable();
            $t->string('state',16)->default('pending'); $t->unsignedInteger('revision')->default(1);
            $t->unsignedBigInteger('created_by'); $t->unsignedBigInteger('reviewed_by')->nullable();
            $t->timestamp('reviewed_at')->nullable(); $t->text('review_note')->nullable(); $t->timestamps();
        });
        $create('ra_bills', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->index(); $t->string('number',80); $t->date('bill_date');
            $t->string('state',16)->default('draft'); $t->decimal('gross',16,2); $t->decimal('retention',16,2)->default(0);
            $t->decimal('deduction',16,2)->default(0); $t->decimal('tax',16,2)->default(0); $t->decimal('net',16,2);
            $t->text('adjustment_note')->nullable(); $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('issued_by')->nullable(); $t->timestamp('issued_at')->nullable(); $t->timestamps();
            $t->unique(['company_id','project_id','number']);
        });
        $create('ra_bill_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('bill_id')->index(); $t->unsignedBigInteger('boq_id'); $t->string('description'); $t->string('unit',40);
            $t->decimal('previous_qty',16,4); $t->decimal('current_qty',16,4); $t->decimal('rate',16,4); $t->decimal('amount',16,2);
        });
        $create('ra_bill_measurements', function (Blueprint $t) {
            $t->unsignedBigInteger('bill_id')->index(); $t->unsignedBigInteger('measurement_id')->index(); $t->unsignedBigInteger('reserved_measurement_id')->nullable()->unique(); $t->unsignedInteger('revision');
        });
        $create('site_expenses', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->index(); $t->date('spent_on'); $t->string('payee',160);
            $t->string('category',80); $t->string('reference',120); $t->decimal('amount',16,2); $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by'); $t->timestamp('created_at');
        });
        $create('day_close_reviews', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->index(); $t->date('review_date'); $t->json('exceptions');
            $t->string('fingerprint',64); $t->text('note'); $t->unsignedBigInteger('created_by'); $t->timestamp('created_at');
        });
        $create('accountant_reviews', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id')->index(); $t->date('week_start'); $t->string('fingerprint',64);
            $t->json('snapshot'); $t->text('note'); $t->unsignedBigInteger('created_by'); $t->timestamp('created_at');
        });
        foreach (['ltracker_revision' => fn (Blueprint $t) => $t->unsignedInteger('ltracker_revision')->default(1)] as $name=>$field) {
            if (!Schema::hasColumn('labour_trackers',$name)) { Schema::table('labour_trackers',$field); }
        }
        if (!Schema::hasColumn('order_delivery','receipt_key')) {
            Schema::table('order_delivery', function (Blueprint $t) {
                $t->uuid('receipt_key')->nullable()->unique(); $t->unsignedBigInteger('replacement_case_id')->nullable();
            });
        }
        app(CompanyContext::class)->system(function () {
            foreach (OperationsAccess::DEFINITIONS as $key=>[$module,$label,$roles]) {
                $slug='user.'.$key;
                $id=DB::table('module_permissions')->where('mpermission_slug',$slug)->value('mpermission_id');
                $id ??= DB::table('module_permissions')->insertGetId(['mpermission_module'=>$module,'mpermission_name'=>$label,'mpermission_slug'=>$slug,
                    'mpermission_added_on'=>now(),'mpermission_updated_on'=>now(),'mpermission_added_by'=>1,'mpermission_updated_by'=>1,'mpermission_status'=>1]);
                foreach (DB::table('roles')->where('role_status',1)->get() as $role) {
                    if (!$role->is_company_admin && !in_array($role->role_key,$roles,true)) { continue; }
                    if (!DB::table('role_permissions')->where('rpermission_role',$role->role_id)->where('rpermission_permission',$id)->exists()) {
                        DB::table('role_permissions')->insert(['company_id'=>$role->company_id,'rpermission_role'=>$role->role_id,'rpermission_permission'=>$id,
                            'rpermission_added_on'=>now(),'rpermission_updated_on'=>now(),'rpermission_added_by'=>0,'rpermission_updated_by'=>0,'rpermission_status'=>1]);
                    }
                }
            }
        });
        if (!Schema::hasTable('operations_installations')) {
            Schema::create('operations_installations', fn (Blueprint $t) => $t->unsignedInteger('version')->primary());
        }
        DB::table('operations_installations')->insertOrIgnore(['version'=>1]);
    }

    public function down(): void
    {
        throw new LogicException('Preserve site evidence, movements and bills. Use an additive correction migration.');
    }
};
