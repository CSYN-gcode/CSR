<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

/**
 * Step 4: one row per submission to SCM (round 1, 2, ...). Kept apart from csr_approvals on purpose:
 * the Section Head / QAS Head logic reads every csr_approvals row of a CSR.
 *   status: 0 - Pending, 1 - Approved, 2 - Disapproved
 *   matrix_version_no: the CSR Matrix version that was submitted (1 = the DCC file)
 */
class CsrScmApprovals extends Model
{
    use HasFactory;

    const STATUS_PENDING = 0;
    const STATUS_APPROVED = 1;
    const STATUS_DISAPPROVED = 2;

    const STATUS_LABELS = [
        self::STATUS_PENDING => 'Pending',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_DISAPPROVED => 'Disapproved',
    ];

    public function submitted_by_info(){
        return $this->hasOne(User::class, 'id', 'submitted_by');
    }

    public function acted_by_info(){
        return $this->hasOne(User::class, 'id', 'acted_by');
    }
}
