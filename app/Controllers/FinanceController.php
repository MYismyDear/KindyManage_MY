<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Database\DB;
use App\Http\Request;
use App\Http\Response;
use App\Http\View;
use App\Security\TenantContext;
use App\Services\FinanceService;
use App\Services\TenantAccessService;
use DomainException;

final class FinanceController
{
    public function index(Request $request): Response
    {
        $orgId = TenantContext::requireOrganizationId();
        $role = TenantContext::roleSlug();
        $students = TenantAccessService::authorizedStudentsForCurrentUser();
        $sIds = array_column($students, 'id');

        $fees = [];
        $receipts = [];
        if (!empty($sIds)) {
            $ph = implode(',', array_fill(0, count($sIds), '?'));
            $fees = DB::fetchAll(
                "SELECT sf.*, s.full_name AS student_name, s.student_code, fc.name_en, fc.name_zh
                 FROM student_fees sf
                 INNER JOIN students s ON s.id = sf.student_id
                 INNER JOIN fee_categories fc ON fc.id = sf.fee_category_id
                 WHERE sf.organization_id = ? AND sf.student_id IN ({$ph})
                 ORDER BY sf.due_date DESC, sf.id DESC LIMIT 60",
                array_merge([$orgId], $sIds)
            );
            $receipts = DB::fetchAll(
                "SELECT r.receipt_number, r.issued_at, p.amount, p.payment_method, p.reference_no, s.full_name AS student_name, sf.title
                 FROM receipts r
                 INNER JOIN payments p ON p.id = r.payment_id
                 INNER JOIN student_fees sf ON sf.id = p.student_fee_id
                 INNER JOIN students s ON s.id = sf.student_id
                 WHERE r.organization_id = ? AND sf.student_id IN ({$ph})
                 ORDER BY r.issued_at DESC LIMIT 40",
                array_merge([$orgId], $sIds)
            );
        }

        $categories = DB::fetchAll('SELECT * FROM fee_categories WHERE organization_id = :o ORDER BY name_en ASC', ['o' => $orgId]);

        return Response::html(View::render('finance/index', [
            'title' => t('finance.title'),
            'role' => $role,
            'students' => $students,
            'categories' => $categories,
            'fees' => $fees,
            'receipts' => $receipts,
        ]));
    }

    public function createCategory(Request $request): Response
    {
        try {
            FinanceService::createCategory(TenantContext::requireOrganizationId(), TenantContext::userId(), $request->all());
            View::flash('success', 'Fee category created.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/finance');
    }

    public function assignFee(Request $request): Response
    {
        try {
            FinanceService::assignFee(TenantContext::requireOrganizationId(), TenantContext::userId(), $request->all());
            View::flash('success', 'Fee assigned to student.');
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/finance');
    }

    public function recordPayment(Request $request): Response
    {
        try {
            $res = FinanceService::recordPayment(TenantContext::requireOrganizationId(), TenantContext::userId(), $request->all());
            View::flash('success', 'Payment recorded. Receipt: ' . $res['receipt_number']);
        } catch (DomainException $e) {
            View::flash('danger', $e->getMessage());
        }
        return Response::redirect('/finance');
    }
}
