<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

class CsrApprovals extends Model
{
    use HasFactory;

    // approval_level: 1 - Section Head, 2 - QAS Head (the step 2 row is created only after step 1 is approved)
    // status: 0 - Pending, 1 - Approved, 2 - Disapproved
    // round: approval round, shown as "Approval Rev." (not the CSR's document revision_no)
    protected $fillable = ['csr_id', 'round', 'approval_level', 'assigned_user_id', 'status', 'acted_by', 'acted_at', 'remarks', 'created_by', 'last_updated_by'];

    // The only approval_level -> label mapping (modal Approvers table, list badge, emails)
    const POSITION_LABELS = [
        '1' => 'Section Head',
        '2' => 'QAS Head',
    ];

    protected $appends = ['position_label'];

    public function getPositionLabelAttribute(){
        return self::POSITION_LABELS[(string) $this->approval_level] ?? 'N/A';
    }

    public function assigned_user_info(){
        return $this->hasOne(User::class, 'id', 'assigned_user_id');
    }

    public function acted_by_info(){
        return $this->hasOne(User::class, 'id', 'acted_by');
    }
}
