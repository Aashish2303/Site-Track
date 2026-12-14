<?php

namespace App\Tenancy;

class CompanyTables
{
    public const KEYS = [
        'users'=>'user_id', 'roles'=>'role_id', 'role_permissions'=>'rpermission_id', 'settings'=>'settings_id',
        'projects'=>'project_id', 'project_boqs'=>'pboq_id', 'clients'=>'client_id',
        'daily_works'=>'dwork_id', 'daily_progress'=>'dprogress_id',
        'materials'=>'material_id', 'material_category'=>'mcategory_id', 'units'=>'unit_id', 'stocks'=>'stock_id',
        'assign_materials'=>'amaterial_id', 'return_materials'=>'rmaterial_id',
        'indents'=>'indent_id', 'indent_items'=>'iitem_id', 'indent_quotations'=>'iquote_id',
        'orders'=>'order_id', 'order_delivery'=>'odelivery_id',
        'labour_trackers'=>'ltracker_id', 'labour_workers'=>'lworker_id', 'category'=>'category_id',
        'issues'=>'issue_id', 'issue_category'=>'icategory_id', 'subcontractors'=>'subcontractor_id',
        'subcontractor_ledger'=>'sledger_id', 'vendors'=>'vendor_id', 'vendor_ledger'=>'vledger_id',
        'progress_reviews'=>'progress_id', 'progress_events'=>'id', 'progress_photos'=>'id',
        'ops_mutations'=>'id','ops_events'=>'id','ops_files'=>'id','attendance_events'=>'id','delivery_cases'=>'id',
        'material_transfers'=>'id','transfer_receipts'=>'id','site_material_movements'=>'id','client_changes'=>'id','measurements'=>'id',
        'ra_bills'=>'id','ra_bill_lines'=>'id','ra_bill_measurements'=>'id','site_expenses'=>'id','day_close_reviews'=>'id','accountant_reviews'=>'id',
        'site_material_usage'=>'id', 'labour_payments'=>'id', 'company_events'=>'id',
    ];

    public const REFERENCES = [
        'ops_mutations'=>['actor_id'=>'users'], 'ops_events'=>['project_id'=>'projects','actor_id'=>'users'],
        'ops_files'=>['project_id'=>'projects','created_by'=>'users'],
        'attendance_events'=>['project_id'=>'projects','tracker_id'=>'labour_trackers','actor_id'=>'users'],
        'delivery_cases'=>['order_id'=>'orders','delivery_id'=>'order_delivery','created_by'=>'users'],
        'material_transfers'=>['from_project_id'=>'projects','to_project_id'=>'projects','material_id'=>'materials','unit_id'=>'units','created_by'=>'users'],
        'transfer_receipts'=>['project_id'=>'projects','transfer_id'=>'material_transfers','created_by'=>'users'],
        'site_material_movements'=>['project_id'=>'projects','material_id'=>'materials','unit_id'=>'units','transfer_id'=>'material_transfers','receipt_id'=>'transfer_receipts','created_by'=>'users'],
        'client_changes'=>['project_id'=>'projects','boq_id'=>'project_boqs','created_by'=>'users','reviewed_by'=>'users'],
        'measurements'=>['project_id'=>'projects','boq_id'=>'project_boqs','created_by'=>'users','reviewed_by'=>'users'],
        'ra_bills'=>['project_id'=>'projects','created_by'=>'users','issued_by'=>'users'],
        'ra_bill_lines'=>['bill_id'=>'ra_bills','boq_id'=>'project_boqs'],
        'ra_bill_measurements'=>['bill_id'=>'ra_bills','measurement_id'=>'measurements','reserved_measurement_id'=>'measurements'],
        'site_expenses'=>['project_id'=>'projects','created_by'=>'users'],
        'day_close_reviews'=>['project_id'=>'projects','created_by'=>'users'],
        'accountant_reviews'=>['project_id'=>'projects','created_by'=>'users'],
        'users'=>['user_role'=>'roles'], 'role_permissions'=>['rpermission_role'=>'roles'],
        'projects'=>['project_client'=>'clients','project_engineer'=>'users'],
        'project_boqs'=>['pboq_project'=>'projects'],
        'daily_works'=>['dwork_project'=>'projects','dwork_category'=>'category','dwork_subcontractor'=>'subcontractors','dwork_incharge'=>'users'],
        'daily_progress'=>['dprogress_project'=>'projects','dprogress_category'=>'category','dprogress_boq'=>'project_boqs','dprogress_subcontractor'=>'subcontractors','dprogress_incharge'=>'users'],
        'materials'=>['material_category'=>'material_category','material_unit'=>'units'],
        'stocks'=>['stock_material'=>'materials'],
        'assign_materials'=>['amaterial_project'=>'projects','amaterial_category'=>'material_category','amaterial_material'=>'materials','amaterial_unit'=>'units'],
        'return_materials'=>['rmaterial_project'=>'projects','rmaterial_category'=>'material_category','rmaterial_material'=>'materials','rmaterial_unit'=>'units'],
        'indents'=>['indent_project'=>'projects','indent_engineer'=>'users'],
        'indent_items'=>['iitem_indent'=>'indents','iitem_category'=>'category','iitem_unit'=>'units'],
        'indent_quotations'=>['iquote_indent'=>'indents','iquote_vendor'=>'vendors'],
        'orders'=>['order_vendor'=>'vendors','order_material'=>'materials','order_unit'=>'units'],
        'order_delivery'=>['odelivery_order'=>'orders','replacement_case_id'=>'delivery_cases'],
        'labour_trackers'=>['ltracker_project'=>'projects','ltracker_subcontractor'=>'subcontractors','ltracker_incharge'=>'users'],
        'labour_workers'=>['lworker_tracker'=>'labour_trackers','lworker_category'=>'category'],
        'issues'=>['issue_project'=>'projects','issue_category'=>'issue_category','issue_assign'=>'users'],
        'vendors'=>['vendor_category'=>'material_category'],
        'subcontractor_ledger'=>['sledger_project'=>'projects','sledger_subcontractor'=>'subcontractors'],
        'vendor_ledger'=>['vledger_project'=>'projects','vledger_vendor'=>'vendors'],
        'progress_reviews'=>['progress_id'=>'daily_progress','reviewer_id'=>'users'],
        'progress_events'=>['progress_id'=>'daily_progress','actor_id'=>'users'],
        'progress_photos'=>['progress_id'=>'daily_progress','uploaded_by'=>'users'],
        'site_material_usage'=>['project_id'=>'projects','material_id'=>'materials','unit_id'=>'units','created_by'=>'users'],
        'labour_payments'=>['project_id'=>'projects','subcontractor_id'=>'subcontractors','category_id'=>'category','created_by'=>'users'],
    ];

    public static function source(mixed $source): ?array
    {
        if (!is_string($source) || !preg_match('/\A([a-z_]+)(?:\s+(?:as\s+)?([a-z_]+))?\z/i', $source, $m)) { return null; }
        return isset(self::KEYS[$m[1]]) ? [$m[1], $m[2] ?? $m[1]] : null;
    }
}
