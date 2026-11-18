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

    // Overdue: the Review Staff must act at 2 (For Review) and 5 (Disapproved)
    const OVERDUE_STATUSES = [2, 5];

    /**
     * The only overdue rule (the csr:notify-overdue emails and the dashboard count both use it, so they can't disagree):
     *   status 2 or 5 AND review_due_date (DATE) earlier than today, today taken in the app timezone (config/app.php),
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
