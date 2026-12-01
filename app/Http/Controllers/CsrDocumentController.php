<?php

namespace App\Http\Controllers;

use DataTables;
use App\Models\User;
use App\Models\Customers;
use App\Models\CsrDocuments;
use App\Models\CsrAttachments;
use App\Models\CsrEvidences;
use App\Models\CsrEvidenceFiles;
use App\Models\CsrApprovals;
use App\Models\YecEmailRecipients;
use App\Support\CsrMailHelpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

use Maatwebsite\Excel\Facades\Excel;
// use App\Exports\ExportCsrDocument;
use Illuminate\Support\Facades\Cache;

class CsrDocumentController extends Controller
{
    // Email recipients, section groups and approval display helpers, shared with the csr:notify-overdue command
    use CsrMailHelpers;

    // csr_approvals.approval_level
    const STEP_SECTION_HEAD = '1';
    const STEP_QAS_HEAD = '2';

    // csr_approvals.status
    const APPROVAL_PENDING = '0';
    const APPROVAL_APPROVED = '1';
    const APPROVAL_DISAPPROVED = '2';

    // QAS Head step: active users with exactly this section AND position 3
    const QAS_HEAD_SECTION = 'QAD';

    // csr_documents.status
    const CSR_STATUS_LABELS = [1 => 'Pending', 2 => 'For Review', 3 => 'Cancelled', 4 => 'For Approval', 5 => 'Disapproved', 6 => 'Done'];

    // users.position allowed to change each part of the CSR modal (see getEditableParts)
    const DCC_PART_POSITIONS = [0, 1, 2, 3];
    const REVIEW_PART_POSITIONS = [0, 2];

    // csr_documents.status at which each part may be changed (see getEditableParts)
    const DCC_PART_STATUSES = [1];       // Pending
    const REVIEW_PART_STATUSES = [2, 5]; // For Review; Disapproved (the Review Staff updates the review, then resubmits 5 -> 4)

    const NO_SECTION_HEAD_MESSAGE = 'No Section Head found for this business process';

    // Screen labels of the uploaded files (also used in the validation messages)
    const LABEL_DCC_PDF = 'CSR Manual - DCC (PDF)';
    const LABEL_DCC_EXCEL = 'CSR Matrix - DCC (Excel)';
    const LABEL_REVIEW_PDF = 'Training Records - Review (PDF)';
    const LABEL_REVIEW_EXCEL = 'CSR Matrix - Review (Excel)';

    // Review files required on Save Review (a new upload or the file already saved) and before a resubmit (5 -> 4).
    // csr_evidence_files.file_type => [input name, label]
    const REVIEW_REQUIRED_FILES = [
        'pdf'   => ['input' => 'review_pdf_attachment',   'label' => self::LABEL_REVIEW_PDF],
        'excel' => ['input' => 'review_excel_attachment', 'label' => self::LABEL_REVIEW_EXCEL],
    ];

    // Upload rules shared by the QAS DCC and Review Staff parts (10 MB = 10240 KB)
    private function pdfUploadRules(){
        return ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:10240'];
    }

    private function excelUploadRules(){
        return [
            'nullable',
            'file',
            'mimes:xlsx,xls',
            'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel',
            'max:10240',
        ];
    }

    // Validation messages for one upload input, e.g. uploadMessages('excel_attachment', self::LABEL_DCC_EXCEL, 'an Excel file (.xlsx or .xls)')
    private function uploadMessages($input, $label, $typeText){
        return [
            "{$input}.uploaded"  => "The {$label} failed to upload. It may be larger than the server allows.",
            "{$input}.file"      => "The {$label} must be a file.",
            "{$input}.mimes"     => "The {$label} must be {$typeText}.",
            "{$input}.mimetypes" => "The {$label} must be {$typeText}.",
            "{$input}.max"       => "The {$label} may not be larger than 10 MB.",
        ];
    }

    private function actionButton($class, $icon, $id, $extraClass = '', $approval = false, $remarks = ''){
        $remarksSafe = htmlspecialchars($remarks, ENT_QUOTES, 'UTF-8');
        return "<button class='btn {$class} btn-sm {$extraClass}' data-id='{$id}' data-approval='{$approval}' data-remarks=\"{$remarksSafe}\">
                    <i class='fa-solid {$icon}'></i>
                </button>";
    }

    /**
     * Tab filter for the CSR list (calculated, not stored):
     *   pending  - every status except 6 (Done), including 3 (Cancelled)
     *   active   - status 6 rows with no newer status 6 row for the same document_no
     *   obsolete - status 6 rows that have a newer status 6 row for the same document_no
     * "Newer" = higher id. rev_no is never compared.
     * A NULL document_no never matches "newer.document_no = csr_documents.document_no",
     * so those rows are always Active once Done.
     */
    private function applyStatusTabFilter($query, $tab){
        $newerCompletedRevision = function ($sub) {
            $sub->select(DB::raw(1))
                ->from('csr_documents as newer')
                ->whereColumn('newer.document_no', 'csr_documents.document_no')
                ->whereColumn('newer.id', '>', 'csr_documents.id')
                ->where('newer.status', 6)
                ->whereNull('newer.deleted_at');
        };

        if ($tab === 'active') {
            $query->where('csr_documents.status', 6)->whereNotExists($newerCompletedRevision);
        } else if ($tab === 'obsolete') {
            $query->where('csr_documents.status', 6)->whereExists($newerCompletedRevision);
        } else { // pending (default, also for unknown values)
            $query->where('csr_documents.status', '<>', 6);
        }

        return $query;
    }

    /**
     * Extra list filter from the dashboard cards (csr_documents?tab=pending&filter=...), same rules as the card counts:
     *   pending_only - status 1 only (the Pending TAB also shows every other status except Done)
     *   overdue      - CsrDocuments::overdueCondition() (status 2 or 5, review due date before today); same rule as the overdue emails
     *   for_approval - status 4
     * Unknown or empty values: no extra filter.
     */
    private function applyListFilter($query, $filter){
        if ($filter === 'pending_only') {
            $query->where('csr_documents.status', 1);
        } else if ($filter === 'overdue') {
            $query->overdue();
        } else if ($filter === 'for_approval') {
            $query->where('csr_documents.status', 4);
        }

        return $query;
    }

    /**
     * Dashboard cards. One grouped query (conditional SUMs, no window functions), over every non-deleted CSR:
     * the CSR list shows every CSR to every position, so the counts do too. Overdue uses the same
     * CsrDocuments::overdueCondition() as the overdue emails and the list filter, so they can't disagree.
     */
    public function getCsrDashboardCounts(Request $request){
        if (!session('global_user')) {
            return response()->json(['message' => 'Your session has expired. Please log in again.'], 401);
        }

        list($overdueSql, $overdueBindings) = CsrDocuments::overdueCondition();

        $counts = DB::table('csr_documents')
            ->whereNull('csr_documents.deleted_at')
            ->selectRaw(
                'SUM(CASE WHEN csr_documents.status = 1 THEN 1 ELSE 0 END) AS pending_only, '
                . "SUM(CASE WHEN {$overdueSql} THEN 1 ELSE 0 END) AS overdue, "
                . 'SUM(CASE WHEN csr_documents.status = 4 THEN 1 ELSE 0 END) AS for_approval',
                $overdueBindings
            )
            ->first();

        // SUM over no rows is NULL
        return response()->json([
            'pending_only' => (int) optional($counts)->pending_only,
            'overdue' => (int) optional($counts)->overdue,
            'for_approval' => (int) optional($counts)->for_approval,
            'as_of' => CsrDocuments::overdueToday(),
        ]);
    }

    public function viewCsrDocumentInfo(Request $request){
        $globalUser = session('global_user');
        // $position = optional($globalUser)->position;
        // return $position;
        // $csr_details = CsrDocuments::with(['prepared_by_info'])->orderBy('id', 'DESC')->get();
        $csr_query = CsrDocuments::with(['customer_info','prepared_by_info','review_info','approvals_info.acted_by_info'])->whereNull('csr_documents.deleted_at');
        $csr_query = $this->applyStatusTabFilter($csr_query, $request->input('tab', 'pending'));
        $csr_details = $this->applyListFilter($csr_query, $request->input('filter'))->orderBy('csr_documents.id', 'DESC')->get();

        return DataTables::of($csr_details)
        ->addColumn('action', function($csr_details) use ($globalUser){
            $result = "";
            $result .= "<center>";

            $canManage  = $globalUser && in_array($globalUser->position, [0,1,2,3]);
            $canReviewCSR  = $globalUser->position == 0 || $globalUser->position == 2; //SuperAdmin & Reviewing Authority only is allowed

            $isActive   = $csr_details->status == 1;
            $isForReview = $csr_details->status == 2;
            $isDisabled = $csr_details->status == 3;
            $isForApproval = $csr_details->status == 4;
            $isDisapproved = $csr_details->status == 5;

            $id = $csr_details->id;

            if($isActive){
                if ($canManage) {
                    $result .= $this->actionButton('btn-secondary btnEdit', 'fa-pen-to-square', $id, 'mr-1');
                    $result .= $this->actionButton('btn-success btnFinalSubmit', 'fas fa-check-square', $id, 'mr-1');
                    $result .= $this->actionButton('btn-danger btnDisable', 'fa-ban', $id);
                } else {
                    $result .= $this->actionButton('btn-info btnView', 'fa-eye', $id, 'mr-1');
                }
            }else if ($isDisabled){
                $result .= $this->actionButton('btn-info btnView', 'fa-eye', $id, 'mr-1');

                if ($canManage) {
                    $result .= $this->actionButton('btn-success btnEnable', 'fa-rotate-left', $id);
                }
            }else if($isForReview){
                if($canReviewCSR){
                    $result .= $this->actionButton('btn-primary btnView', 'fas fa-file-alt', $id, 'mr-1');

                    if($csr_details->review_info != null){
                        $result .= $this->actionButton('btn-success btnFinalSubmitReview', 'fas fa-check-square', $id, 'mr-1');
                    }
                }else{
                    $result .= $this->actionButton('btn-info btnView', 'fas fa-eye', $id, 'mr-1');
                }
            }else if ($isForApproval){
                // Only whoever may act on the current pending step gets the approval buttons (actCsrApproval checks again)
                if($this->canActOnApprovalStep($this->getPendingApprovalStep($csr_details->approvals_info), $globalUser)){
                    $result .= $this->actionButton('btn-success btnView', 'fas fa-check-square', $id, 'mr-1', 'true');
                }else{
                    $result .= $this->actionButton('btn-info btnView', 'fas fa-eye', $id, 'mr-1');
                }
            }else if ($isDisapproved){
                // Review Staff part editable again (QAS DCC part view only); resubmit goes straight to For Approval (5 -> 4)
                $canEditReview = $globalUser && in_array((int) $globalUser->position, self::REVIEW_PART_POSITIONS, true);

                if ($canEditReview) {
                    $result .= $this->actionButton('btn-primary btnView', 'fas fa-file-alt', $id, 'mr-1');

                    // Same condition as Final Submit Review at status 2: the review was saved (updateCsrDocumentStatus checks again)
                    if($csr_details->review_info != null){
                        $result .= $this->actionButton('btn-success btnResubmitApproval', 'fa-paper-plane', $id, 'mr-1');
                    }
                } else {
                    $result .= $this->actionButton('btn-info btnView', 'fas fa-eye', $id, 'mr-1');
                }

                if ($canManage) { // same positions updateCsrDocumentStatus allows for 5 -> 3
                    $result .= $this->actionButton('btn-danger btnDisable', 'fa-ban', $id);
                }
            }else{
                $result .= $this->actionButton('btn-info btnView', 'fas fa-eye', $id, 'mr-1');
            }

            $result .= "</center>";
            return $result;
        })
        ->addColumn('status_label', function($csr_details){
            $result = "";
            $result .= "<center>";

            if($csr_details->status == 1){
                $result .= "<span class='badge rounded-pill bg-info'>Pending</span>";
            }else if($csr_details->status == 3){
                $result .= "<span class='badge rounded-pill bg-danger'>Cancelled</span>";
            }else if($csr_details->status == 2){
                $result .= "<span class='badge rounded-pill bg-primary'>For Review</span>";
            }else if($csr_details->status == 4){
                // Current step comes from csr_approvals; CSRs sent before approver tracking show no step
                $pendingStep = $this->getPendingApprovalStep($csr_details->approvals_info);
                $stepLabel = $pendingStep ? ' (' . $this->getApprovalStepLabel($pendingStep->approval_level) . ')' : '';
                $result .= "<span class='badge rounded-pill bg-warning'>For Approval{$stepLabel}</span>";

                // A disapproval in an earlier round means this round is a resubmission
                if ($this->getLatestDisapproval($csr_details->approvals_info)) {
                    $result .= "<br><small class='text-muted'>Resubmitted after disapproval</small>";
                }
            }else if($csr_details->status == 5){
                $result .= "<span class='badge rounded-pill bg-danger'>Disapproved</span>";

                // CSRs disapproved before approver tracking have no row: no note
                $disapproval = $this->getLatestDisapproval($csr_details->approvals_info);
                if ($disapproval) {
                    $result .= "<br><small class='text-muted'>by " . e($this->getApprovalActorName($disapproval))
                        . ' (' . e($this->getApprovalStepLabel($disapproval->approval_level)) . '), '
                        . e($this->formatMailDate($disapproval->acted_at, false)) . '</small>';
                }
            }else if($csr_details->status == 6){
                $result .= "<span class='badge rounded-pill bg-success'>Done</span>";
            }
            $result .= "</center>";

            return $result;
        })
        ->addColumn('date_applied_label', function($csr_details){
            return $csr_details->date_applied
                ? '<center>' . date('M j, Y', strtotime($csr_details->date_applied)) . '</center>'
                : '<center>N/A</center>';
        })
        // ->addColumn('situation_label', function($csr_details){
        //     $result = "";
        //     $result .= "<center>";
        //         $result .= $csr_details->situation ? $csr_details->situations->situation_name : 'N/A';
        //     $result .= "</center>";
        //     return $result;
        // })
        ->rawColumns(['action', 'status_label', 'date_applied_label'])
        ->make(true);
    }

    public function addCsrDocumentInfo(Request $request){
        $globalUser = session('global_user');
        $process = $request->process;

        if (!$globalUser) {
            return response()->json(['result' => '0', 'message' => 'Your session has expired. Please log in again.'], 401);
        }
        
        if ($process === 'qas_dcc') {
            $isEdit = $request->filled('csr_document_id');

            $validation = [
                'customer' => 'required',
                // Several values allowed; each one once and in config('csr.business_processes')
                'business_process' => 'required|array|min:1',
                'business_process.*' => ['required', 'string', 'distinct', Rule::in(config('csr.business_processes', []))],
                'date_applied' => 'required',
                'change_description' => 'required',
                'review_due_date' => 'required|date',
                // Active, existing and in the CSR's YEC section groups: checked below with YecEmailRecipients::activeForBusinessProcesses
                'recipients' => 'required|array|min:1',
                'recipients.*' => 'required|integer|distinct',

                'pdf_attachment' => $this->pdfUploadRules(),
                'excel_attachment' => $this->excelUploadRules(), // xlsx/xls only (.csv no longer accepted)

                // 'prepared_by' => 'required',
                // 'remarks' => 'required'
            ];

            // Document No. is chosen on ADD and may be changed on EDIT while the CSR is Pending
            $validation['document_no'] = 'required';

            $messages = $this->uploadMessages('pdf_attachment', self::LABEL_DCC_PDF, 'a PDF file (.pdf)')
                + $this->uploadMessages('excel_attachment', self::LABEL_DCC_EXCEL, 'an Excel file (.xlsx or .xls)')
                + [
                'business_process.required'   => 'Select at least one Business Process / Section.',
                'business_process.array'      => 'Select at least one Business Process / Section.',
                'business_process.min'        => 'Select at least one Business Process / Section.',
                'business_process.*.required' => 'A selected Business Process / Section is empty.',
                'business_process.*.string'   => 'A selected Business Process / Section is not in the list.',
                'business_process.*.distinct' => 'A Business Process / Section is selected more than once.',
                'business_process.*.in'       => 'A selected Business Process / Section is not in the list.',
                'recipients.required'         => 'Select at least one Email Recipient. If none is listed, ask QAS to add a YEC Email Recipient for this business process.',
                'recipients.array'            => 'Select at least one Email Recipient.',
                'recipients.min'              => 'Select at least one Email Recipient. If none is listed, ask QAS to add a YEC Email Recipient for this business process.',
                'recipients.*.required'       => 'A selected Email Recipient is empty.',
                'recipients.*.integer'        => 'A selected Email Recipient is not in the list.',
                'recipients.*.distinct'       => 'An Email Recipient is selected more than once.',
            ];

            $data = $request->all();
            $validator = Validator::make($data, $validation, $messages);

            if ($validator->fails()) {
                return response()->json(['result' => '0', 'error' => $validator->messages()]);
            }else{
                $existing = null;

                // Validated values in the fixed order of config('csr.business_processes'), saved as "TS,CN" (no spaces, for FIND_IN_SET)
                $businessProcesses = array_values(array_intersect(config('csr.business_processes', []), $request->business_process));

                if ($isEdit) {
                    // Early check for a clear message; it is checked again under a row lock below
                    $existing = CsrDocuments::whereNull('deleted_at')->find($request->csr_document_id);
                    $rejected = $this->rejectLockedPart($existing, $request, 'dcc', $globalUser);

                    if ($rejected) {
                        return $rejected;
                    }
                } else if (!in_array((int) $globalUser->position, self::DCC_PART_POSITIONS, true)) {
                    return response()->json(['result' => '0', 'error' => ['status' => ['You are not allowed to add a CSR.']]], 403);
                }

                // Recipients must be active YEC recipients of the CSR's business processes, even when posted directly
                $invalidRecipients = $this->getInvalidRecipientMessages($request->recipients, $businessProcesses);

                if (!empty($invalidRecipients)) {
                    return response()->json(['result' => '0', 'error' => ['recipients' => $invalidRecipients]], 422);
                }

                // Title and Rev No. always come from the lookup, never from the (readonly) posted fields.
                // EDIT with the same Document No. keeps the saved Title and Rev No.
                $documentNoChanged = !$isEdit || strtoupper(trim((string) $request->document_no)) !== strtoupper(trim((string) $existing->document_no));

                if ($documentNoChanged) {
                    $lookupDocument = $this->findActiveCsrDocument($request->document_no);

                    if (!$lookupDocument) {
                        return response()->json(['result' => '0', 'error' => ['document_no' => ['The selected Document No. was not found.']]]);
                    }

                    $documentNo = $lookupDocument->doc_no;
                    $documentTitle = $lookupDocument->doc_title;
                    $revisionNo = $lookupDocument->rev_no;
                } else {
                    $documentNo = $existing->document_no;
                    $documentTitle = $existing->document_title;
                    $revisionNo = $existing->revision_no;
                }

                // Friendly early message only; the unique active_revision_key column is what guarantees it
                $isDuplicate = CsrDocuments::whereNull('deleted_at')
                    ->whereRaw('UPPER(document_no) = ?', [strtoupper((string) $documentNo)])
                    ->whereRaw('UPPER(revision_no) = ?', [strtoupper((string) $revisionNo)])
                    ->where('status', '<>', 3)
                    ->when($isEdit, function ($query) use ($existing) {
                        $query->where('id', '<>', $existing->id); // the row itself
                    })
                    ->exists();

                if ($isDuplicate) {
                    return response()->json(['result' => '0', 'error' => ['document_no' => [$this->getDuplicateRevisionMessage($documentNo, $revisionNo)]]]);
                }

                DB::beginTransaction();
                $oldFilesToDelete = []; // removed only after the commit succeeds
                $newStoredFiles = [];   // removed if the save fails

                try{
                    if ($isEdit) {
                        // Status may have changed since the early check (e.g. submitted for review meanwhile)
                        $locked = CsrDocuments::whereNull('deleted_at')->lockForUpdate()->find($existing->id);
                        $rejected = $this->rejectLockedPart($locked, $request, 'dcc', $globalUser);

                        if ($rejected) {
                            DB::rollBack();
                            return $rejected;
                        }

                        // EDIT keeps the row's own control number (also used to name uploaded files)
                        $control_number = $locked->control_no;
                    } else {
                        // Control Number Generation
                        $control_number = '';
                        $year2 = date('Y');
                        $counter = 0;

                        $csr_document = CsrDocuments::select('control_no')->whereNull('deleted_at')->whereYear('created_at', $year2)->orderBy('id', 'desc')->first();

                        if($csr_document != null){
                            $control_number = $csr_document->control_no;
                            $number = explode('-', $control_number);
                            $counter = intval($number[1]) + 1;
                        }else{
                            $counter = 1;
                        }

                        //AUTO GENERATED AIDRC CONTROL NUMBER
                        $control_number = date('my')."-".str_pad($counter, 3, "0", STR_PAD_LEFT);
                    }

                    // $process = $request->process;

                    // if ($process === 'qas_dcc') {

                        // Save QAS DCC information
                        
                        $csr_data_array = array(
                            'customer_name' => $request->customer,
                            // Comma-separated list without spaces, e.g. "TS,CN" (read with $csr->business_process_list)
                            'business_process' => implode(',', $businessProcesses),
                            'date_applied' => $request->date_applied,
                            'change_description' => $request->change_description,
                            'review_due_date' => $request->review_due_date,
                            'remarks' => $request->remarks,
                            'document_no' => $documentNo,
                            'document_title' => $documentTitle,
                            'revision_no' => $revisionNo,
                        );

                        if($isEdit){ // EDIT (prepared_by stays the original preparer)
                            $csr_data_array['last_updated_by'] = $globalUser->id;
                            $csr_data_array['updated_at'] = now();
                            $csr_document_id = $locked->id;
                            CsrDocuments::where('id', $csr_document_id)->update($csr_data_array);
                        }else{ // ADD
                            $csr_data_array['prepared_by'] = $globalUser->id;
                            $csr_data_array['created_by'] = $globalUser->id;
                            $csr_data_array['created_at'] = now();
                            $csr_data_array['control_no'] = $control_number;
                            $csr_document_id = CsrDocuments::insertGetId($csr_data_array);
                        }

                        // Email recipients: replace the whole selection on every save
                        DB::table('csr_email_recipients')->where('csr_id', $csr_document_id)->delete();

                        $recipient_rows = [];
                        foreach (array_unique($request->recipients) as $recipient_id) {
                            $recipient_rows[] = [
                                'csr_id' => $csr_document_id,
                                'recipient_id' => $recipient_id,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }
                        DB::table('csr_email_recipients')->insert($recipient_rows);

                        $attachments = [];
                        if ($request->hasFile('pdf_attachment')) {
                            $existingPdf = DB::table('csr_attachments')
                                ->where('csr_id', $csr_document_id)
                                ->where('file_type', 'pdf')
                                ->first();

                            if ($existingPdf) {
                                $oldFilesToDelete[] = 'public/file_attachments/' . $existingPdf->file_name;

                                DB::table('csr_attachments')->where('id', $existingPdf->id)->delete();
                            }

                            $pdf = $this->uploadFile($request->file('pdf_attachment'), $control_number . '_pdf');
                            $newStoredFiles[] = $pdf['path'];

                            $attachments[] = [
                                'csr_id' => $csr_document_id,
                                'file_name' => $pdf['stored_name'],
                                'original_name' => $pdf['original_name'],
                                'file_type' => 'pdf',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }

                        if ($request->hasFile('excel_attachment')) {
                            $existingExcel = DB::table('csr_attachments')
                                ->where('csr_id', $csr_document_id)
                                ->where('file_type', 'excel')
                                ->first();

                            if ($existingExcel) {
                                $oldFilesToDelete[] = 'public/file_attachments/' . $existingExcel->file_name;

                                DB::table('csr_attachments')->where('id', $existingExcel->id)->delete();
                            }

                            $excel = $this->uploadFile($request->file('excel_attachment'), $control_number . '_excel');
                            $newStoredFiles[] = $excel['path'];

                            $attachments[] = [
                                'csr_id' => $csr_document_id,
                                'file_name' => $excel['stored_name'],
                                'original_name' => $excel['original_name'],
                                'file_type' => 'excel',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }

                        // insert only if there is new data
                        if (!empty($attachments)) {
                            DB::table('csr_attachments')->insert($attachments);
                        }

                        DB::commit();
                        $this->deleteStoredFiles($oldFilesToDelete);
                    return response()->json(['result' => 1, 'msg' => 'Transaction Succesful']);
                }catch(\Throwable $e){
                    DB::rollback();
                    $this->deleteStoredFiles($newStoredFiles);

                    // Lost the race against another save of the same Document No. + Rev No. (ADD or EDIT)
                    if ($this->isDuplicateKeyError($e)) {
                        return response()->json(['result' => '0', 'error' => ['document_no' => [$this->getDuplicateRevisionMessage($documentNo, $revisionNo)]]]);
                    }

                    \Log::error('CSR document save failed', [
                        'error' => $e->getMessage(),
                        'line' => $e->getLine(),
                        'file' => $e->getFile(),
                    ]);

                    return response()->json([
                        'result' => '0',
                        'message' => 'Failed to save CSR document.',
                    ], 500);
                }
            }

        }elseif ($process === 'review_staff') {
            // $validation = array(
            //     'csr_document_id' => 'required',
            //     'review_date' => 'required',
            //     'review_pdf_attachment' => ['nullable','file','mimes:pdf','max:10240'], // 10MB
            //     // 'review_excel_attachment' => ['nullable','file','mimes:xlsx,csv','max:10240'], // 10MB
            //     'review_excel_attachment' => ['nullable','file','extensions:xlsx,xls,csv','max:10240'], // 10MB
            //     'review_image_attachments[]' => ['nullable','file','mimes:image/*','max:10240'], // 10MB
            //     // 'prepared_by' => 'required',
            //     // 'remarks' => 'required'
            // );
            $validation = [
                'csr_document_id' => 'required',
                'review_date' => 'required',
                'section_head' => 'required|exists:users,id',
                // Required, but an already saved file counts: checked under the row lock below
                'review_pdf_attachment' => $this->pdfUploadRules(),
                'review_excel_attachment' => $this->excelUploadRules(),
                // Optional; same name as the (currently commented-out) input review_image_attachment[]
                'review_image_attachment.*' => [
                    'nullable',
                    'file',
                    'mimes:jpg,jpeg,png,gif,webp',
                    'max:10240',
                ],
            ];

            $messages = $this->uploadMessages('review_pdf_attachment', self::LABEL_REVIEW_PDF, 'a PDF file (.pdf)')
                + $this->uploadMessages('review_excel_attachment', self::LABEL_REVIEW_EXCEL, 'an Excel file (.xlsx or .xls)');

            $data = $request->all();
            $validator = Validator::make($data, $validation, $messages);

            if ($validator->fails()) {
                return response()->json(['result' => '0', 'error' => $validator->messages()]);
            }else{
                // Early check for a clear message; it is checked again under a row lock below
                $csr = CsrDocuments::whereNull('deleted_at')->find($request->csr_document_id);
                $rejected = $this->rejectLockedPart($csr, $request, 'review', $globalUser);

                if ($rejected) {
                    return $rejected;
                }

                // Same list as the dropdown: active Section Heads of the CSR's business process group(s)
                $businessProcess = $csr->business_process_list;
                if (!$this->isEligibleSectionHead($request->section_head, $businessProcess)) {
                    return response()->json(['result' => '0', 'error' => ['section_head' => [$this->getSectionHeadRejectMessage($businessProcess)]]], 422);
                }

                DB::beginTransaction();
                $oldFilesToDelete = []; // removed only after the commit succeeds
                $newStoredFiles = [];   // removed if the save fails

                try{
                    // Status may have changed since the early check (e.g. sent for approval meanwhile); checked before any file is stored
                    $locked = CsrDocuments::whereNull('deleted_at')->lockForUpdate()->find($csr->id);
                    $rejected = $this->rejectLockedPart($locked, $request, 'review', $globalUser);

                    if ($rejected) {
                        DB::rollBack();
                        return $rejected;
                    }

                    $control_number = $locked->control_no;

                        // Save Review Staff information
                        // The CSR's own review row is looked up here; a posted csr_evidence_id is never trusted
                        $existingEvidenceId = CsrEvidences::where('csr_id', $locked->id)->whereNull('deleted_at')->orderBy('id')->value('id');

                        // Training Records and CSR Matrix (Review): a new upload, or the file kept from an earlier save
                        $savedFileTypes = $existingEvidenceId ? $this->getSavedReviewFileTypes($existingEvidenceId) : [];
                        $missingFiles = [];

                        foreach (self::REVIEW_REQUIRED_FILES as $fileType => $file) {
                            if (!$request->hasFile($file['input']) && !in_array($fileType, $savedFileTypes, true)) {
                                $missingFiles[$file['input']] = ["The {$file['label']} is required."];
                            }
                        }

                        if (!empty($missingFiles)) {
                            DB::rollBack();
                            return response()->json(['result' => '0', 'error' => $missingFiles], 422);
                        }

                        $csr_data_array = array(
                            'csr_id' => $locked->id,
                            'reviewed_by' => $globalUser->id,
                            'date_reviewed' => $request->review_date,
                            'section_head' => $request->section_head,
                            'remarks' => $request->review_remarks,
                        );

                        if($existingEvidenceId){ // EDIT
                            $csr_data_array['last_updated_by'] = $globalUser->id;
                            $csr_data_array['updated_at'] = now();
                            $csr_evidence_id = $existingEvidenceId;
                            CsrEvidences::where('id', $csr_evidence_id)->update($csr_data_array);
                        }else{ // ADD
                            $csr_data_array['created_by'] = $globalUser->id;
                            $csr_data_array['created_at'] = now();
                            $csr_evidence_id = CsrEvidences::insertGetId($csr_data_array);
                        }

                        $csr_evidence_files = [];
                        if ($request->hasFile('review_pdf_attachment')) {
                            $existingPdf = DB::table('csr_evidence_files')
                                ->where('evidence_id', $csr_evidence_id)
                                ->where('file_type', 'pdf')
                                ->first();

                            if ($existingPdf) {
                                $oldFilesToDelete[] = 'public/file_attachments/' . $existingPdf->file_name;

                                DB::table('csr_evidence_files')->where('id', $existingPdf->id)->delete();
                            }

                            $review_pdf = $this->uploadFile($request->file('review_pdf_attachment'), $control_number . '_pdf');
                            $newStoredFiles[] = $review_pdf['path'];

                            $csr_evidence_files[] = [
                                'evidence_id' => $csr_evidence_id,
                                'file_name' => $review_pdf['stored_name'],
                                'original_name' => $review_pdf['original_name'],
                                'file_type' => 'pdf',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }

                        if ($request->hasFile('review_excel_attachment')) {
                            $existingExcel = DB::table('csr_evidence_files')
                                ->where('evidence_id', $csr_evidence_id)
                                ->where('file_type', 'excel')
                                ->first();

                            if ($existingExcel) {
                                $oldFilesToDelete[] = 'public/file_attachments/' . $existingExcel->file_name;

                                DB::table('csr_evidence_files')->where('id', $existingExcel->id)->delete();
                            }

                            $review_excel = $this->uploadFile($request->file('review_excel_attachment'), $control_number . '_excel');
                            $newStoredFiles[] = $review_excel['path'];

                            $csr_evidence_files[] = [
                                'evidence_id' => $csr_evidence_id,
                                'file_name' => $review_excel['stored_name'],
                                'original_name' => $review_excel['original_name'],
                                'file_type' => 'excel',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }

                        if ($request->hasFile('review_image_attachment')) {

                            // Get all existing images for this evidence
                            $existingImages = DB::table('csr_evidence_files')
                                ->where('evidence_id', $csr_evidence_id)
                                ->where('file_type', 'image')
                                ->get();

                            // Existing image files are deleted after the commit
                            foreach ($existingImages as $existingImage) {
                                $oldFilesToDelete[] = 'public/file_attachments/' . $existingImage->file_name;
                            }

                            // Delete existing image records
                            DB::table('csr_evidence_files')
                                ->where('evidence_id', $csr_evidence_id)
                                ->where('file_type', 'image')
                                ->delete();

                            // Upload new images
                            foreach ($request->file('review_image_attachment') as $imageFile) {
                                $review_image = $this->uploadFile(
                                    $imageFile,
                                    $control_number . '_image'
                                );
                                $newStoredFiles[] = $review_image['path'];

                                $csr_evidence_files[] = [
                                    'evidence_id' => $csr_evidence_id,
                                    'file_name' => $review_image['stored_name'],
                                    'original_name' => $review_image['original_name'],
                                    'file_type' => 'image',
                                    'created_at' => now(),
                                    'updated_at' => now(),
                                ];
                            }
                        }

                        // insert only if there is new data
                        if (!empty($csr_evidence_files)) {
                            DB::table('csr_evidence_files')->insert($csr_evidence_files);
                        }

                    DB::commit();
                    $this->deleteStoredFiles($oldFilesToDelete);
                    return response()->json(['result' => 1, 'msg' => 'Transaction Succesful']);
                }catch(\Throwable $e){
                    DB::rollback();
                    $this->deleteStoredFiles($newStoredFiles);

                    \Log::error('CSR review save failed', [
                        'error' => $e->getMessage(),
                        'line' => $e->getLine(),
                        'file' => $e->getFile(),
                    ]);

                    return response()->json([
                        'result' => '0',
                        'message' => 'Failed to save CSR review.',
                    ], 500);
                }
            }
        }
    }

    // Also returns "permissions" (same rules as the save checks) so the modal knows which parts are editable
    public function getCsrDocumentById(Request $request){
        $globalUser = session('global_user');

        $csr = CsrDocuments::with(['customer_info',
            'pdf_attachment_info',
            'excel_attachment_info',
            'prepared_by_info',
            'email_recipients_info',
            // 'review_info',
            'review_info.review_pdf_info',
            'review_info.review_excel_info',
            'review_info.review_image_info',
            'review_info.reviewed_by_info',
            'review_info.section_head_info',
            'approvals_info.assigned_user_info',
            'approvals_info.acted_by_info'
        ])->whereNull('deleted_at')->where('id', $request->id)->first();

        if (!$csr) {
            return response()->json(['message' => 'CSR not found.'], 404);
        }

        // The business_process column as an array (old CSRs: a list of one); the modal's multi-select uses it
        $csr->setAttribute('business_process_list', $csr->business_process_list);

        // Latest disapproval (any round) for the modal's notice at status 5 and after a resubmission; null if none recorded
        $latestDisapproval = $this->getLatestDisapproval($csr->approvals_info);
        $csr->setAttribute('latest_disapproval', $latestDisapproval ? [
            'by' => $this->getApprovalActorName($latestDisapproval),
            'position' => $this->getApprovalStepLabel($latestDisapproval->approval_level),
            'acted_at' => $this->formatMailDate($latestDisapproval->acted_at),
            'remarks' => $latestDisapproval->remarks,
            'round' => (int) $latestDisapproval->round,
        ] : null);

        $editable = $this->getEditableParts($csr, $globalUser);
        $csr->setAttribute('permissions', [
            'edit_dcc' => $editable['dcc'],
            'edit_review' => $editable['review'],
            'act_approval' => (int) $csr->status === 4 && $this->canActOnApprovalStep($this->getPendingApprovalStep($csr->approvals_info), $globalUser),
        ]);

        return $csr;
    }

    // Document No. dropdown (Title and Rev No. are auto-filled from the same entry)
    public function getCsrDocumentList(Request $request){
        $document_no = DB::connection('mysql_rapid')
                ->table('tbl_active_docs')
                ->select('doc_no', 'doc_title', 'rev_no', 'doc_type')
                ->where('doc_type', 'CSR')
                ->whereNull('deleted_at')
                ->get();
                
        return response()->json($document_no);
    }

    // Lives here (not in YecEmailRecipientsController) so it isn't limited to that module's positions
    // Only the active YEC recipients of the posted business processes (business_process[]); none selected = empty list
    public function getCsrEmailRecipients(Request $request){
        if (!session('global_user')) {
            return response()->json(['result' => '0', 'message' => 'Your session has expired. Please log in again.'], 401);
        }

        $businessProcesses = $this->getPostedBusinessProcesses($request->input('business_process'));

        if (empty($businessProcesses)) {
            return response()->json([]);
        }

        return response()->json(YecEmailRecipients::activeForBusinessProcesses($businessProcesses));
    }

    // Posted business process values that are in config('csr.business_processes'), in that order (anything else is ignored)
    private function getPostedBusinessProcesses($posted){
        $posted = array_map(function ($value) {
            return strtoupper(trim((string) $value));
        }, array_filter((array) $posted, 'is_scalar'));

        return array_values(array_intersect(config('csr.business_processes', []), $posted));
    }

    /**
     * Server check of the posted YEC recipients against the CSR's business processes (same lookup as the dropdown).
     * Returns one message per bad recipient: doesn't exist, inactive, or section not in the business process groups.
     */
    private function getInvalidRecipientMessages(array $recipientIds, array $businessProcesses){
        $allowedIds = YecEmailRecipients::activeForBusinessProcesses($businessProcesses)
            ->pluck('id')
            ->map(function ($id) { return (int) $id; })
            ->all();

        $recipientIds = array_values(array_unique(array_map('intval', $recipientIds)));
        $found = YecEmailRecipients::whereIn('id', $recipientIds)->get(['id', 'name', 'section', 'status'])->keyBy('id');
        $businessProcessText = implode(', ', $businessProcesses);
        $messages = [];

        foreach ($recipientIds as $recipientId) {
            if (in_array($recipientId, $allowedIds, true)) {
                continue;
            }

            $recipient = $found->get($recipientId);

            if (!$recipient) {
                $messages[] = 'A selected email recipient no longer exists. Please reselect the recipients.';
            } else if ((int) $recipient->status !== 0) {
                $messages[] = "{$recipient->name} is inactive. Please remove this recipient.";
            } else {
                $section = trim((string) $recipient->section) !== '' ? trim((string) $recipient->section) : 'none';
                $messages[] = "{$recipient->name} (section {$section}) is not a YEC email recipient for {$businessProcessText}.";
            }
        }

        return array_values(array_unique($messages));
    }

    // Section Head dropdown: only the Section Heads of the CSR's business process group (same rule for every user)
    public function getCsrSectionHeads(Request $request){
        $csr = CsrDocuments::whereNull('deleted_at')->find($request->csr_id);

        if (!$csr) {
            return response()->json(['users' => [], 'message' => 'CSR not found.'], 404);
        }

        $users = $this->getEligibleSectionHeads($csr->business_process_list);

        return response()->json([
            'users' => $users,
            'message' => $users->isEmpty() ? self::NO_SECTION_HEAD_MESSAGE : null,
        ]);
    }

    public function updateCsrDocumentStatus(Request $request){
        $globalUser = session('global_user');
        $newStatus = (int) $request->new_status;

        // Status changes allowed here, as "current-new" => positions allowed (same rules as the list buttons).
        // 5 (Disapproved) and 6 (Done) are only set by actCsrApproval.
        $transitions = [
            '1-2' => [0, 1, 2, 3], // Final Submit (for review)
            '2-4' => [0, 2],       // Final Submit Review (sent for approval); same positions as REVIEW_PART_POSITIONS
            '5-4' => [0, 2],       // Resubmit for Approval after a disapproval (replaces the old 5 -> 2); same positions as REVIEW_PART_POSITIONS
            '1-3' => [0, 1, 2, 3], // Disable (cancel)
            '5-3' => [0, 1, 2, 3], // Disable (cancel)
            '3-1' => [0, 1, 2, 3], // Enable
        ];

        if (!$globalUser) {
            return response()->json(['success' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
        }

        if (in_array($newStatus, [5, 6], true)) {
            return response()->json(['success' => false, 'message' => 'Use the Approve or Disapprove button to approve or disapprove a CSR.'], 403);
        }

        $csr = CsrDocuments::whereNull('deleted_at')->find($request->id);

        if (!$csr) {
            return response()->json(['success' => false, 'message' => 'CSR not found.'], 404);
        }

        $currentStatus = (int) $csr->status;
        $transition = $currentStatus . '-' . $newStatus;

        if (!isset($transitions[$transition])) {
            // Also what a double click or a second user gets once the status has already changed
            return response()->json(['success' => false, 'message' => 'This CSR has already been updated. Please reload the list.'], 409);
        }

        if (!in_array((int) $globalUser->position, $transitions[$transition], true)) {
            return response()->json(['success' => false, 'message' => 'You are not allowed to make this status change.'], 403);
        }

        $sectionHead = null;
        if ($newStatus === 4) {
            $review = CsrEvidences::where('csr_id', $csr->id)->whereNull('deleted_at')->first();

            // Mirrors the list buttons: Final Submit Review / Resubmit appear only once the review was saved.
            // The files are not validated again here (2 -> 4); Save Review already required them.
            if (!$review) {
                return response()->json(['success' => false, 'message' => 'Save the review before sending this CSR for approval.'], 422);
            }

            // Resubmit (5 -> 4): the review files kept from before the disapproval must still exist
            if ($currentStatus === 5) {
                $savedFileTypes = $this->getSavedReviewFileTypes($review->id);
                $missingLabels = [];

                foreach (self::REVIEW_REQUIRED_FILES as $fileType => $file) {
                    if (!in_array($fileType, $savedFileTypes, true)) {
                        $missingLabels[] = $file['label'];
                    }
                }

                if (!empty($missingLabels)) {
                    return response()->json(['success' => false, 'message' => 'Upload the ' . implode(' and the ', $missingLabels) . ' in the review and save it before resubmitting.'], 422);
                }
            }

            // Step 1 approver = the Section Head selected in the review; must still be active, position 3 and in the CSR's group(s)
            $businessProcesses = $csr->business_process_list;
            $sectionHead = $this->isEligibleSectionHead($review->section_head, $businessProcesses)
                ? User::find($review->section_head)
                : null;

            if (!$sectionHead) {
                return response()->json(['success' => false, 'message' => $this->getSectionHeadRejectMessage($businessProcesses)], 422);
            }
        }

        DB::beginTransaction();

        try {
            // Conditional update: only the request that actually changes the status goes on (and sends the email)
            $changed = CsrDocuments::where('id', $csr->id)
                ->where('status', $currentStatus)
                ->update(['status' => $newStatus, 'updated_at' => now()]);

            if ($changed === 0) {
                DB::rollBack();
                return response()->json(['success' => false, 'message' => 'This CSR has already been updated. Please reload the list.'], 409);
            }

            if ($newStatus === 4) {
                // New approval round (earlier rounds stay as history). The row lock from the update above
                // makes a second "send for approval" of the same CSR wait, then fail the status check.
                // Only the Section Head step is created here; the QAS Head step is created when step 1 is approved.
                $round = (int) CsrApprovals::where('csr_id', $csr->id)->max('round') + 1;

                CsrApprovals::insert([
                    'csr_id' => $csr->id,
                    'round' => $round,
                    'approval_level' => self::STEP_SECTION_HEAD,
                    'assigned_user_id' => $sectionHead->id,
                    'status' => self::APPROVAL_PENDING,
                    'created_by' => $globalUser->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::commit();
        } catch (\Throwable $e) { // ✅ catch everything including DB errors
            DB::rollBack(); // ✅ rollback only if it fails

            // e.g. Enable on a Cancelled row while another non-cancelled row has the same Document No. + Rev No.
            if ($this->isDuplicateKeyError($e)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Another CSR with the same Document No. and Rev No. is already in use. Cancel it first.',
                ], 409);
            }

            // log the error so you can see what’s happening
            \Log::error('CSR status update failed', [
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to update CSR status.',
                'error' => $e->getMessage(),
            ], 500);
        }

        // Email only after the commit; a failed email never undoes the status change
        $email = null;
        if ($newStatus === 2) {
            $email = $this->sendCsrStatusMail($csr->id, 'for_review', $globalUser);
        } else if ($newStatus === 4) {
            $email = $this->sendCsrStatusMail($csr->id, $currentStatus === 5 ? 'resubmitted_for_approval' : 'for_approval', $globalUser);
        }

        return response()->json([
            'success' => true,
            'new_status' => $newStatus,
            'message' => 'CSR status updated successfully.',
            'email' => $email,
        ]);
    }

    /**
     * Approve or disapprove the current pending step of a CSR (status 4).
     *   Step 1 (Section Head): only the assigned user, or Admin
     *   Step 2 (QAS Head):     any active user with section QAD and position 3, or Admin; the first to act decides
     * Step 1 approved -> the step 2 row is created (status stays 4). Step 2 approved -> status 6 (Done).
     * Disapproved at either step -> status 5. A step 1 disapproval leaves no step 2 row in that round.
     * A resubmit later creates a new round.
     */
    public function actCsrApproval(Request $request){
        $globalUser = session('global_user');

        if (!$globalUser) {
            return response()->json(['success' => false, 'message' => 'Your session has expired. Please log in again.'], 401);
        }

        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'decision' => 'required|in:approve,disapprove',
            'remarks' => 'nullable|string|max:1000|required_if:decision,disapprove',
        ], [
            'remarks.required_if' => 'Remarks are required to disapprove.',
        ]);

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->messages()->first()], 422);
        }

        $csr = CsrDocuments::whereNull('deleted_at')->find($request->id);

        if (!$csr) {
            return response()->json(['success' => false, 'message' => 'CSR not found.'], 404);
        }

        if ((int) $csr->status !== 4) {
            return response()->json(['success' => false, 'message' => 'This CSR is no longer waiting for approval. Please reload the list.'], 409);
        }

        $approvals = CsrApprovals::where('csr_id', $csr->id)->whereNull('deleted_at')->get();

        if ($approvals->isEmpty()) {
            return response()->json(['success' => false, 'message' => "This CSR was sent for approval before approver tracking existed and can't be approved or disapproved here."], 422);
        }

        $step = $this->getPendingApprovalStep($approvals);

        if (!$step) {
            return response()->json(['success' => false, 'message' => 'This CSR has no step waiting for approval. Please reload the list.'], 409);
        }

        if (!$this->canActOnApprovalStep($step, $globalUser)) {
            return response()->json(['success' => false, 'message' => 'You are not allowed to approve or disapprove this step.'], 403);
        }

        $isApprove = $request->decision === 'approve';
        $isSectionHeadStep = (string) $step->approval_level === self::STEP_SECTION_HEAD;

        DB::beginTransaction();

        try {
            // Conditional update: when two people act at the same moment, only the first one changes the row
            $changed = CsrApprovals::where('id', $step->id)
                ->where('status', self::APPROVAL_PENDING)
                ->update([
                    'status' => $isApprove ? self::APPROVAL_APPROVED : self::APPROVAL_DISAPPROVED,
                    'acted_by' => $globalUser->id,
                    'acted_at' => now(),
                    'remarks' => $request->remarks,
                    'last_updated_by' => $globalUser->id,
                ]);

            if ($changed === 0) {
                DB::rollBack();

                $decided = CsrApprovals::with('acted_by_info')->find($step->id);
                $decision = optional($decided)->status == self::APPROVAL_APPROVED ? 'approved' : 'disapproved';
                $actedBy = optional(optional($decided)->acted_by_info)->name ?? 'someone else';

                return response()->json(['success' => false, 'message' => "This step was already {$decision} by {$actedBy}. Please reload the list."], 409);
            }

            if ($isSectionHeadStep) {
                // Rows sent for approval before this change already have a pending step 2 row
                $qasHeadStep = CsrApprovals::where('csr_id', $csr->id)
                    ->where('round', $step->round)
                    ->where('approval_level', self::STEP_QAS_HEAD);

                if ($isApprove) {
                    // Step 2 opens now. Only the request that changed step 1 above gets here; the unique key guards it too.
                    if (!(clone $qasHeadStep)->whereNull('deleted_at')->exists()) {
                        CsrApprovals::insert([
                            'csr_id' => $csr->id,
                            'round' => $step->round,
                            'approval_level' => self::STEP_QAS_HEAD,
                            'assigned_user_id' => null,
                            'status' => self::APPROVAL_PENDING,
                            'created_by' => $globalUser->id,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                } else {
                    // Only the Section Head's disapproval is kept for this round
                    (clone $qasHeadStep)->where('status', self::APPROVAL_PENDING)->delete();
                }
            }

            $newCsrStatus = null;
            if (!$isApprove) {
                $newCsrStatus = 5;
            } else if (!$isSectionHeadStep) {
                $newCsrStatus = 6; // both steps approved
            }

            if ($newCsrStatus !== null) {
                $csrChanged = CsrDocuments::where('id', $csr->id)
                    ->where('status', 4)
                    ->update(['status' => $newCsrStatus, 'updated_at' => now()]);

                if ($csrChanged === 0) {
                    DB::rollBack();
                    return response()->json(['success' => false, 'message' => 'This CSR is no longer waiting for approval. Please reload the list.'], 409);
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            \Log::error('CSR approval failed', [
                'csr_id' => $csr->id,
                'error' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to save the approval.',
            ], 500);
        }

        // Email only after the commit; a failed email never undoes the approval
        if (!$isApprove) {
            $event = 'disapproved';
        } else if ($isSectionHeadStep) {
            $event = 'qas_head_approval';
        } else {
            $event = 'done';
        }

        $email = $this->sendCsrStatusMail($csr->id, $event, $globalUser, $step->id);

        return response()->json([
            'success' => true,
            'new_status' => $newCsrStatus ?? 4,
            'message' => $isApprove ? 'CSR approved.' : 'CSR disapproved.',
            'email' => $email,
        ]);
    }

    // First pending step of the CSR's current (highest) round; null when there are no approval rows or nothing is pending
    private function getPendingApprovalStep($approvals){
        $currentRound = $approvals->max('round');

        if ($currentRound === null) {
            return null;
        }

        return $approvals
            ->filter(function ($approval) use ($currentRound) {
                return (int) $approval->round === (int) $currentRound && (string) $approval->status === self::APPROVAL_PENDING;
            })
            ->sortBy('approval_level')
            ->first();
    }

    private function canActOnApprovalStep($step, $globalUser){
        if (!$step || !$globalUser || (int) $globalUser->status !== 0) {
            return false;
        }

        // Admin may act on either step (recorded in acted_by; assigned_user_id stays the original assignee)
        if ((int) $globalUser->position === 0) {
            return true;
        }

        if ((string) $step->approval_level === self::STEP_SECTION_HEAD) {
            return (int) $step->assigned_user_id === (int) $globalUser->id;
        }

        return $this->isQasHead($globalUser);
    }

    private function isQasHead($user){
        return (int) $user->position === 3 && (int) $user->status === 0 && $user->section === self::QAS_HEAD_SECTION;
    }

    // getApprovalStepLabel, getLatestDisapproval: see App\Support\CsrMailHelpers

    // file_type values ('pdf', 'excel', 'image') of the files saved on a review (csr_evidences.id)
    private function getSavedReviewFileTypes($evidenceId){
        return DB::table('csr_evidence_files')
            ->where('evidence_id', $evidenceId)
            ->whereNull('deleted_at')
            ->distinct()
            ->pluck('file_type')
            ->all();
    }

    /**
     * Which modal parts the user may change at the CSR's current status. Used by the save checks
     * (addCsrDocumentInfo) and sent to the modal (getCsrDocumentById), so both follow the same rules:
     *   dcc    - QAS DCC part:     DCC_PART_STATUSES (1 Pending), positions DCC_PART_POSITIONS
     *   review - Review Staff part: REVIEW_PART_STATUSES (2 For Review, 5 Disapproved), positions REVIEW_PART_POSITIONS
     * Every other status is view-only for that part; status buttons go through updateCsrDocumentStatus/actCsrApproval.
     */
    private function getEditableParts($csr, $globalUser){
        $position = $globalUser ? (int) $globalUser->position : null;
        $status = (int) $csr->status;

        return [
            'dcc' => in_array($status, self::DCC_PART_STATUSES, true) && in_array($position, self::DCC_PART_POSITIONS, true),
            'review' => in_array($status, self::REVIEW_PART_STATUSES, true) && in_array($position, self::REVIEW_PART_POSITIONS, true),
        ];
    }

    /**
     * Error response when a save may not change this part of the CSR, or null when it may.
     *   404 - CSR not found
     *   409 - the status changed since the modal was opened (posted loaded_status)
     *   422 - the part is not editable at this status
     *   403 - the user's position may not edit this part
     */
    private function rejectLockedPart($csr, Request $request, $part, $globalUser){
        if (!$csr) {
            return response()->json(['result' => '0', 'message' => 'CSR not found.'], 404);
        }

        $status = (int) $csr->status;
        $statusLabel = self::CSR_STATUS_LABELS[$status] ?? 'N/A';
        $loadedStatus = $request->input('loaded_status');

        if ($loadedStatus !== null && $loadedStatus !== '' && (int) $loadedStatus !== $status) {
            return response()->json(['result' => '0', 'message' => "This CSR was changed by someone else and is now {$statusLabel}. Please reload."], 409);
        }

        if ($this->getEditableParts($csr, $globalUser)[$part]) {
            return null;
        }

        $partLabel = $part === 'dcc' ? 'QAS DCC part' : 'Review Staff part';
        $editableStatuses = $part === 'dcc' ? self::DCC_PART_STATUSES : self::REVIEW_PART_STATUSES;

        if (!in_array($status, $editableStatuses, true)) {
            return response()->json(['result' => '0', 'error' => ['status' => ["The {$partLabel} can't be changed while this CSR is {$statusLabel}."]]], 422);
        }

        return response()->json(['result' => '0', 'error' => ['status' => ["You are not allowed to change the {$partLabel}."]]], 403);
    }

    // Same source and filters as the Document No. dropdown (getCsrDocumentList); null when not found
    private function findActiveCsrDocument($documentNo){
        if ($documentNo === null || $documentNo === '') {
            return null;
        }

        return DB::connection('mysql_rapid')
            ->table('tbl_active_docs')
            ->select('doc_no', 'doc_title', 'rev_no')
            ->where('doc_type', 'CSR')
            ->whereNull('deleted_at')
            ->where('doc_no', $documentNo)
            ->first();
    }

    private function getDuplicateRevisionMessage($documentNo, $revisionNo){
        return "Document No. {$documentNo} Rev. {$revisionNo} already exists.";
    }

    function uploadFile($file, $prefix = ''){
        if (!$file) return null;

        // Extract name + extension
        $originalName = $file->getClientOriginalName();
        $extension = strtolower($file->getClientOriginalExtension());
        // Generate system filename (the user's file name is only kept in original_name, for the UI)
        $storedFilename = $prefix . '_' . now()->format('YmdHis') . '_' . Str::random(8) . '.' . $extension;
        // Store file
        $path = $file->storeAs('public/file_attachments', $storedFilename);

        return [
            'original_name' => $originalName,   // 👈 for UI
            'stored_name' => $storedFilename,  // 👈 for system
            'path' => $path,
            'extension' => $extension
        ];
    }

    // Deletes files by storage path (uploadFile()['path'] style); missing files are skipped
    private function deleteStoredFiles(array $paths){
        foreach ($paths as $path) {
            if ($path && Storage::exists($path)) {
                Storage::delete($path);
            }
        }
    }

    // MySQL 1062 = duplicate entry for a unique key (here: csr_documents.active_revision_key)
    private function isDuplicateKeyError(\Throwable $e){
        return $e instanceof \Illuminate\Database\QueryException && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    //====================================== DOWNLOAD FILE ======================================
    public function downloadFile(Request $request, $id, $type){
        $file_name = CsrDocuments::with(['pdf_attachment_info', 'excel_attachment_info'])->where('id', $id)->first();

        if ($type === 'pdf') {
            $filename = $file_name->pdf_attachment_info->file_name;
        } else {
            $filename = $file_name->excel_attachment_info->file_name;
        }

        $filePath = storage_path() . "/app/public/file_attachments/" . $filename;
        $mimeType = mime_content_type($filePath);

        return response()->file($filePath, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => '0',
        ]);
    }

    //====================================== DOWNLOAD FILE ======================================
    public function downloadEvidenceFile(Request $request, $id, $type){
        $file_name = CsrEvidences::with(['review_pdf_info', 'review_excel_info', 'review_image_info'])->where('csr_id', $id)->first();

        if ($type === 'pdf') {
            $filename = $file_name->review_pdf_info->file_name;
        } else if(($type === 'excel')){
            $filename = $file_name->review_excel_info->file_name;
        } else if(($type === 'image')){
            $filename = $file_name->review_image_info->file_name;
        }

        $filePath = storage_path() . "/app/public/file_attachments/" . $filename;
        $mimeType = mime_content_type($filePath);

        return response()->file($filePath, [
            'Content-Type'        => $mimeType,
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => '0',
        ]);
    }

    public function viewImages(Request $request){
        $images = CsrEvidences::with(['review_image_info'])->where('csr_id', $request->review_id)->first();
        // return $images->review_image_info[0]->file_name;
        $review_image_info = [];

        foreach ($images->review_image_info as $image_info) {
            $path = 'app/public/file_attachments/' . $image_info->file_name;
            // $path = storage_path() . "/app/public/file_attachments/" . $image_info->filename;

            $review_image_info[] = [
                'url' => asset('storage/'. $path),
                'thumbnail_url' => asset('storage/'. $path),
            ];
        }

        return response()->json([
            [
                'review_image_info' => $review_image_info
            ]
        ]);
        
        return response()->json($file_name);
    }

    //====================================== EMAIL ======================================

    /**
     * Sends the email for a status event. Called only AFTER the change is committed, and never throws:
     * a failed email must not undo the status change. Every attempt is written to laravel.log.
     * Returns ['status' => sent|test|skipped|failed, 'message' => ...] for the browser.
     *
     * Events: for_review, for_approval, resubmitted_for_approval (5 -> 4), qas_head_approval, done, disapproved
     * $approvalId: the csr_approvals row that was just acted on (approve/disapprove events)
     */
    private function sendCsrStatusMail($csrId, $event, $globalUser, $approvalId = null){
        $logContext = ['csr_id' => $csrId, 'event' => $event, 'sent_by' => optional($globalUser)->id];
        $to = [];
        $cc = [];

        try {
            $csr = CsrDocuments::with([
                'customer_info',
                'review_info.reviewed_by_info',
                'approvals_info.assigned_user_info',
                'approvals_info.acted_by_info',
            ])->find($csrId);

            $approvals = $csr->approvals_info;
            $currentRound = $approvals->max('round');
            $sectionHeadStep = $approvals->where('round', $currentRound)->where('approval_level', self::STEP_SECTION_HEAD)->first();
            $qasHeadStep = $approvals->where('round', $currentRound)->where('approval_level', self::STEP_QAS_HEAD)->first();

            $originator = $this->getUserEmails([$csr->created_by], $logContext);
            $alwaysCc = $this->getAlwaysCcEmails($logContext);

            $details = []; // extra rows in the email, label => value
            $statusLabel = '';
            $subjectText = '';

            switch ($event) {
                case 'for_review':
                    $to = $this->getUserEmails($this->getSectionGroupUserIds($csr->business_process_list, $logContext), $logContext);
                    $cc = array_merge($originator, $alwaysCc);
                    $statusLabel = 'For Review';
                    $subjectText = 'For Review';
                    $details['Submitted by'] = optional($globalUser)->name;
                    $details['Submitted on'] = $this->formatMailDate(now());
                    break;

                case 'for_approval':
                case 'resubmitted_for_approval': // 5 -> 4: same recipients, plus the latest disapproval
                    $to = $this->getUserEmails([optional($sectionHeadStep)->assigned_user_id], $logContext);
                    $cc = array_merge($originator, $alwaysCc);
                    $statusLabel = 'For Approval (Section Head)';
                    $subjectText = $event === 'resubmitted_for_approval'
                        ? 'Resubmitted for Your Approval after Disapproval (Section Head)'
                        : 'For Your Approval (Section Head)';
                    $details['Reviewed by'] = optional(optional($csr->review_info)->reviewed_by_info)->name ?? 'N/A';
                    $details['Review date'] = $this->formatMailDate(optional($csr->review_info)->date_reviewed, false);
                    $details['Section Head approver'] = optional(optional($sectionHeadStep)->assigned_user_info)->name ?? 'N/A';

                    if ($event === 'resubmitted_for_approval') {
                        // CSRs disapproved before approver tracking have no row: shown as "Not recorded"
                        $lastDisapproval = $this->getLatestDisapproval($approvals);
                        $details['Disapproved by'] = $lastDisapproval ? $this->getApprovalActorName($lastDisapproval) : 'Not recorded';
                        $details['Disapproved at position'] = $lastDisapproval ? $this->getApprovalStepLabel($lastDisapproval->approval_level) : 'Not recorded';
                        $details['Disapproved on'] = $lastDisapproval ? $this->formatMailDate($lastDisapproval->acted_at) : 'Not recorded';
                        $details['Latest disapproval remarks'] = $lastDisapproval ? ($lastDisapproval->remarks ?: 'None') : 'Not recorded';
                        $details['Resubmitted by'] = optional($globalUser)->name;
                    }
                    break;

                case 'qas_head_approval':
                    $to = $this->getUserEmails($this->getQasHeadUserIds($logContext), $logContext);
                    $cc = array_merge($originator, $alwaysCc);
                    $statusLabel = 'For Approval (QAS Head)';
                    $subjectText = 'Waiting for QAS Head Approval';
                    $details['Section Head approval'] = $this->getApprovalActorName($sectionHeadStep) . ' on ' . $this->formatMailDate(optional($sectionHeadStep)->acted_at);
                    $details['Section Head remarks'] = optional($sectionHeadStep)->remarks ?: 'None';
                    break;

                case 'done':
                    $to = $originator;
                    $cc = array_merge($this->getYecRecipientEmails($logContext), $alwaysCc);
                    $statusLabel = 'Done';
                    $subjectText = 'Approved (Done)';
                    $details['Section Head'] = $this->getApprovalActorName($sectionHeadStep) . ' on ' . $this->formatMailDate(optional($sectionHeadStep)->acted_at);
                    $details['QAS Head'] = $this->getApprovalActorName($qasHeadStep) . ' on ' . $this->formatMailDate(optional($qasHeadStep)->acted_at);
                    break;

                case 'disapproved':
                    $disapproval = $approvals->firstWhere('id', $approvalId);
                    $stepLabel = $disapproval ? $this->getApprovalStepLabel($disapproval->approval_level) : 'N/A';

                    // The Review Staff of the CSR's section group(s) must act (update the review, resubmit); the originator is informed
                    $to = $this->getUserEmails($this->getSectionGroupUserIds($csr->business_process_list, $logContext), $logContext);
                    $cc = array_merge($originator, $alwaysCc);
                    $statusLabel = 'Disapproved';
                    $subjectText = 'Disapproved by ' . $stepLabel;
                    $details['Disapproved by'] = $this->getApprovalActorName($disapproval);
                    $details['Disapproved at position'] = $stepLabel;
                    $details['Disapproved on'] = $this->formatMailDate(optional($disapproval)->acted_at);
                    $details['Remarks'] = optional($disapproval)->remarks ?: 'None';
                    break;

                default:
                    \Log::warning('CSR email: unknown event, nothing sent', $logContext);
                    return null;
            }

            // Each address once per email; anyone in both lists stays in To only
            $to = $this->uniqueEmails($to);
            $cc = $this->uniqueEmails($cc, $to);

            if (empty($to) && !empty($cc)) {
                \Log::warning('CSR email: no To recipients, sending to the CC addresses instead', $logContext + ['cc' => $cc]);
                $to = $cc;
                $cc = [];
            }

            if (empty($to)) {
                \Log::warning('CSR email skipped: no valid recipients', $logContext);
                return ['status' => 'skipped', 'message' => 'Saved, but no email was sent because there are no valid recipients.'];
            }

            $subject = $this->cleanMailHeader(
                'CSR ' . $this->valueOrNA($csr->control_no)
                . ' | ' . $this->valueOrNA($csr->document_no) . ' Rev ' . $this->valueOrNA($csr->revision_no)
                . ' | ' . $subjectText
            );

            $viewData = [
                'csr' => $csr,
                'event' => $event,
                'statusLabel' => $statusLabel,
                'details' => $details,
                'link' => config('csr.mail_link'),
            ];

            // Test mode (default ON): the 'log' mailer writes the whole email to laravel.log instead of sending it
            $testMode = (bool) config('csr.mail_test_mode');
            $mailer = $testMode ? Mail::mailer('log') : Mail::mailer();

            $mailer->send('mail.csr_mail', $viewData, function ($message) use ($to, $cc, $subject) {
                $message->to($to)->subject($subject);

                if(!empty($cc)){
                    $message->cc($cc);
                }
            });

            \Log::info($testMode ? 'CSR email logged (test mode, not sent)' : 'CSR email sent', $logContext + [
                'to' => $to,
                'cc' => $cc,
                'subject' => $subject,
                'result' => 'success',
            ]);

            return [
                'status' => $testMode ? 'test' : 'sent',
                'message' => $testMode ? 'Email logged (test mode, not sent).' : 'Email sent.',
            ];
        } catch (\Throwable $e) {
            \Log::error('CSR email failed', $logContext + [
                'to' => $to,
                'cc' => $cc,
                'result' => 'failure',
                'error' => $e->getMessage(),
            ]);

            return ['status' => 'failed', 'message' => 'Saved, but the email could not be sent.'];
        }
    }

    // getUserEmails, getSectionGroupSections, getSectionGroupUserIds, getAlwaysCcEmails, isValidEmail, uniqueEmails,
    // cleanMailHeader, getApprovalActorName, formatMailDate, valueOrNA: see App\Support\CsrMailHelpers

    // Section Heads a CSR may be sent to: active, position 3, section in the CSR's group(s). Same list for every user, Admin included.
    private function getEligibleSectionHeads($businessProcess){
        $userSections = $this->getSectionGroupSections($businessProcess);

        if (empty($userSections)) {
            return collect();
        }

        return User::where('position', '3')
            ->where('status', 0)
            ->orderBy('name')
            ->get(['id', 'name', 'section'])
            ->filter(function ($user) use ($userSections) {
                return in_array(strtoupper(trim((string) $user->section)), $userSections, true);
            })
            ->values();
    }

    private function isEligibleSectionHead($userId, $businessProcess){
        return !empty($userId) && $this->getEligibleSectionHeads($businessProcess)->contains('id', (int) $userId);
    }

    private function getSectionHeadRejectMessage($businessProcess){
        return $this->getEligibleSectionHeads($businessProcess)->isEmpty()
            ? self::NO_SECTION_HEAD_MESSAGE . '. Sending for approval is blocked.'
            : 'The selected Section Head is inactive, not a Section Head, or not in this business process group. Select another Section Head in the review and save it before sending for approval.';
    }

    // QAS Head step: exact section QAD AND position 3, active only
    private function getQasHeadUserIds(array $logContext){
        $userIds = User::where('position', '3')
            ->where('status', 0)
            ->get(['id', 'section'])
            ->filter(function ($user) {
                return $user->section === self::QAS_HEAD_SECTION;
            })
            ->pluck('id')
            ->all();

        if (empty($userIds)) {
            \Log::warning('CSR email: no active QAS Head (section QAD, position 3)', $logContext);
        }

        return $userIds;
    }

    // Active YEC Email Recipients (master list)
    private function getYecRecipientEmails(array $logContext){
        $emails = [];

        foreach (YecEmailRecipients::where('status', 0)->get(['id', 'name', 'email']) as $recipient) {
            if (!$this->isValidEmail($recipient->email)) {
                \Log::warning('CSR email: YEC recipient skipped', $logContext + ['recipient_id' => $recipient->id, 'name' => $recipient->name, 'reason' => 'empty or invalid email']);
                continue;
            }

            $emails[] = trim($recipient->email);
        }

        return $emails;
    }
}
