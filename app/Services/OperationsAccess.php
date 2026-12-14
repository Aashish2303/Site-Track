<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;

/** Capabilities are editable per company; finance still has a role-level boundary. */
class OperationsAccess
{
    public const DEFINITIONS = [
        'wage_statement' => [10, 'Explain wage balances', ['md','qms','accounts']],
        'material_transfers' => [24, 'View site transfers', ['md','engineer','incharge','sales','qms','accounts']],
        'dispatch_transfer' => [24, 'Dispatch site transfers', ['md','engineer','incharge','qms']],
        'receive_transfer' => [24, 'Receive site transfers', ['md','engineer','incharge','qms']],
        'day_close' => [3, 'Review day-end exceptions', ['md','engineer','incharge','qms','accounts']],
        'record_day_close' => [3, 'Record day-end review', ['md','engineer','incharge','qms']],
        'client_changes' => [5, 'View client changes', ['md','engineer','incharge','qms','accounts']],
        'record_client_change' => [5, 'Record proposed client changes', ['md','engineer','incharge','qms']],
        'review_client_change' => [5, 'Record client approval and price changes', ['md','qms']],
        'measurements' => [5, 'View measurement book', ['md','engineer','incharge','qms','accounts']],
        'record_measurement' => [5, 'Record measurements', ['md','engineer','incharge','qms']],
        'approve_measurement' => [5, 'Independently approve measurements', ['md','qms']],
        'ra_bills' => [19, 'View RA bill drafts', ['md','qms','accounts']],
        'create_ra_bill' => [19, 'Prepare RA bill drafts', ['md','qms','accounts']],
        'issue_ra_bill' => [19, 'Independently approve RA bills', ['md','qms','accounts']],
        'accountant_close' => [19, 'Review and export weekly accounts', ['md','qms','accounts']],
        'close_accountant_week' => [19, 'Record weekly accounts review', ['md','qms','accounts']],
    ];

    public const FINANCIAL = ['wage_statement','review_client_change','ra_bills','create_ra_bill','issue_ra_bill','accountant_close','close_accountant_week'];

    public static function finance(): bool
    {
        $user = Auth::user();
        return $user && ($user->isCompanyAdmin() || in_array($user->role?->role_key, ['md','qms','accounts'], true));
    }

    public static function defaultGrant(string $role, string $slug): ?bool
    {
        $key = substr($slug, 5);
        return isset(self::DEFINITIONS[$key]) ? ($role === 'admin' || in_array($role, self::DEFINITIONS[$key][2], true)) : null;
    }

    public static function can(string $key): bool
    {
        return (!in_array($key, self::FINANCIAL, true) || self::finance()) && WorkflowAccess::can('user.'.$key);
    }

    public static function require(string $key): void
    {
        abort_unless(self::can($key), 403);
        abort_unless(app(OperationsSchema::class)->ready(), 503, 'The operations update needs activation.');
    }
}
