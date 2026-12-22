<?php

declare(strict_types=1);

namespace App\Services;

use App\Database\DB;
use App\Security\AuditLogger;
use DomainException;

final class FinanceService
{
    public static function createCategory(int $organizationId, int $actorUserId, array $input): int
    {
        $nameEn = trim((string) ($input['name_en'] ?? ''));
        $nameZh = trim((string) ($input['name_zh'] ?? $nameEn));
        $cycle = (string) ($input['billing_cycle'] ?? 'monthly');
        $amount = max(0.0, (float) ($input['default_amount'] ?? 0));

        if ($nameEn === '' || !in_array($cycle, ['one_time', 'monthly', 'term', 'annual'], true)) {
            throw new DomainException(t('validation.required'));
        }

        $now = utc_now();
        $id = DB::insert(
            'INSERT INTO fee_categories (organization_id, name_en, name_zh, billing_cycle, default_amount, is_active, created_at, updated_at)
             VALUES (:oid, :ne, :nz, :bc, :amt, 1, :ca, :ua)',
            ['oid' => $organizationId, 'ne' => $nameEn, 'nz' => $nameZh, 'bc' => $cycle, 'amt' => $amount, 'ca' => $now, 'ua' => $now]
        );

        AuditLogger::log('finance.category_created', $organizationId, $actorUserId, 'fee_category', $id);
        return $id;
    }

    public static function assignFee(int $organizationId, int $actorUserId, array $input): int
    {
        $studentId = DB::assertPositiveInt($input['student_id'] ?? 0, 'student_id');
        $categoryId = DB::assertPositiveInt($input['fee_category_id'] ?? 0, 'fee_category_id');
        $title = trim((string) ($input['title'] ?? ''));
        $billingMonth = trim((string) ($input['billing_month'] ?? gmdate('Y-m')));
        $amount = max(0.01, (float) ($input['amount'] ?? 0));
        $discount = max(0.0, (float) ($input['discount_amount'] ?? 0));
        $dueDate = trim((string) ($input['due_date'] ?? gmdate('Y-m-d', time() + 14 * 86400)));
        $notes = trim((string) ($input['notes'] ?? ''));

        $student = DB::fetchOne('SELECT id FROM students WHERE id = :s AND organization_id = :o', ['s' => $studentId, 'o' => $organizationId]);
        $cat = DB::fetchOne('SELECT id, name_en FROM fee_categories WHERE id = :c AND organization_id = :o', ['c' => $categoryId, 'o' => $organizationId]);
        if ($student === null || $cat === null) {
            throw new DomainException(t('error.not_found'));
        }

        if ($discount > $amount) {
            throw new DomainException('Discount cannot exceed fee amount.');
        }

        if ($title === '') {
            $title = (string) $cat['name_en'] . ' (' . $billingMonth . ')';
        }

        $now = utc_now();
        $feeId = DB::insert(
            "INSERT INTO student_fees (organization_id, student_id, fee_category_id, title, billing_month, amount, discount_amount, paid_amount, due_date, status, notes, created_at, updated_at)
             VALUES (:oid, :sid, :cid, :title, :bm, :amt, :disc, 0.00, :due, 'unpaid', :notes, :ca, :ua)",
            [
                'oid' => $organizationId,
                'sid' => $studentId,
                'cid' => $categoryId,
                'title' => $title,
                'bm' => $billingMonth,
                'amt' => $amount,
                'disc' => $discount,
                'due' => $dueDate,
                'notes' => $notes !== '' ? $notes : null,
                'ca' => $now,
                'ua' => $now,
            ]
        );

        AuditLogger::log('finance.fee_assigned', $organizationId, $actorUserId, 'student_fee', $feeId, [
            'student_id' => $studentId,
            'net_amount' => round($amount - $discount, 2),
        ]);
        return $feeId;
    }

    /**
     * Records a payment (never stores card numbers) and generates an official receipt atomically.
     * @return array{payment_id:int,receipt_id:int,receipt_number:string}
     */
    public static function recordPayment(int $organizationId, int $actorUserId, array $input): array
    {
        $feeId = DB::assertPositiveInt($input['student_fee_id'] ?? 0, 'student_fee_id');
        $payAmount = round((float) ($input['amount'] ?? 0), 2);
        $method = trim((string) ($input['payment_method'] ?? 'bank_transfer'));
        $referenceNo = trim((string) ($input['reference_no'] ?? ''));
        $notes = trim((string) ($input['notes'] ?? ''));

        if ($payAmount <= 0) {
            throw new DomainException('Payment amount must be greater than zero.');
        }
        if (!in_array($method, ['cash', 'bank_transfer', 'duitnow_qr', 'fpx_manual', 'cheque'], true)) {
            throw new DomainException('Invalid payment method.');
        }

        $fee = DB::fetchOne(
            'SELECT * FROM student_fees WHERE id = :id AND organization_id = :oid LIMIT 1',
            ['id' => $feeId, 'oid' => $organizationId]
        );
        if ($fee === null || $fee['status'] === 'cancelled') {
            throw new DomainException(t('error.not_found'));
        }

        $netTotal = round((float) $fee['amount'] - (float) $fee['discount_amount'], 2);
        $alreadyPaid = round((float) $fee['paid_amount'], 2);
        $remaining = round($netTotal - $alreadyPaid, 2);

        if ($payAmount > $remaining + 0.001) {
            throw new DomainException('Payment exceeds remaining balance (' . format_myr($remaining) . ').');
        }

        $now = utc_now();
        $receiptNumber = sprintf('RCPT-%d-%s-%s', $organizationId, gmdate('Ymd'), strtoupper(bin2hex(random_bytes(3))));

        $res = DB::transaction(static function () use ($organizationId, $actorUserId, $feeId, $payAmount, $method, $referenceNo, $notes, $alreadyPaid, $netTotal, $now, $receiptNumber): array {
            $paymentId = DB::insert(
                'INSERT INTO payments (organization_id, student_fee_id, amount, payment_method, reference_no, recorded_by, notes, paid_at, created_at)
                 VALUES (:oid, :fid, :amt, :method, :ref, :rb, :notes, :pa, :ca)',
                [
                    'oid' => $organizationId,
                    'fid' => $feeId,
                    'amt' => $payAmount,
                    'method' => $method,
                    'ref' => $referenceNo !== '' ? $referenceNo : null,
                    'rb' => $actorUserId,
                    'notes' => $notes !== '' ? $notes : null,
                    'pa' => $now,
                    'ca' => $now,
                ]
            );

            $newPaid = round($alreadyPaid + $payAmount, 2);
            $newStatus = $newPaid >= $netTotal - 0.001 ? 'paid' : 'partial';

            DB::execute(
                'UPDATE student_fees SET paid_amount = :paid, status = :st, updated_at = :ua WHERE id = :id AND organization_id = :oid',
                ['paid' => $newPaid, 'st' => $newStatus, 'ua' => $now, 'id' => $feeId, 'oid' => $organizationId]
            );

            $receiptId = DB::insert(
                'INSERT INTO receipts (organization_id, payment_id, receipt_number, issued_at) VALUES (:oid, :pid, :num, :ts)',
                ['oid' => $organizationId, 'pid' => $paymentId, 'num' => $receiptNumber, 'ts' => $now]
            );

            return ['payment_id' => $paymentId, 'receipt_id' => $receiptId, 'receipt_number' => $receiptNumber];
        });

        AuditLogger::log('finance.payment_recorded', $organizationId, $actorUserId, 'payment', $res['payment_id'], [
            'student_fee_id' => $feeId,
            'amount' => $payAmount,
            'receipt_number' => $receiptNumber,
        ]);

        return $res;
    }

    public static function markOverdueFees(?int $organizationId = null): int
    {
        $today = gmdate('Y-m-d');
        if ($organizationId !== null) {
            return DB::execute(
                "UPDATE student_fees SET status = 'overdue', updated_at = :ua
                 WHERE organization_id = :oid AND due_date < :today AND status IN ('unpaid', 'partial')",
                ['ua' => utc_now(), 'oid' => $organizationId, 'today' => $today]
            );
        }

        return DB::execute(
            "UPDATE student_fees SET status = 'overdue', updated_at = :ua
             WHERE due_date < :today AND status IN ('unpaid', 'partial')",
            ['ua' => utc_now(), 'today' => $today]
        );
    }
}
