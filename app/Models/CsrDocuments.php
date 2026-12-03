<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Models\CsrAttachments;
use App\Models\Customers;
use App\Models\CsrEvidences;
use App\Models\YecEmailRecipients;
use App\Models\CsrApprovals;

class CsrDocuments extends Model
{
    use HasFactory;

    /**
     * csr_documents.status, in workflow order (realigned by migration 2026_12_03_100000; old -> new: 1->1, 2->4, 3->8, 4->5, 5->6, 6->7).
     * Always use these constants, never the bare numbers. The JS receives STATUS_CODES as CSR_STATUS (js_links.blade.php).
     */
    const STATUS_PENDING = 1;          // Steps 1-2: DCC prepares and uploads
    const STATUS_FOR_QAS_REVIEW = 2;   // Step 3: QAS Staff reviews / re-uploads the CSR Matrix
    const STATUS_FOR_SCM_APPROVAL = 3; // Step 4: SCM approves (-> 4) or disapproves (-> 2)
    const STATUS_FOR_REVIEW = 4;       // Steps 5-6: Review Staff
    const STATUS_FOR_APPROVAL = 5;     // Steps 7-8: Section Head, then QAS Head
    const STATUS_DISAPPROVED = 6;      // Returned to the Review Staff by the Section Head or QAS Head
    const STATUS_DONE = 7;             // Step 9
    const STATUS_CANCELLED = 8;

    const STATUS_LABELS = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_FOR_QAS_REVIEW => 'For QAS Review',
        self::STATUS_FOR_SCM_APPROVAL => 'For SCM Approval',
        self::STATUS_FOR_REVIEW => 'For Review',
        self::STATUS_FOR_APPROVAL => 'For Approval',
        self::STATUS_DISAPPROVED => 'Disapproved',
        self::STATUS_DONE => 'Done',
        self::STATUS_CANCELLED => 'Cancelled',
    ];

    // Same values by name, for the JS (CSR_STATUS.FOR_QAS_REVIEW etc.)
    const STATUS_CODES = [
        'PENDING' => self::STATUS_PENDING,
        'FOR_QAS_REVIEW' => self::STATUS_FOR_QAS_REVIEW,
        'FOR_SCM_APPROVAL' => self::STATUS_FOR_SCM_APPROVAL,
        'FOR_REVIEW' => self::STATUS_FOR_REVIEW,
        'FOR_APPROVAL' => self::STATUS_FOR_APPROVAL,
        'DISAPPROVED' => self::STATUS_DISAPPROVED,
        'DONE' => self::STATUS_DONE,
        'CANCELLED' => self::STATUS_CANCELLED,
    ];

    // Overdue: the Review Staff must act at For Review and Disapproved
    const OVERDUE_STATUSES = [self::STATUS_FOR_REVIEW, self::STATUS_DISAPPROVED];

    /**
     * The only overdue rule (the csr:notify-overdue emails and the dashboard count both use it, so they can't disagree):
     *   status For Review or Disapproved AND review_due_date (DATE) earlier than today, today taken in the app timezone (config/app.php),
     *   not MySQL's CURDATE() (the database server may use another timezone).
     * Overdue from the day AFTER the due date; a NULL due date is never overdue.
     * Returns [sql, bindings] for whereRaw() or a SUM(CASE WHEN ...) in a grouped query.
     */
    public static function overdueCondition($table = 'csr_documents'){
        $statuses = implode(',', array_map('intval', self::OVERDUE_STATUSES));

        return [
            "{$table}.status IN ({$statuses}) AND {$table}.review_due_date IS NOT NULL AND {$table}.review_due_date < ?",
            [self::overdueToday()],
        ];
    }

    // Today's date (Y-m-d) in the app timezone
    public static function overdueToday(){
        return \Carbon\Carbon::today(config('app.timezone'))->toDateString();
    }

    // CsrDocuments::overdue(): rows matching overdueCondition() (soft-deleted rows are excluded by the caller, as everywhere)
    public function scopeOverdue($query){
        list($sql, $bindings) = self::overdueCondition();

        return $query->whereRaw($sql, $bindings);
    }

    // Whole days past the due date (1 on the first overdue day); 0 when not past due
    public function getDaysOverdueAttribute(){
        if (empty($this->review_due_date)) {
            return 0;
        }

        $today = \Carbon\Carbon::today(config('app.timezone'));
        $due = \Carbon\Carbon::parse($this->review_due_date, config('app.timezone'))->startOfDay();

        return $due->lt($today) ? $due->diffInDays($today) : 0;
    }

    public function customer_info(){
        return $this->hasOne(Customers::class, 'id', 'customer_name');
    }

    public function pdf_attachment_info(){
        return $this->hasOne(CsrAttachments::class, 'csr_id', 'id')->where('file_type', 'pdf');
    }

    public function excel_attachment_info(){
        return $this->hasOne(CsrAttachments::class, 'csr_id', 'id')->where('file_type', 'excel');
    }

    public function prepared_by_info(){
        return $this->hasOne(User::class, 'id', 'prepared_by');
    }

    public function review_info(){
        return $this->hasOne(CsrEvidences::class, 'csr_id', 'id')->whereNull('deleted_at');
    }

    public function email_recipients_info(){
        return $this->belongsToMany(YecEmailRecipients::class, 'csr_email_recipients', 'csr_id', 'recipient_id');
    }

    // Originator (set on Add only)
    public function created_by_info(){
        return $this->hasOne(User::class, 'id', 'created_by');
    }

    // Every approval round, oldest first
    public function approvals_info(){
        return $this->hasMany(CsrApprovals::class, 'csr_id', 'id')->where('status', '!=', 3)->whereNull('deleted_at')->orderBy('round')->orderBy('approval_level');
    }

    // Step 3: CSR Matrix versions uploaded by QAS Staff (version 2, 3, ...; version 1 is the DCC file in csr_attachments)
    public function matrix_versions_info(){
        return $this->hasMany(CsrMatrixVersions::class, 'csr_id', 'id')->whereNull('deleted_at')->orderBy('version_no');
    }

    // Step 4: SCM submissions and decisions, oldest round first
    public function scm_approvals_info(){
        return $this->hasMany(CsrScmApprovals::class, 'csr_id', 'id')->whereNull('deleted_at')->orderBy('round');
    }

    // Activity log (Steps 3 and 4), newest first
    public function activity_logs_info(){
        return $this->hasMany(CsrActivityLogs::class, 'csr_id', 'id')->orderBy('id', 'desc');
    }

    /**
     * Not obsolete: every row except a Done row that has a newer Done row with the same document_no
     * (same rule as the Obsolete tab in CsrDocumentController::applyStatusTabFilter).
     */
    public function scopeWithoutObsolete($query){
        return $query->where(function ($outer) {
            $outer->where('csr_documents.status', '<>', self::STATUS_DONE)
                ->orWhereNotExists(function ($sub) {
                    $sub->select(\Illuminate\Support\Facades\DB::raw(1))
                        ->from('csr_documents as newer')
                        ->whereColumn('newer.document_no', 'csr_documents.document_no')
                        ->whereColumn('newer.id', '>', 'csr_documents.id')
                        ->where('newer.status', self::STATUS_DONE)
                        ->whereNull('newer.deleted_at');
                });
        });
    }

    /**
     * $csr->business_process_list: the business_process column as an array (trimmed, upper case, each once).
     * The column holds a comma-separated list without spaces, e.g. "TS,CN"; old CSRs hold one value ("TS"),
     * which is a list of one. SQL lookups use FIND_IN_SET(?, business_process), never LIKE.
     * Not in $appends: read it where needed.
     */
    public function getBusinessProcessListAttribute(){
        return array_values(array_unique(array_filter(array_map(function ($value) {
            return strtoupper(trim((string) $value));
        }, explode(',', (string) $this->business_process)), 'strlen')));
    }

}
