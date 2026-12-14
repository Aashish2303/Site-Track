<?php

namespace App\Tenancy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class CompanyOnboarding
{
    public function create(array $input): \App\Models\User
    {
        $context = app(CompanyContext::class);
        abort_unless($context->ready(), 503);
        return DB::transaction(function () use ($input, $context) {
            $email = strtolower(trim($input['email']));
            if ($context->system(fn () => DB::table('users')->where('user_email', $email)->exists())) {
                throw ValidationException::withMessages(['email'=>'This email already has an account. Sign in or contact your company administrator.']);
            }
            $company = DB::table('companies')->insertGetId(['name'=>$input['company_name'], 'code'=>strtoupper($input['company_code']),
                'status'=>'active','plan'=>'free','site_limit'=>config('tenancy.free_site_limit'), 'created_at'=>now(),'updated_at'=>now()]);
            return $context->forCompany($company, function () use ($input, $email, $company, $context) {
                $now = now()->format('Y-m-d H:i:s');
                $roles = [];
                foreach (['admin'=>'Administrator','md'=>'Managing Director','engineer'=>'Site Engineer','sales'=>'Sales / Procurement','qms'=>'QMS / Quality','accounts'=>'Accounts / Finance','incharge'=>'Site Incharge'] as $key=>$name) {
                    $roles[$key] = $context->system(fn () => DB::table('roles')->insertGetId(['company_id'=>$company,'role_name'=>$name,'role_key'=>$key,
                        'is_company_admin'=>$key==='admin','role_added_on'=>$now,'role_updated_on'=>$now,'role_added_by'=>0,'role_updated_by'=>0,'role_status'=>1]));
                    foreach (DB::table('module_permissions')->where('mpermission_status', 1)->get() as $permission) {
                        if ($this->allows($key, $permission->mpermission_slug)) {
                            DB::table('role_permissions')->insert(['rpermission_role'=>$roles[$key], 'rpermission_permission'=>$permission->mpermission_id,
                                'rpermission_added_on'=>$now,'rpermission_updated_on'=>$now,'rpermission_added_by'=>0,'rpermission_updated_by'=>0,'rpermission_status'=>1]);
                        }
                    }
                }
                $userId = DB::table('users')->insertGetId(['user_role'=>$roles['admin'],'user_name'=>$input['name'],'user_lname'=>strtolower($input['username']),
                    'user_email'=>$email,'user_phone'=>$input['phone'] ?? '', 'user_password'=>Hash::make($input['password']), 'user_vpassword'=>'',
                    'user_added_on'=>$now,'user_updated_on'=>$now,'user_added_by'=>0,'user_updated_by'=>0,'user_status'=>1]);
                DB::table('settings')->insert(['settings_title'=>'SiteTrack Pro','settings_company'=>$input['company_name'],'settings_email'=>$email,
                    'settings_phone'=>$input['phone'] ?? '', 'settings_address'=>'','settings_logo'=>'','settings_wlogo'=>'','settings_favicon'=>'',
                    'settings_mailer'=>'smtp','settings_host'=>'','settings_port'=>'','settings_uname'=>'','settings_pwd'=>'','settings_encryption'=>'tls',
                    'settings_faddress'=>$email,'settings_fname'=>$input['company_name'],
                    'settings_added_on'=>$now,'settings_updated_on'=>$now,'settings_added_by'=>$userId,'settings_updated_by'=>$userId,'settings_status'=>1]);
                foreach (['category'=>['category',['Masonry','Painting','Centering/Shuttering','Plumbing','Electrical','Carpentry','RCC/Concrete','Flooring/Tiling','Plastering','Waterproofing','Steel/Reinforcement','Finishing','Earthwork','Other']],
                    'units'=>['unit',['Cum','Sqm','Rmt','MT','Bag','Nos','LS','Litre','Kg','mm','inches','feet','sqft','Rft','Ton','Set','Pair']],
                    'issue_category'=>['icategory',['Quality','Safety','Materials','Design','Other']],
                    'material_category'=>['mcategory',['Cement','Steel/TMT','Sand/Aggregate','Bricks/Blocks','Electrical','Plumbing','Paint','Hardware','Tiles/Marble','Wood/Ply','Glass','Sanitary','Tools','Other']]] as $table=>[$prefix,$names]) {
                    foreach ($names as $name) { DB::table($table)->insert([$prefix.'_name'=>$name,$prefix.'_added_on'=>$now,$prefix.'_updated_on'=>$now,
                        $prefix.'_added_by'=>$userId,$prefix.'_updated_by'=>$userId,$prefix.'_status'=>1]); }
                }
                DB::table('company_events')->insert(['actor_id'=>$userId,'action'=>'COMPANY_CREATED','details'=>json_encode(['plan'=>'free','site_limit'=>config('tenancy.free_site_limit')])]);
                return \App\Models\User::findOrFail($userId);
            });
        });
    }

    private function allows(string $role, string $slug): bool
    {
        if (($grant=\App\Services\OperationsAccess::defaultGrant($role,$slug)) !== null) { return $grant; }
        if ($role==='admin') { return true; }
        if (preg_match('/(?:user|role|settings|email_config|delete_account)/', substr($slug, 5))) { return false; }
        if ($role==='md') { return true; }
        if ($role==='incharge') { $role='engineer'; }
        $map = [
            'engineer'=>'projects|project_workspace|view_project|select_project|daily_work|daily_progress|boq|assign_material|return_material|material|stock|indent|labour_tracker|issue',
            'sales'=>'projects|view_project|select_project|material|stock|order|indent|quotation|vendor',
            'qms'=>'projects|view_project|select_project|daily_work|daily_progress|boq|material|stock|indent|issue|qms|reports|ledger|review_progress|labour',
            'accounts'=>'projects|view_project|select_project|ledger|labour|reports|qms|order',
        ];
        if ($role==='engineer' && preg_match('/quotation|reject_|status_quotation|record_labour_payment|review_progress/', $slug)) { return false; }
        if ($role==='sales' && preg_match('/status_quotation|reject_quotations|add_indent|edit_indent|indent_item_status/', $slug)) { return false; }
        return (bool)preg_match('/(?:'.$map[$role].')/', $slug);
    }
}
