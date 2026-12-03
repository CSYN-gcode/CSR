<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;

/**
 * Step 3: one row per CSR Matrix (Excel) uploaded by QAS Staff. Never overwritten or deleted on a new upload.
 * version_no starts at 2: version 1 is always the DCC-uploaded CSR Matrix (csr_attachments, file_type 'excel').
 */
class CsrMatrixVersions extends Model
{
    use HasFactory;

    // Version number of the DCC-uploaded CSR Matrix (csr_attachments)
    const DCC_VERSION_NO = 1;

    public function uploaded_by_info(){
        return $this->hasOne(User::class, 'id', 'uploaded_by');
    }
}
