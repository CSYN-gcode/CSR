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
use App\Services\CsrDocumentLookupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use Maatwebsite\Excel\Facades\Excel;
// use App\Exports\ExportCsrDocument;
use Illuminate\Support\Facades\Cache;

class CsrDocumentController extends Controller
{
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

    public function viewCsrDocumentInfo(Request $request){
        $globalUser = session('global_user');
        // $position = optional($globalUser)->position;
        // return $position;
        // $csr_details = CsrDocuments::with(['prepared_by_info'])->orderBy('id', 'DESC')->get();
        $csr_query = CsrDocuments::with(['customer_info','prepared_by_info','review_info'])->whereNull('csr_documents.deleted_at');
        $csr_details = $this->applyStatusTabFilter($csr_query, $request->input('tab', 'pending'))->orderBy('csr_documents.id', 'DESC')->get();

        return DataTables::of($csr_details)
        ->addColumn('action', function($csr_details) use ($globalUser){
            $result = "";
            $result .= "<center>";

            $canManage  = $globalUser && in_array($globalUser->position, [0,1,2,3]);
            $canReviewCSR  = $globalUser->position == 0 || $globalUser->position == 2; //SuperAdmin & Reviewing Authority only is allowed
            $canApproveCSR  = $globalUser->position == 0 || $globalUser->position == 3; //SuperAdmin & Approving Authority only is allowed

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
                if($canApproveCSR){
                    $result .= $this->actionButton('btn-success btnView', 'fas fa-check-square', $id, 'mr-1', 'true');
                }else{
                    $result .= $this->actionButton('btn-info btnView', 'fas fa-eye', $id, 'mr-1');
                }
            }else if ($isDisapproved){
                $result .= $this->actionButton('btn-secondary btnEdit', 'fas fa-edit', $id, 'mr-1');
                $result .= $this->actionButton('btn-success btnFinalSubmit', 'fas fa-check-square', $id, 'mr-1');
                $result .= $this->actionButton('btn-danger btnDisable', 'fa-ban', $id);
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
                $result .= "<span class='badge rounded-pill bg-warning'>For Approval</span>";
            }else if($csr_details->status == 5){
                $result .= "<span class='badge rounded-pill bg-danger'>Disapproved</span>";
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

    public function addCsrDocumentInfo(Request $request, CsrDocumentLookupService $documentLookup){
        $globalUser = session('global_user');
        $process = $request->process;
        
        if ($process === 'qas_dcc') {
            $isEdit = isset($request->csr_document_id);

            $validation = [
                'customer' => 'required',
                'business_process' => 'required',
                'date_applied' => 'required',
                'change_description' => 'required',
                'review_due_date' => 'required|date',
                'recipients' => 'required|array|min:1',
                'recipients.*' => 'exists:yec_email_recipients,id',

                'pdf_attachment' => [
                    'nullable',
                    'file',
                    'mimes:pdf',
                    'mimetypes:application/pdf',
                    'max:10240', // KB = 10 MB
                ],

                'excel_attachment' => [
                    'nullable',
                    'file',
                    'mimes:xlsx,xls,csv',
                    'max:10240',
                ],

                // 'prepared_by' => 'required',
                // 'remarks' => 'required'
            ];

            // Document No. is only chosen on ADD; it can't be changed on EDIT
            if (!$isEdit) {
                $validation['document_no'] = 'required';
            }

            $messages = [
                'pdf_attachment.uploaded'  => 'The CSR Manual (PDF) failed to upload. It may be larger than the server allows.',
                'pdf_attachment.file'      => 'The CSR Manual (PDF) must be a file.',
                'pdf_attachment.mimes'     => 'The CSR Manual must be a PDF file (.pdf).',
                'pdf_attachment.mimetypes' => 'The CSR Manual must be a PDF file (.pdf).',
                'pdf_attachment.max'       => 'The CSR Manual (PDF) may not be larger than 10 MB.',
            ];

            $data = $request->all();
            $validator = Validator::make($data, $validation, $messages);

            if ($validator->fails()) {
                return response()->json(['result' => '0', 'error' => $validator->messages()]);
            }else{
                $document = null;

                if (!$isEdit) {
                    // Title and Rev No. always come from the lookup, never from the (readonly) posted fields
                    $document = $documentLookup->find($request->document_no);

                    if ($document === null) {
                        return response()->json(['result' => '0', 'error' => ['document_no' => ['The selected Document No. was not found.']]]);
                    }

                    // Friendly early message only; the unique active_revision_key column is what guarantees it
                    $isDuplicate = CsrDocuments::whereNull('deleted_at')
                        ->whereRaw('UPPER(document_no) = ?', [strtoupper($document['document_no'])])
                        ->whereRaw('UPPER(revision_no) = ?', [strtoupper($document['rev_no'])])
                        ->where('status', '<>', 3)
                        ->exists();

                    if ($isDuplicate) {
                        return response()->json(['result' => '0', 'error' => ['document_no' => ["Document No. {$document['document_no']} Rev. {$document['rev_no']} already exists."]]]);
                    }
                }

                DB::beginTransaction();
                $oldFilesToDelete = []; // removed only after the commit succeeds
                $newStoredFiles = [];   // removed if the save fails

                try{
                    if ($isEdit) {
                        // EDIT keeps the row's own control number (also used to name uploaded files)
                        $control_number = CsrDocuments::where('id', $request->csr_document_id)->value('control_no');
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
                            'business_process' => $request->business_process,
                            'date_applied' => $request->date_applied,
                            'change_description' => $request->change_description,
                            'review_due_date' => $request->review_due_date,
                            'prepared_by' => $globalUser->id,
                            'remarks' => $request->remarks,
                        );

                        if(isset($request->csr_document_id)){ // EDIT
                            $csr_data_array['last_updated_by'] = $globalUser->id;
                            $csr_data_array['updated_at'] = now();
                            $csr_document_id = $request->csr_document_id;
                            CsrDocuments::where('id', $request->csr_document_id)->update($csr_data_array);
                        }else{ // ADD
                            $csr_data_array['created_by'] = $globalUser->id;
                            $csr_data_array['created_at'] = now();
                            $csr_data_array['control_no'] = $control_number;
                            $csr_data_array['document_no'] = $document['document_no'];
                            $csr_data_array['document_title'] = $document['title'];
                            $csr_data_array['revision_no'] = $document['rev_no'];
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

                    // Lost the race against another save of the same Document No. + Rev No.
                    if ($document !== null && $this->isDuplicateKeyError($e)) {
                        return response()->json(['result' => '0', 'error' => ['document_no' => ["Document No. {$document['document_no']} Rev. {$document['rev_no']} already exists."]]]);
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
                'review_pdf_attachment' => [
                    'nullable',
                    'file',
                    'mimes:pdf',
                    'max:10240',
                ],
                'review_excel_attachment' => [
                    'nullable',
                    'file',
                    'mimes:xlsx,xls,csv',
                    'max:10240',
                ],
                'review_image_attachments.*' => [
                    'nullable',
                    'file',
                    'mimes:jpg,jpeg,png,gif,webp',
                    'max:10240',
                ],
            ];

            $data = $request->all();
            $validator = Validator::make($data, $validation);

            if ($validator->fails()) {
                return response()->json(['result' => '0', 'error' => $validator->messages()]);
            }else{
                DB::beginTransaction();
                $oldFilesToDelete = []; // removed only after the commit succeeds
                $newStoredFiles = [];   // removed if the save fails

                try{
                    $control_number = CsrDocuments::where('id', $request->csr_document_id)->value('control_no');
                    // return $control_number;
                    // }elseif ($process === 'review_staff') {
                        // Save Review Staff information

                        $csr_data_array = array(
                            'csr_id' => $request->csr_document_id,
                            'reviewed_by' => $globalUser->id,
                            'date_reviewed' => $request->review_date,
                            'section_head' => $request->section_head,
                            'remarks' => $request->review_remarks,
                        );

                        if(isset($request->csr_evidence_id)){ // EDIT
                            $csr_data_array['last_updated_by'] = $globalUser->id;
                            $csr_data_array['updated_at'] = now();
                            $csr_evidence_id = $request->csr_evidence_id;
                            CsrEvidences::where('id', $request->csr_evidence_id)->update($csr_data_array);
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

    public function getCsrDocumentById(Request $request){
        return CsrDocuments::with(['customer_info',
            'pdf_attachment_info',
            'excel_attachment_info',
            'prepared_by_info',
            'email_recipients_info',
            // 'review_info',
            'review_info.review_pdf_info',
            'review_info.review_excel_info',
            'review_info.review_image_info',
            'review_info.reviewed_by_info',
            'review_info.section_head_info'
        ])->where('id', $request->id)->first();
        // return CsrDocuments::where('id', $request->id)->first();
    }

    // Document No. dropdown (Title and Rev No. are auto-filled from the same entry)
    public function getCsrDocumentList(CsrDocumentLookupService $documentLookup){
        return response()->json($documentLookup->all());
    }

    // Lives here (not in YecEmailRecipientsController) so it isn't limited to that module's positions
    public function getCsrEmailRecipients(Request $request){
        return YecEmailRecipients::where('status', 0)->orderBy('name')->get(['id', 'name', 'email', 'section']);
    }

    // Users with position 3 (Section Head)
    public function getCsrSectionHeads(Request $request){
        return User::where('position', '3')->where('status', 0)->orderBy('name')->get(['id', 'name', 'section']);
    }

    public function updateCsrDocumentStatus(Request $request){
        DB::beginTransaction();

        try {
            $csr = CsrDocuments::findOrFail($request->id);

            // Toggle status between 1 (Active) and 3 (Inactive)
            $csr->status = $request->new_status;
            $csr->save();

            DB::commit(); // ✅ commit here

            return response()->json([
                'success' => true,
                'new_status' => $csr->status,
                'message' => 'CSR status updated successfully.'
            ]);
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
}
