<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

/**
 * Activity log of Steps 3 (QAS Review) and 4 (SCM Approval): downloads, uploads, submits, approvals.
 * Rows are only ever added.
 */
class CsrActivityLogs extends Model
{
    use HasFactory;

    const ACTION_SUBMIT_TO_QAS = 'submit_to_qas';
    const ACTION_DOWNLOAD = 'download';
    const ACTION_UPLOAD = 'upload';
    const ACTION_SUBMIT_TO_SCM = 'submit_to_scm';
    const ACTION_SCM_APPROVE = 'scm_approve';
    const ACTION_SCM_DISAPPROVE = 'scm_disapprove';

    const ACTION_LABELS = [
        self::ACTION_SUBMIT_TO_QAS => 'Submitted to QAS Review',
        self::ACTION_DOWNLOAD => 'Downloaded',
        self::ACTION_UPLOAD => 'Uploaded',
        self::ACTION_SUBMIT_TO_SCM => 'Submitted for SCM Approval',
        self::ACTION_SCM_APPROVE => 'SCM Approved',
        self::ACTION_SCM_DISAPPROVE => 'SCM Disapproved',
    ];

    protected $appends = ['action_label'];

    // created_at in JSON as "Y-m-d H:i:s" (app timezone), like the other raw date columns shown in the modal
    protected function serializeDate(\DateTimeInterface $date){
        return $date->format('Y-m-d H:i:s');
    }

    public function getActionLabelAttribute(){
        return self::ACTION_LABELS[$this->action] ?? $this->action;
    }

    public function user_info(){
        return $this->hasOne(User::class, 'id', 'user_id');
    }

    /**
     * Adds one row. $extra: stage, file_ref, matrix_version_no, remarks.
     * Inside a transaction it is saved (or rolled back) together with the change it records.
     */
    public static function record($csrId, $action, $userId, array $extra = []){
        return self::insertGetId([
            'csr_id' => $csrId,
            'action' => $action,
            'stage' => $extra['stage'] ?? null,
            'user_id' => $userId,
            'file_ref' => $extra['file_ref'] ?? null,
            'matrix_version_no' => $extra['matrix_version_no'] ?? null,
            'remarks' => $extra['remarks'] ?? null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
