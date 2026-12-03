@php $layout = 'layouts.super_user_layout'; @endphp
@extends($layout)
@section('title', 'Customer Specific Requirements (CSR)')
@section('content_page')
    <!-- Content Wrapper. Contains page content -->
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <section class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1>Customer Specific Requirements (CSR)</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a>
                            </li>
                            <li class="breadcrumb-item active">Customer Specific Requirements (CSR)</li>
                        </ol>
                    </div>
                </div>
            </div><!-- /.container-fluid -->
        </section>

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <!-- left column -->
                    <div class="col-sm-12">
                        <!-- general form elements -->
                        <div class="card card-dark">
                            <div class="card-header">
                                <h3 class="card-title">Customer Specific Requirements Module</h3>
                            </div>

                            <!-- Start Page Content -->
                            <div class="card-body">
                                {{-- <div class="float-sm-right ml-2">
                                    <button class="btn btn-success" id="btnShowExportReportModal">
                                        <i class="fa fa-initial-icon"></i> Export Report
                                    </button>
                                </div> --}}

                                {{-- @if ( $globalUser && in_array( $globalUser->position, [0,2,3])) --}}
                                    <div class="float-sm-right">
                                        <button class="btn btn-dark" id="btnShowAddCSR">
                                            <i class="fa fa-initial-icon"></i> Add CSR Document
                                        </button>
                                    </div>
                                {{-- @endif --}}

                                <div class="float-sm-left col-2">
                                    <label><strong>Filter Year : &nbsp;</strong></label>
                                    <input type="text" id="SearchYear" class="form-control" name="year" title="<?php echo date('Y'); ?>" value="<?php echo date('Y'); ?>">
                                </div>

                                <div class="float-sm-left mb-4 col-2">
                                    <label><strong>Month :</strong></label>
                                    <select class="form-control selectMonth" name="month_value" id="SelectMonth">
                                        <option value="<?php echo date('m'); ?>" readonly><?php echo date('F'); ?></option><!-- selected -->
                                        <option value="" selected>All</option>
                                        <option value="01">January</option>
                                        <option value="02">February</option>
                                        <option value="03">March</option>
                                        <option value="04">April</option>
                                        <option value="05">May</option>
                                        <option value="06">June</option>
                                        <option value="07">July</option>
                                        <option value="08">August</option>
                                        <option value="09">September</option>
                                        <option value="10">October</option>
                                        <option value="11">November</option>
                                        <option value="12">December</option>
                                    </select>
                                </div>

                                <div class="clearfix"></div>

                                {{-- Status tabs: the active one is sent as "tab" with every table request (see CsrDocuments.js) --}}
                                <ul class="nav nav-tabs mb-3" id="csrStatusTabs" role="tablist">
                                    <li class="nav-item" role="presentation">
                                        <button type="button" class="nav-link active" data-tab="pending" role="tab" aria-selected="true">Pending</button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button type="button" class="nav-link" data-tab="active" role="tab" aria-selected="false">Active</button>
                                    </li>
                                    <li class="nav-item" role="presentation">
                                        <button type="button" class="nav-link" data-tab="obsolete" role="tab" aria-selected="false">Obsolete</button>
                                    </li>
                                </ul>

                                {{-- Dashboard card filter (csr_documents?tab=pending&filter=...); shown by CsrDocuments.js --}}
                                <div class="mb-3 d-none" id="csrListFilterBar">
                                    <span class="badge bg-dark p-2 mr-2">Filter: <span id="csrListFilterLabel"></span></span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" id="btnClearCSRListFilter">&times; Clear filter</button>
                                </div>

                                <div class="table-responsive">
                                    <table id="tblCSR" class="table table-bordered table-striped table-hover" style="width: 100%;">
                                        <thead>
                                            <tr>
                                                <th style="width: 10%;">Action</th>
                                                <th style="width: 5%;">Status</th>
                                                <th style="width: 5%;" class="text-center">Contro No</th>
                                                <th style="width: 10%;" class="text-center">Document No.</th>
                                                <th style="width: 10%;" class="text-center">Customer Name</th>
                                                <th style="width: 10%;"  class="text-center">Business Process</th>
                                                <th style="width: 10%;" class="text-center">Date Applied</th>
                                                <th style="width: 5%;" class="text-center">Document Rev No.</th>
                                                <th style="width: 15%;" class="text-center">Change Description</th>
                                                <th style="width: 20%;" class="text-center">Prepared By</th>
                                            </tr>
                                        </thead>
                                    </table>
                                </div>
                            </div>
                            <!-- !-- End Page Content -->

                        </div>
                        <!-- /.card -->
                    </div>
                </div>
                <!-- /.row -->
            </div><!-- /.container-fluid -->
        </section>
        <!-- /.content -->
    </div>
    <!-- /.content-wrapper -->

    <!-- MODALS -->
    <div class="modal fade" id="modalCSR" data-bs-backdrop="static" tabindex="-1" role="dialog">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">

                <!-- MODAL HEADER -->
                <div class="modal-header">
                    <h4 class="modal-title">
                        <i class="fa fa-file-text-o"></i>
                        CSR Document Information
                    </h4>

                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <div class="modal-body">

                    {{-- Latest disapproval: shown at Disapproved and after a resubmission, and the latest SCM disapproval at For QAS Review / For SCM Approval (renderCSRDisapprovalNotice in CsrDocuments.js) --}}
                    <div class="alert d-none mb-3" id="csrDisapprovalNotice" role="alert"></div>

                    <!-- ===================================================== -->
                    <!-- QAS DCC -->
                    <!-- ===================================================== -->

                    <div class="card mb-3" id="cardQasDcc">
                        <div class="card-header p-2">
                            <button type="button" class="btn btn-link btn-block text-left" data-bs-toggle="collapse" data-bs-target="#collapsePart1" aria-expanded="true">
                                <i class="fa fa-file-text-o mr-2"></i>
                                <strong>QAS DCC</strong>
                                <i class="fa fa-chevron-down float-right"></i>
                            </button>
                        </div>

                        <div id="collapsePart1" class="collapse show">
                            <div class="card-body">
                                <form method="post" id="formCSR" enctype="multipart/form-data" autocomplete="off">
                                    @csrf
                                    <input type="hidden" name="process" value="qas_dcc">
                                    <input type="hidden" id="txtCSRId" name="csr_document_id">
                                    {{-- Status the modal was opened with; the server answers 409 if it changed since --}}
                                    <input type="hidden" id="txtCSRLoadedStatus" name="loaded_status">
                                    <div class="modal-body">
                                        <div class="row">
                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label>Control No</label>
                                                    <input type="text" class="form-control" name="control_no" id="controlNo" placeholder="Auto Generate" readonly>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <label class="text-center font-weight-bold d-block">Document Details</label>
                                            <hr>
                                            <div class="col-sm-4">
                                                <div class="form-group">
                                                    <label>Document No.</label>
                                                    {{-- Options come from get_csr_document_list; Title and Rev No. are auto-filled from the selection --}}
                                                    <select class="form-control select2bs5 selectDocumentNo" name="document_no" id="documentNo" required>
                                                        <option value="" disabled selected> Select Document No. </option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label>Document Title</label>
                                                    <input type="text" class="form-control" name="document_title" id="documentTitle" readonly>
                                                </div>
                                            </div>
                                            <div class="col-sm-2">

                                                <div class="form-group">
                                                    <label>Rev No.</label>
                                                    <input type="text" class="form-control" name="rev_no" id="revNo" readonly>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">
                                            <label class="text-center font-weight-bold d-block">CSR Details</label>
                                            <hr>
                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label>Customer Name</label>
                                                    <select class="form-control select2bs5 selectCustomer" name="customer" id="customer" required> {{-- AUTO GENERATE --}}
                                                        <option value="" disabled selected> Select Customer </option>
                                                    </select>
                                                </div>

                                                <div class="form-group">
                                                    <label>Business Process / Section</label>
                                                    {{-- One or more; options = config('csr.business_processes'), the same list the server accepts --}}
                                                    {{-- Select2 is set up in CsrDocuments.js (dropdownParent = this form), not by the modal's .select2bs5 setup --}}
                                                    <select class="form-control" name="business_process[]" id="businessProcess" multiple required data-placeholder="Select one or more Business Process / Section">
                                                        @foreach (config('csr.business_processes', []) as $businessProcessOption)
                                                            <option value="{{ $businessProcessOption }}">{{ $businessProcessOption }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>

                                                <div class="form-group">
                                                    <label>Email Recipients</label>
                                                    {{-- Options = active YEC recipients of the selected business processes (config csr.yec_section_groups), reloaded on change --}}
                                                    {{-- Select2 is set up in CsrDocuments.js (dropdownParent = this form), not by the modal's .select2bs5 setup --}}
                                                    <select class="form-control selectRecipients" name="recipients[]" id="selectRecipients" multiple required>
                                                    </select>
                                                    <small class="form-text text-muted csr-recipients-hint d-none"></small>
                                                </div>
                                            </div>

                                            <div class="col-sm-6">
                                                <div class="form-group">
                                                    <label>Date Applied</label>
                                                    <input type="date" class="form-control" name="date_applied" id="dateApplied" required>
                                                </div>

                                                <div class="form-group">
                                                    <label>Description of Change</label>
                                                    <textarea class="form-control" name="change_description" id="changeDescription" style="height: 38px;" required></textarea>
                                                </div>

                                                <div class="form-group">
                                                    <label>Review Due Date</label>
                                                    <input type="date" class="form-control" name="review_due_date" id="reviewDueDate" required>
                                                </div>
                                            </div>

                                            <label class="text-center font-weight-bold d-block">Attachments</label>
                                            <hr>

                                            <div class="col-sm-6">
                                                <!--PDF ATTACHMENT-->
                                                <div class="form-group">
                                                    <div class="form-control-label" id="pdfAttachmentDiv"></div>
                                                    <input type="file" class="form-control" name="pdf_attachment" id="pdfAttachment" accept=".pdf" required>
                                                    <input type="text" class="form-control d-none" name="pdf_attachment_filename" id="pdfAttachmentFileName" readonly>
                                                    <div class="form-group form-check d-none m-0" id="btnReuploadPdfTriggerDiv">
                                                        <input type="checkbox" class="form-check-input d-none" id="btnReuploadPdfTrigger">
                                                        <label class="d-none" id="btnReuploadPdfTriggerLabel"> Re-upload CSR Manual - DCC (PDF)</label>
                                                    </div>
                                                </div>

                                                <div class="form-group">
                                                    <label>Prepared By</label>
                                                    {{-- <input type="text" class="form-control" name="prepared_by" id="preparedById" value="{{ $globalUser->rapidx_emp_id }}" hidden>
                                                    <input type="text" class="form-control" id="preparedByName" value="{{ $globalUser->name }}" readonly> --}}
                                                    <input type="text" class="form-control" name="prepared_by" id="preparedById" value="" hidden>
                                                    <input type="text" class="form-control" id="preparedByName" value="" placeholder="Auto Generate" readonly>
                                                </div>
                                            </div>

                                            <div class="col-sm-6">
                                                <!--EXCEL ATTACHMENT-->
                                                <div class="form-group">
                                                    <div class="form-control-label" id="excelAttachmentDiv"></div>
                                                    <input type="file" class="form-control" name="excel_attachment" id="excelAttachment" accept=".xlsx,.xls" required>
                                                    <input type="text" class="form-control d-none" name="excel_attachment_filename" id="excelAttachmentFileName" readonly>
                                                    <div class="form-group form-check d-none m-0" id="btnReuploadExcelTriggerDiv">
                                                        <input type="checkbox" class="form-check-input d-none" id="btnReuploadExcelTrigger">
                                                        <label class="d-none" id="btnReuploadExcelTriggerLabel"> Re-upload CSR Matrix - DCC (Excel)</label>
                                                    </div>
                                                </div>

                                                <div class="form-group">
                                                    <label>Remarks</label>
                                                    <textarea class="form-control" name="remarks" id="remarks" style="height: 38px;"></textarea>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="text-right"id="modalCSRPart1Footer">
                                        <!-- <button type="button" class="btn btn-default" data-bs-dismiss="modal">Close</button> -->
                                        <button type="submit" id="btnSubmitCSRPart1" class="btn btn-success"><i class="fa fa-check"></i>Save CSR</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- ===================================================== -->
                    <!-- QAS REVIEW / SCM APPROVAL (Steps 3-4; filled by populateQasScm in CsrDocuments.js) -->
                    <!-- ===================================================== -->

                    <div class="card mb-3 d-none" id="cardQasScm">
                        <div class="card-header p-2">
                            <button type="button" class="btn btn-link btn-block text-left" data-bs-toggle="collapse" data-bs-target="#collapseQasScm" aria-expanded="false">
                                <i class="fa fa-clipboard-check mr-2"></i>
                                <strong>QAS Review / SCM Approval</strong>
                                <i class="fa fa-chevron-down float-right"></i>
                            </button>
                        </div>

                        <div id="collapseQasScm" class="collapse">
                            <div class="card-body">
                                {{-- Downloads (logged): the CSR Manual and the latest CSR Matrix --}}
                                <div class="mb-3" id="qasScmDownloads"></div>

                                {{-- CSR Matrix versions: v1 = DCC, then each QAS upload --}}
                                <h6 class="mb-2"><i class="fa fa-layer-group"></i> CSR Matrix Versions</h6>
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm table-bordered mb-0">
                                        <thead>
                                            <tr>
                                                <th>Version</th>
                                                <th>Source</th>
                                                <th>File</th>
                                                <th>Uploaded By</th>
                                                <th>Date</th>
                                                <th>Remarks</th>
                                                <th></th>
                                            </tr>
                                        </thead>
                                        <tbody id="tblCSRMatrixVersionsBody">
                                            <tr><td colspan="7" class="text-center">No CSR Matrix uploaded</td></tr>
                                        </tbody>
                                    </table>
                                </div>

                                {{-- QAS Staff only, at For QAS Review (permissions.edit_qas) --}}
                                <form method="post" id="formCSRQasMatrix" class="d-none border rounded p-2 mb-3" enctype="multipart/form-data" autocomplete="off">
                                    @csrf
                                    <input type="hidden" name="csr_document_id" id="txtCSRIdQas">
                                    <input type="hidden" name="loaded_status" id="txtCSRLoadedStatusQas">

                                    <div class="row">
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label for="matrixExcelAttachment">Updated CSR Matrix - QAS (Excel) <span class="text-danger">*</span></label>
                                                <input type="file" class="form-control" name="matrix_excel_attachment" id="matrixExcelAttachment" accept=".xlsx,.xls" required>
                                                <small class="form-text text-muted">Saved as a new version. Earlier versions are kept.</small>
                                            </div>
                                        </div>
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label for="matrixRemarks">Upload Remarks</label>
                                                <textarea class="form-control" name="matrix_remarks" id="matrixRemarks" style="height: 38px;" maxlength="1000"></textarea>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="text-right">
                                        <button type="submit" id="btnUploadMatrixVersion" class="btn btn-primary">
                                            <i class="fa fa-upload"></i> Upload New Version
                                        </button>
                                        <button type="button" id="btnSubmitScmModal" class="btn btn-success">
                                            <i class="fa fa-paper-plane"></i> Submit for SCM Approval
                                        </button>
                                    </div>
                                </form>

                                {{-- SCM submissions and decisions --}}
                                <h6 class="mb-2"><i class="fa fa-user-check"></i> SCM Approval History</h6>
                                <div class="table-responsive mb-3">
                                    <table class="table table-sm table-bordered mb-0">
                                        <thead>
                                            <tr>
                                                <th title="1 = first submission to SCM, 2 = after the first SCM disapproval, and so on">Round <i class="fa fa-info-circle"></i></th>
                                                <th>Matrix Version</th>
                                                <th>Submitted By</th>
                                                <th>Decision</th>
                                                <th>Decided By</th>
                                                <th>Date</th>
                                                <th>Remarks</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tblCSRScmApprovalsBody">
                                            <tr><td colspan="7" class="text-center">No SCM approval records</td></tr>
                                        </tbody>
                                    </table>
                                </div>

                                {{-- Activity log (Steps 3-4) --}}
                                <button type="button" class="btn btn-sm btn-outline-secondary mb-2" data-bs-toggle="collapse" data-bs-target="#collapseQasScmLog" aria-expanded="false">
                                    <i class="fa fa-history"></i> Activity Log (<span id="qasScmLogCount">0</span>)
                                </button>
                                <div id="collapseQasScmLog" class="collapse">
                                    <div class="table-responsive" style="max-height: 250px; overflow-y: auto;">
                                        <table class="table table-sm table-bordered mb-0">
                                            <thead>
                                                <tr>
                                                    <th>Date</th>
                                                    <th>User</th>
                                                    <th>Action</th>
                                                    <th>Stage</th>
                                                    <th>File</th>
                                                    <th>Remarks</th>
                                                </tr>
                                            </thead>
                                            <tbody id="tblCSRActivityLogBody">
                                                <tr><td colspan="6" class="text-center">No activity recorded</td></tr>
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- ===================================================== -->
                    <!-- REVIEW STAFF -->
                    <!-- ===================================================== -->

                    <div class="card mb-3" id="cardReviewStaff">
                        <div class="card-header p-2">
                            <button type="button" class="btn btn-link btn-block text-left" data-bs-toggle="collapse" data-bs-target="#collapsePart2" aria-expanded="false">
                                <i class="fa fa-search mr-2"></i>
                                <strong>Review Staff</strong>
                                <i class="fa fa-chevron-down float-right"></i>
                            </button>
                        </div>

                        <div id="collapsePart2" class="collapse">
                            <div class="card-body">
                                <form method="post" id="formCSRReviewStaff" enctype="multipart/form-data" autocomplete="off">
                                    @csrf
                                    <input type="hidden" name="csr_document_id" id="txtCSRIdReviewStaff">
                                    <input type="hidden" name="csr_evidence_id" id="txtCSREvidenceIdReviewStaff">
                                    <input type="hidden" name="loaded_status" id="txtCSRLoadedStatusReviewStaff">
                                    <input type="hidden" name="process" value="review_staff">

                                    <div class="row">
                                        <!-- REVIEW DATE -->
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label>Review Date</label>
                                                <input type="date" class="form-control" name="review_date" id="reviewDate">
                                            </div>
                                        </div>

                                        <!-- REVIEWED BY -->
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label>Reviewed By</label>
                                                <input type="hidden" name="reviewed_by" id="reviewedById">
                                                <input type="text" class="form-control" id="reviewedByName" placeholder="Auto Generate" readonly>
                                            </div>
                                        </div>
                                    </div>

                                    <hr>

                                    <!-- REVIEW ATTACHMENTS -->
                                    <h6 class="mb-3"> 
                                        <i class="fa fa-paperclip"></i> Review Attachments 
                                    </h6>

                                    <div class="row">
                                        <!-- REVIEW PDF -->
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <div class="form-control-label" id="reviewPdfAttachmentDiv"></div>
                                                <input type="file" class="form-control" name="review_pdf_attachment" id="reviewPdfAttachment" accept=".pdf" required>
                                                <input type="text" class="form-control d-none" name="review_pdf_attachment_filename" id="reviewPdfAttachmentFileName" readonly>
                                                <div class="form-group form-check d-none m-0" id="btnReuploadReviewPdfTriggerDiv">
                                                    <input type="checkbox" class="form-check-input d-none" id="btnReuploadReviewPdfTrigger">
                                                    <label class="d-none" id="btnReuploadReviewPdfTriggerLabel"> Re-upload Training Records - Review (PDF)</label>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- REVIEW PDF -->
                                        <!-- <div class="col-sm-6">
                                            <div class="form-group">
                                                <label>PDF Attachment</label>
                                                <div id="reviewPdfAttachmentDiv" class="form-control-label mb-1"></div>
                                                <input type="file" class="form-control" name="review_pdf_attachment" id="reviewPdfAttachment" accept=".pdf">
                                            </div>
                                        </div> -->

                                        <!-- REVIEW EXCEL -->
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <div class="form-control-label" id="reviewExcelAttachmentDiv"></div>
                                                <input type="file" class="form-control" name="review_excel_attachment" id="reviewExcelAttachment" accept=".xlsx,.xls" required>
                                                <input type="text" class="form-control d-none" name="review_excel_attachment_filename" id="reviewExcelAttachmentFileName" readonly>
                                                <div class="form-group form-check d-none m-0" id="btnReuploadReviewExcelTriggerDiv">
                                                    <input type="checkbox" class="form-check-input d-none" id="btnReuploadReviewExcelTrigger">
                                                    <label class="d-none" id="btnReuploadReviewExcelTriggerLabel"> Re-upload CSR Matrix - Review (Excel)</label>
                                                </div>
                                            </div>
                                        </div>
                                        
                                        <!-- <div class="col-sm-6">
                                            <div class="form-group">
                                                <label>Excel Attachment</label>
                                                <div id="reviewExcelAttachmentDiv" class="form-control-label mb-1"></div>
                                                <input type="file" class="form-control" name="review_excel_attachment" id="reviewExcelAttachment" accept=".xlsx,.csv">
                                            </div>
                                        </div> -->

                                        <!-- REVIEW IMAGES -->
                                        <!-- <div class="col-sm-6">
                                            <div class="form-group">
                                                <div class="form-control-label" id="reviewImageAttachmentDiv"></div>
                                                <input type="file" class="form-control" name="review_image_attachment[]" id="reviewImageAttachment" accept="image/*" multiple>
                                                <input type="text" class="form-control d-none" name="review_image_attachment_filename[]" id="reviewImageAttachmentFileName" readonly>
                                                <div class="form-group form-check d-none m-0" id="btnReuploadReviewImageTriggerDiv">
                                                    <input type="checkbox" class="form-check-input d-none" id="btnReuploadReviewImageTrigger">
                                                    <label class="d-none" id="btnReuploadReviewImageTriggerLabel"> Re-upload Image Files</label>
                                                </div>
                                                <small class="form-text text-muted"> You may select multiple images. </small>
                                            </div>
                                        </div> -->
                                        
                                        <!-- <div class="col-sm-6">
                                            <div class="form-group">
                                                <label>Image Attachments</label>
                                                <input type="file" class="form-control" name="review_image_attachments[]" id="reviewImageAttachments" accept="image/*" multiple>

                                                <small class="form-text text-muted"> You may select multiple images. </small>
                                            </div>
                                        </div> -->
                                       
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label>Section Head</label>
                                                <select class="form-control selectSectionHead" name="section_head" id="sectionHead" required></select>
                                            </div>
                                        </div>

                                        <!-- REVIEW REMARKS -->
                                        <div class="col-sm-6">
                                            <div class="form-group">
                                                <label>Review Remarks</label>
                                                <textarea class="form-control" name="review_remarks" id="reviewRemarks" style="height: 38px;"></textarea>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- REVIEW BUTTON -->
                                    <div class="text-right" id="modalCSRPart2Footer">
                                        <button type="submit" id="btnSubmitCSRPart2" class="btn btn-primary">
                                            <i class="fa fa-check"></i> Save Review
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>

                    <!-- ===================================================== -->
                    <!-- APPROVERS (csr_approvals, filled by renderCSRApprovers) -->
                    <!-- ===================================================== -->

                    <div class="card mb-3" id="cardApprovers">
                        <div class="card-header p-2">
                            <button type="button" class="btn btn-link btn-block text-left" data-bs-toggle="collapse" data-bs-target="#collapseApprovers" aria-expanded="true">
                                <i class="fa fa-users mr-2"></i>
                                <strong>Approvers</strong>
                                <i class="fa fa-chevron-down float-right"></i>
                            </button>
                        </div>

                        <div id="collapseApprovers" class="collapse show">
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-sm table-bordered mb-0">
                                        <thead>
                                            <tr>
                                                {{-- csr_approvals.round: approval attempt, not the document's revision_no --}}
                                                <th title="Approval attempt: 1 = first time sent for approval, 2 = after the first resubmission, and so on. This is not the Document Rev No.">
                                                    Approval Rev. <i class="fa fa-info-circle"></i>
                                                </th>
                                                <th>Position</th>
                                                <th>Approver</th>
                                                <th>Decision</th>
                                                <th>Date</th>
                                                <th>Remarks</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tblCSRApproversBody">
                                            <tr><td colspan="6" class="text-center">No approval records</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- MODAL FOOTER -->
                <div class="modal-footer">
                    <div class="row col-md-12">
                        <!-- <button type="button" class="btn btn-default" data-bs-dismiss="modal"> Close </button> -->
                        <!-- </div> -->
                        <div class="col-md-6 justify-content-start">
                            <button type="button" class="btn btn-default" data-bs-dismiss="modal">Close</button>
                        </div>

                        <div class="col-md-6 justify-content-end">
                            {{-- Step 4 (For SCM Approval, permissions.act_scm) --}}
                            <button type="button" id="btnScmApproved" class="btn btn-success float-right d-none">
                                <i class="fa fa-thumbs-up"></i> SCM Approve
                            </button>

                            <button type="button" id="btnScmDisapproved" class="btn btn-danger float-right d-none mr-2">
                                <i class="fa fa-thumbs-down"></i> SCM Disapprove
                            </button>

                            {{-- Steps 7-8 (For Approval, permissions.act_approval) --}}
                            <button type="button" id="btnApproved" class="btn btn-success float-right d-none">
                                <i class="fa fa-thumbs-up"></i> Approved
                            </button>

                            <button type="button" id="btnDisapproved" class="btn btn-danger float-right d-none mr-2">
                                <i class="fa fa-thumbs-down"></i> Disapproved
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- /.modal -->

    <!-- REVIEW IMAGES MODAL -->
    <div class="modal fade" id="reviewImagesModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title">Review Images</h5>
                    <button type="button" class="close" data-bs-dismiss="modal">
                        <span>&times;</span>
                    </button>
                </div>

                <div class="modal-body">
                    <div id="reviewImagesGallery"
                        class="row">
                        <!-- Images loaded dynamically -->
                    </div>
                </div>

            </div>
        </div>
    </div>
@endsection

@section('js_content')
    <script type="text/javascript">

    </script>
@endsection

