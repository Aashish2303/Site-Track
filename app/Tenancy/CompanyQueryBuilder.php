<?php

namespace App\Tenancy;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Validation\ValidationException;

/** Covers both Eloquent and legacy DB::table queries, including validators and exports. */
class CompanyQueryBuilder extends Builder
{
    private ?array $companyBoundary = null;
    private array $companyJoinBoundaries = [];

    /** Laravel 10's base query builder has no firstOrFail; keep scoped lookups fail-closed. */
    public function firstOrFail($columns = ['*'])
    {
        $record = $this->first($columns);
        abort_unless($record, 404);
        return $record;
    }

    public function applyBeforeQueryCallbacks()
    {
        parent::applyBeforeQueryCallbacks();
        $context = app(CompanyContext::class);
        if (!$context->constrained()) { return; }
        $source = CompanyTables::source($this->from);
        if ($source && $this->companyBoundary !== [$context->id, $this->from, $this->wheres]) {
            // Wrap ALL caller predicates so a later orWhere cannot escape the company boundary.
            $nested = $this->newQuery();
            $nested->wheres = $this->wheres;
            $nested->setBindings($this->getRawBindings()['where'], 'where');
            $this->wheres = [];
            $this->setBindings([], 'where');
            if ($nested->wheres) { $this->addNestedWhereQuery($nested); }
            $this->where($source[1].'.company_id', $context->id ?? 0);
            $this->companyBoundary = [$context->id, $this->from, $this->wheres];
        }
        foreach ($this->joins ?? [] as $join) {
            if ($joined = CompanyTables::source($join->table)) {
                $key=spl_object_id($join);
                if (($this->companyJoinBoundaries[$key] ?? null) !== [$context->id,$join->wheres]) {
                    $nested=$join->newQuery(); $nested->wheres=$join->wheres;
                    $nested->setBindings($join->getRawBindings()['where'],'where');
                    $join->wheres=[]; $join->setBindings([],'where');
                    if ($nested->wheres) { $join->addNestedWhereQuery($nested); }
                    $join->where($joined[1].'.company_id', $context->id ?? 0);
                    $this->companyJoinBoundaries[$key]=[$context->id,$join->wheres];
                }
            }
        }
        foreach ($this->unions ?? [] as $union) { $union['query']->applyBeforeQueryCallbacks(); }
        if ($this->unions) { $this->setBindings(array_merge(...array_map(fn ($union) => $union['query']->getBindings(), $this->unions)), 'union'); }
        if ($this->joins) { $this->setBindings(array_merge(...array_map(fn ($j) => $j->getBindings(), $this->joins)), 'join'); }
    }

    public function union($query, $all = false)
    {
        if ($query instanceof \Closure) { $query($query = $this->newQuery()); }
        // Laravel copies union bindings immediately; scope the member before that copy.
        $query->applyBeforeQueryCallbacks();
        return parent::union($query, $all);
    }

    private function companyValues(array $values): array
    {
        $context = app(CompanyContext::class);
        $source = CompanyTables::source($this->from);
        if (!$source || !$context->constrained()) { return $values; }
        abort_unless($context->id, 403);
        if (isset($values['company_id']) && (int)$values['company_id'] !== $context->id) {
            throw ValidationException::withMessages(['company_id'=>'The record belongs to another company.']);
        }
        foreach (['is_platform_admin', 'is_company_admin', 'role_key'] as $protected) {
            if (array_key_exists($protected, $values)) { abort(403); }
        }
        if ($source[0]==='users' && isset($values['user_email']) && trim($values['user_email'])!=='') {
            $hash = hash('sha256', strtolower(trim($values['user_email'])));
            $this->connection->table('company_email_owners')->insertOrIgnore(['email_hash'=>$hash,'company_id'=>$context->id]);
            if ((int)$this->connection->table('company_email_owners')->where('email_hash',$hash)->value('company_id') !== $context->id) {
                throw ValidationException::withMessages(['user_email'=>'This email already belongs to another company account.']);
            }
        }
        foreach (CompanyTables::REFERENCES[$source[0]] ?? [] as $column => $table) {
            if (isset($values[$column]) && $values[$column] !== '' && $values[$column] !== 0 && $values[$column] !== '0') {
                if ($values[$column] instanceof Expression || !$this->connection->table($table)->where(CompanyTables::KEYS[$table], $values[$column])->exists()) {
                    throw ValidationException::withMessages([$column=>'Choose a record from your company.']);
                }
            }
        }
        foreach ($values as $column => $value) {
            if (preg_match('/_(?:added_by|updated_by)$/', $column) && is_numeric($value) && (int)$value > 0
                && !$this->connection->table('users')->where('user_id', $value)->exists()) {
                throw ValidationException::withMessages([$column=>'Choose a user from your company.']);
            }
        }
        return $values + ['company_id'=>$context->id];
    }

    private function insertValues(array $values): array
    {
        if (!$values) { return $values; }
        return is_array(reset($values)) ? array_map(fn ($row) => $this->companyValues($row), $values) : $this->companyValues($values);
    }

    private function projectLimit(int $additional=1): void
    {
        $context = app(CompanyContext::class);
        if (!$context->constrained() || $this->from !== 'projects') { return; }
        $company = $this->connection->table('companies')->where('id', $context->id)->lockForUpdate()->first();
        if (!$company || $company->status !== 'active' || $this->connection->table('projects')->where('project_trash', 1)->count()+$additional > $company->site_limit) {
            throw ValidationException::withMessages(['project_name'=>'Your company has reached its site limit. Contact SiteTrack to increase it.']);
        }
    }

    public function insert(array $values)
    {
        return $this->connection->transaction(function () use ($values) {
            $rows=$values && is_array(reset($values)) ? $values : [$values];
            $this->projectLimit(count(array_filter($rows,fn ($row)=>(int)($row['project_trash']??1)===1)));
            return parent::insert($this->insertValues($values));
        });
    }

    public function insertGetId(array $values, $sequence = null)
    {
        return $this->connection->transaction(function () use ($values, $sequence) {
            $this->projectLimit((int)($values['project_trash']??1)===1 ? 1 : 0);
            return parent::insertGetId($this->companyValues($values), $sequence);
        });
    }

    public function insertOrIgnore(array $values)
    {
        return $this->connection->transaction(function () use ($values) {
            $rows=$values && is_array(reset($values)) ? $values : [$values];
            $this->projectLimit(count(array_filter($rows,fn ($row)=>(int)($row['project_trash']??1)===1)));
            return parent::insertOrIgnore($this->insertValues($values));
        });
    }

    public function update(array $values)
    {
        return $this->connection->transaction(function () use ($values) {
            $context=app(CompanyContext::class); $source=CompanyTables::source($this->from);
            if ($context->constrained() && $source && in_array($source[0],['users','roles','projects'])) {
                $this->connection->table('companies')->where('id',$context->id)->lockForUpdate()->first();
            }
            if ($context->constrained() && $source && $source[0]==='projects' && isset($values['project_trash']) && (int)$values['project_trash']===1) {
                $this->projectLimit((clone $this)->where('project_trash','<>',1)->count());
            }
            $this->protectAdministrators($values);
            return parent::update($this->companyValues($values));
        });
    }

    public function delete($id=null)
    {
        return $this->connection->transaction(function () use ($id) {
            if ($id!==null) { $this->where($this->from.'.id','=',$id); }
            $context=app(CompanyContext::class);$source=CompanyTables::source($this->from);
            if ($context->constrained() && $source && in_array($source[0],['users','roles'])) {
                $this->connection->table('companies')->where('id',$context->id)->lockForUpdate()->first();
                $this->protectAdministrators($source[0]==='users' ? ['user_status'=>0] : ['role_status'=>0]);
            }
            return parent::delete();
        });
    }

    private function protectAdministrators(array $values): void
    {
        $context=app(CompanyContext::class);
        if (!$context->constrained()) { return; }
        $source=CompanyTables::source($this->from);
        if (!$source) { return; }
        if ($source[0]==='roles' && isset($values['role_status']) && (int)$values['role_status']!==1
            && (clone $this)->where('is_company_admin',true)->exists()) {
            throw ValidationException::withMessages(['role_status'=>'The company administrator role must remain active.']);
        }
        if ($source[0]!=='users') { return; }
        $sensitive=array_intersect(array_keys($values),['user_password','user_role','user_status','user_email','user_lname']);
        if ($sensitive && \Auth::check() && !\Auth::user()->is_platform_admin && (clone $this)->where('is_platform_admin',true)->exists()) { abort(403); }
        if (!isset($values['user_role']) && !isset($values['user_status'])) { return; }
        $adminRoles=$this->connection->table('roles')->where('is_company_admin',true)->pluck('role_id')->all();
        $removing=(isset($values['user_status']) && (int)$values['user_status']!==1)
            || (isset($values['user_role']) && !in_array((int)$values['user_role'],array_map('intval',$adminRoles),true));
        if ($removing) {
            $targets=(clone $this)->pluck('user_id')->all();
            if ($this->connection->table('users')->whereIn('user_role',$adminRoles)->where('user_status',1)->whereIn('user_id',$targets)->exists()
                && !$this->connection->table('users')->whereIn('user_role',$adminRoles)->where('user_status',1)->whereNotIn('user_id',$targets)->exists()) {
                throw ValidationException::withMessages(['user_role'=>'Keep at least one active company administrator.']);
            }
        }
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        // No existing workflow needs tenant upserts. Avoid conflicts on another company's unique key.
        if (CompanyTables::source($this->from) && app(CompanyContext::class)->constrained()) { abort(403); }
        return parent::upsert($values, $uniqueBy, $update);
    }

    public function insertUsing(array $columns, $query)
    {
        if (CompanyTables::source($this->from) && app(CompanyContext::class)->constrained()) { abort(403); }
        return parent::insertUsing($columns, $query);
    }

    public function insertOrIgnoreUsing(array $columns, $query)
    {
        if (CompanyTables::source($this->from) && app(CompanyContext::class)->constrained()) { abort(403); }
        return parent::insertOrIgnoreUsing($columns, $query);
    }

    public function truncate()
    {
        if (app(CompanyContext::class)->constrained()) { abort(403); }
        return parent::truncate();
    }
}
