<?php

namespace App\Http\Controllers;

use DataTables;
use Carbon\Carbon;
use App\Models\Customers;
use App\Models\CsrDocuments;
use Illuminate\Http\Request;

/**
 * Step 10: dashboard monitoring table of the CSRs received for review (annual review).
 *
 *   Date Received       csr_documents.date_applied (created_at when it can't be read as a date)
 *   Last Review Date    the QAS Head's final approval: csr_approvals approval_level 2, Approved, latest acted_at.
 *                       Done CSRs completed before approver tracking: the review date (csr_evidences.date_reviewed).
 *   Next Annual Review  (Last Review Date, else Date Received) + 1 year
 *   Days Remaining      Next Annual Review - today (app timezone); negative = overdue
 *
 * Rows: every non-deleted CSR except Cancelled and Obsolete (a Done row replaced by a newer Done revision of the same document),
 * so each document is listed once with its current revision.
 * Red row: Days Remaining <= config('csr.annual_review_warning_days') (default 30). Red row + "Overdue" label: date passed.
 */
class CsrMonitoringController extends Controller
{
    const FLAG_OVERDUE = 'overdue';
    const FLAG_DUE_SOON = 'due_soon';
    const FLAG_OK = 'ok';
    const FLAG_NO_DATE = 'no_date';

    // Sort keys for rows without a date: listed after every dated row in ascending order
    const NO_DATE_SORT = '9999-12-31';
    const NO_DAYS_SORT = 999999;

    // csr_approvals values of the QAS Head's final approval (CsrDocumentController::STEP_QAS_HEAD / APPROVAL_APPROVED)
    const QAS_HEAD_LEVEL = '2';
    const APPROVAL_APPROVED = '1';

    public function viewCsrMonitoring(Request $request){
        if (!session('global_user')) {
            return response()->json(['message' => 'Your session has expired. Please log in again.'], 401);
        }

        $warningDays = $this->getWarningDays();
        $today = Carbon::today(config('app.timezone'));

        $query = CsrDocuments::with(['customer_info', 'approvals_info', 'review_info'])
            ->whereNull('csr_documents.deleted_at')
            ->where('csr_documents.status', '<>', CsrDocuments::STATUS_CANCELLED)
            ->withoutObsolete();

        // Status filter: one of the listed statuses only
        $status = (int) $request->input('status');
        if (isset($this->getStatusOptions()[$status])) {
            $query->where('csr_documents.status', $status);
        }

        $customer = $request->input('customer');
        if ($customer !== null && $customer !== '') {
            $query->where('csr_documents.customer_name', (string) $customer);
        }

        $rows = $query->get()->map(function ($csr) use ($today, $warningDays) {
            return $this->buildRow($csr, $today, $warningDays);
        });

        // Due soon only: overdue rows included (both are red)
        if (filter_var($request->input('due_soon'), FILTER_VALIDATE_BOOLEAN)) {
            $rows = $rows->filter(function ($row) {
                return in_array($row['review_flag'], [self::FLAG_OVERDUE, self::FLAG_DUE_SOON], true);
            });
        }

        // Next Annual Review, earliest first (the table's default order is the same; the user can re-sort)
        $rows = $rows->sortBy('next_review_sort')->values();

        return DataTables::of($rows)
            ->addColumn('action', function ($row) {
                $url = route('csr_documents') . '?view=' . (int) $row['id'];

                return "<center><a href='{$url}' class='btn btn-info btn-sm' title='View details'><i class='fa-solid fa-eye'></i></a></center>";
            })
            ->rawColumns(['action', 'csr_label', 'status_label', 'days_remaining_label'])
            ->make(true);
    }

    // Filter dropdowns: statuses, customers that have CSRs ({ id, text } for Select2), and the warning threshold
    public function getCsrMonitoringFilters(Request $request){
        if (!session('global_user')) {
            return response()->json(['message' => 'Your session has expired. Please log in again.'], 401);
        }

        $statuses = [];
        foreach ($this->getStatusOptions() as $id => $text) {
            $statuses[] = ['id' => $id, 'text' => $text];
        }

        $customerIds = CsrDocuments::whereNull('deleted_at')
            ->whereNotNull('customer_name')
            ->distinct()
            ->pluck('customer_name')
            ->all();

        $customers = Customers::whereIn('id', $customerIds)
            ->orderBy('customer_name')
            ->get(['id', 'customer_name'])
            ->map(function ($customer) {
                return ['id' => $customer->id, 'text' => $customer->customer_name];
            })
            ->values();

        return response()->json([
            'statuses' => $statuses,
            'customers' => $customers,
            'warning_days' => $this->getWarningDays(),
        ]);
    }

    private function buildRow($csr, Carbon $today, $warningDays){
        $received = $this->parseDate($csr->date_applied) ?? $this->parseDate($csr->created_at);
        $lastReview = $this->getLastReviewDate($csr);
        $base = $lastReview ?? $received;
        // Feb 29 + 1 year = Feb 28 (no overflow into March)
        $nextReview = $base ? $base->copy()->addYearNoOverflow() : null;
        $daysRemaining = $nextReview ? (int) $today->diffInDays($nextReview, false) : null;

        if ($daysRemaining === null) {
            $flag = self::FLAG_NO_DATE;
        } else if ($daysRemaining < 0) {
            $flag = self::FLAG_OVERDUE;
        } else if ($daysRemaining <= $warningDays) {
            $flag = self::FLAG_DUE_SOON;
        } else {
            $flag = self::FLAG_OK;
        }

        $statusText = CsrDocuments::STATUS_LABELS[(int) $csr->status] ?? 'N/A';

        return [
            'id' => $csr->id,
            // Plain values (searchable)
            'control_no' => $csr->control_no,
            'document_no' => $csr->document_no,
            'document_title' => $csr->document_title,
            'customer_name' => optional($csr->customer_info)->customer_name ?? 'N/A',
            'status_text' => $statusText,
            // Display values
            'csr_label' => '<strong>' . e($csr->control_no ?? 'N/A') . '</strong><br>'
                . e(($csr->document_no ?? 'N/A') . ' Rev ' . ($csr->revision_no ?? 'N/A'))
                . '<br><small class="text-muted">' . e($csr->document_title ?? '') . '</small>',
            'status_label' => "<span class='badge rounded-pill " . $this->getStatusBadge((int) $csr->status) . "'>" . e($statusText) . '</span>',
            'date_received' => $this->formatDate($received),
            'last_review_date' => $lastReview ? $this->formatDate($lastReview) : 'Not yet reviewed',
            'next_review_date' => $this->formatDate($nextReview),
            'days_remaining_label' => $this->getDaysRemainingLabel($daysRemaining, $flag),
            // Sort keys
            'date_received_sort' => $received ? $received->toDateString() : self::NO_DATE_SORT,
            'last_review_sort' => $lastReview ? $lastReview->toDateString() : self::NO_DATE_SORT,
            'next_review_sort' => $nextReview ? $nextReview->toDateString() : self::NO_DATE_SORT,
            'days_remaining_sort' => $daysRemaining ?? self::NO_DAYS_SORT,
            'days_remaining' => $daysRemaining,
            'review_flag' => $flag,
        ];
    }

    // QAS Head final approval date; for Done CSRs from before approver tracking, the review date; else null
    private function getLastReviewDate($csr){
        $finalApproval = $csr->approvals_info
            ->filter(function ($approval) {
                return (string) $approval->approval_level === self::QAS_HEAD_LEVEL
                    && (string) $approval->status === self::APPROVAL_APPROVED
                    && !empty($approval->acted_at);
            })
            ->sortByDesc('acted_at')
            ->first();

        if ($finalApproval) {
            return $this->parseDate($finalApproval->acted_at);
        }

        if ((int) $csr->status === CsrDocuments::STATUS_DONE) {
            return $this->parseDate(optional($csr->review_info)->date_reviewed);
        }

        return null;
    }

    private function getDaysRemainingLabel($daysRemaining, $flag){
        if ($daysRemaining === null) {
            return 'N/A';
        }

        if ($flag === self::FLAG_OVERDUE) {
            $days = abs($daysRemaining);
            return "<span class='badge rounded-pill bg-danger'>Overdue</span> <span class='text-danger font-weight-bold'>{$days} day(s) ago</span>";
        }

        if ($flag === self::FLAG_DUE_SOON) {
            return "<span class='text-danger font-weight-bold'>{$daysRemaining} day(s)</span>";
        }

        return "{$daysRemaining} day(s)";
    }

    // Same colors as the CSR list badges (CsrDocumentController::viewCsrDocumentInfo)
    private function getStatusBadge($status){
        $badges = [
            CsrDocuments::STATUS_PENDING => 'bg-info',
            CsrDocuments::STATUS_FOR_QAS_REVIEW => 'bg-indigo',
            CsrDocuments::STATUS_FOR_SCM_APPROVAL => 'bg-purple',
            CsrDocuments::STATUS_FOR_REVIEW => 'bg-primary',
            CsrDocuments::STATUS_FOR_APPROVAL => 'bg-warning',
            CsrDocuments::STATUS_DISAPPROVED => 'bg-danger',
            CsrDocuments::STATUS_DONE => 'bg-success',
        ];

        return $badges[$status] ?? 'bg-secondary';
    }

    // Every status except Cancelled (Cancelled CSRs are not monitored)
    private function getStatusOptions(){
        $options = CsrDocuments::STATUS_LABELS;
        unset($options[CsrDocuments::STATUS_CANCELLED]);

        return $options;
    }

    private function getWarningDays(){
        return max(0, (int) config('csr.annual_review_warning_days', 30));
    }

    // Start of day in the app timezone, or null when empty / not a date
    private function parseDate($value){
        if ($value === null || trim((string) $value) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $value, config('app.timezone'))->startOfDay();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function formatDate($date){
        return $date ? $date->format('M j, Y') : 'N/A';
    }
}
