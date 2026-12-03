    const $csrParts = {
        1: () => ({ $scope: $('#formCSR'),      ui: ['#modalCSRPart1Footer', '#btnSubmitCSRPart1'] }),
        2: () => ({ $scope: $('#formCSRReviewStaff'), ui: ['#modalCSRPart2Footer', '#btnSubmitCSRPart2'] }),
        3: () => ({ $scope: $('#formCSRReviewStaff'), ui: [$('#cardQasDcc')] }),
        4: () => ({ $scope: $('#formCSRReviewStaff'), ui: [$('#cardReviewStaff')] }),
    };

/* ---------- Status tabs (Pending / Active / Obsolete) ---------- */

const CSR_TABS = ['pending', 'active', 'obsolete'];
const CSR_TAB_STORAGE_KEY = 'csrDocumentsTab';

// localStorage can be blocked (private mode, policies), so always fall back to Pending
function getSavedCSRTab() {
    try {
        const tab = localStorage.getItem(CSR_TAB_STORAGE_KEY);
        return CSR_TABS.includes(tab) ? tab : 'pending';
    } catch (e) {
        return 'pending';
    }
}

function saveCSRTab(tab) {
    try {
        localStorage.setItem(CSR_TAB_STORAGE_KEY, tab);
    } catch (e) {
        // Not persisted; the tab still works for this page view
    }
}

function getActiveCSRTab() {
    return $('#csrStatusTabs .nav-link.active').data('tab') || 'pending';
}

function setActiveCSRTab(tab) {
    $('#csrStatusTabs .nav-link').each(function () {
        const isActive = $(this).data('tab') === tab;
        $(this).toggleClass('active', isActive).attr('aria-selected', String(isActive));
    });
}

/* ---------- Dashboard card filter (csr_documents?tab=pending&filter=...) ---------- */

// Same keys as CsrDocumentController::applyListFilter; labels match the dashboard cards
const CSR_LIST_FILTERS = {
    pending_only: 'Pending (not yet submitted)',
    for_qas_review: 'For QAS Review',
    for_scm_approval: 'For SCM Approval',
    overdue: 'Overdue (For Review / Disapproved)',
    for_approval: 'For Approval',
};
let csrListFilter = null; // sent as "filter" with every table request

function getCSRUrlParam(name) {
    try {
        return new URLSearchParams(window.location.search).get(name);
    } catch (e) {
        return null;
    }
}

// A ?tab= from a dashboard link wins over the saved tab
function getInitialCSRTab() {
    const tab = getCSRUrlParam('tab');
    return CSR_TABS.includes(tab) ? tab : getSavedCSRTab();
}

function getInitialCSRListFilter() {
    const filter = getCSRUrlParam('filter');
    return filter && Object.prototype.hasOwnProperty.call(CSR_LIST_FILTERS, filter) ? filter : null;
}

function setCSRListFilter(filter) {
    csrListFilter = filter;
    $('#csrListFilterLabel').text(filter ? CSR_LIST_FILTERS[filter] : '');
    $('#csrListFilterBar').toggleClass('d-none', !filter);
}

// Removes ?tab and ?filter from the address bar (no page reload), so a refresh shows the normal list
function clearCSRUrlParams() {
    try {
        window.history.replaceState(null, '', window.location.pathname);
    } catch (e) {
        // Old browser: the parameters stay in the address bar, the list is still unfiltered
    }
}
    
$(document).ready(function () {
    // --------------------------------------
    // Cache DOM elements
    // --------------------------------------s
    const $table = $('#tblCSR');                                    //table for csr_document
    const $modal = $('#modalCSR');                                  //modal for csr_document
    const $addButtonCSR = $('#btnShowAddCSR');                      //button for adding csr_document
    setActiveCSRTab(getInitialCSRTab());                            //before the table's first request
    setCSRListFilter(getInitialCSRListFilter());                    //dashboard card link, if any
    const dtCSR = initCSRTable($table);
    const $exportReportButton = $('#btnShowExportReportModal');

    const $form = $('#formCSR');                                    //form for csr_document
    const $formPart2 = $('#formCSRReviewStaff');                    //form for csr_document
    
    $(document).on('hidden.bs.modal', '.modal', function () {
        if ($('.modal.show').length) {
            $('body').addClass('modal-open');
        }
    });

    // Initialize global AJAX setup --------------------------------------(once per project)
    // --------------------------------------

    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

    // Apply Select2 to all select elements inside any modal dynamically (once per select; Select2 follows later option changes)
    $('.modal').on('shown.bs.modal', function () {
        $(this).find('.select2bs5:not(.select2-hidden-accessible)').each(function() {
            $(this).select2({
                theme: 'bootstrap-5',
                width: '100%',
                dropdownParent: $(this).closest('.modal') // Ensures correct parent modal
            });
        });
    });

    $('#sectionHead').select2({
        theme: 'bootstrap-5',   // keep whatever options it already has
        width: '100%',
        dropdownParent: $('#sectionHead').closest('form')
    });

    // Business Process: several values allowed (saved as "TS,CN")
    $('#businessProcess').select2({
        theme: 'bootstrap-5',
        width: '100%',
        closeOnSelect: false,
        dropdownParent: $('#businessProcess').closest('form')
    });

    // YEC Email Recipients: set up once here (not by the modal's .select2bs5 setup); the options are
    // refreshed from the selected business processes without re-creating the widget
    $('#selectRecipients').select2({
        theme: 'bootstrap-5',
        width: '100%',
        placeholder: 'Select email recipients',
        dropdownParent: $('#selectRecipients').closest('form'),
        language: {
            // Empty list: "Select a business process first" / "No YEC email recipient found ..."
            noResults: () => $('#selectRecipients').data('emptyText') || 'No results found'
        }
    });

    // --------------------------------------
    // Bind all event handlers
    // --------------------------------------
    bindCSREvents($table,
        $form,
        $formPart2,
        $modal,
        $addButtonCSR,
        dtCSR,
        $exportReportButton,
    );
    bindQasScmEvents($table, $modal, dtCSR);

    // Dashboard monitoring table "View" link: csr_documents?view={id} opens that CSR's modal
    const viewId = getCSRUrlParam('view');
    if (viewId && $table.length) {
        fetchCSRById(viewId, $modal, $form, $formPart2);
        clearCSRUrlParams();
    }
});

/**
 * Reset a form and clear hidden fields
 * @param {string|jQuery} formSelector - the form element or selector
 * @param {string|jQuery} formPart2Selector - the second form element or selector
 * @param {string|jQuery} tableImprovementActions - the improvement actions table element or selector
 */

/* ---------- Helpers ---------- */
 
// Inverse of setupReuploadUI: hide reupload UI, show the normal file input again.
// `required` is explicit when you know it; otherwise it falls back to whatever
// setupReuploadUI remembered in data('was-required').
function resetReuploadUI($scope, key, { required } = {}) {
    const K = cap(key);
    const $input = $scope.find(`#${key}Attachment`);
    const isRequired = required ?? !!$input.data('was-required');
 
    $scope
        .find([
            `#btnReupload${K}TriggerDiv`,
            `#btnReupload${K}Trigger`,
            `#btnReupload${K}TriggerLabel`,
            `#${key}AttachmentFileName`,
        ].join(','))
        .addClass('d-none');
 
    $scope.find(`#btnReupload${K}Trigger`).prop('checked', false);
    $input.removeClass('d-none').prop('required', isRequired);
}
 
// Empties an attachment div and puts its label back
function resetAttachmentDiv($scope, id, label) {
    $scope
        .find(`#${id}`)
        .empty()
        .append(`<label for="${id}" class="form-control-label">${label}</label>&nbsp;`);
}
 
/* ---------- Main ---------- */
 
function resetCSR(formSelector, formPart2Selector) {
    const $form = $(formSelector);
    const $formPart2 = $(formPart2Selector);
 
    /* Part 1 */
    $form[0].reset();
    setFormDisabled($form, false);
    toggleElements($form, '#btnSubmitCSRPart1', true);   // un-hide + enable
    $form.find('#txtCSRId, #txtCSRLoadedStatus').val(''); // reset() doesn't clear hidden inputs
    cancelCSRDocumentNoList($form.find('#documentNo'));   // a late list reply for the previous CSR must not fill it
    $form.find('#documentNo').html('<option value="" disabled selected> Select Document No. </option>');
    resetCSRRecipients($form.find('#selectRecipients'));    // before the business process reset (its change reloads the recipients)
    resetCSRBusinessProcesses($form.find('#businessProcess'));
 
    ['pdf', 'excel'].forEach((key) => resetReuploadUI($form, key, { required: true }));
    // Same labels as the server's validation messages (CsrDocumentController LABEL_* constants)
    resetAttachmentDiv($form, 'pdfAttachmentDiv',   'CSR Manual - DCC (PDF)');
    resetAttachmentDiv($form, 'excelAttachmentDiv', 'CSR Matrix - DCC (Excel)');
 
    /* Part 2 */
    $formPart2[0].reset();
    setFormDisabled($formPart2, false);
    toggleElements($formPart2, '#btnSubmitCSRPart2', true);
    $formPart2.find('#txtCSRIdReviewStaff, #txtCSREvidenceIdReviewStaff, #txtCSRLoadedStatusReviewStaff').val('');
    cancelCSRSectionHeads($formPart2.find('.selectSectionHead'));   // a late reply for the previous CSR must not fill it
    $formPart2.find('.selectSectionHead').empty().trigger('change');
 
    ['reviewPdf', 'reviewExcel', 'reviewImage'].forEach((key) => resetReuploadUI($formPart2, key));
    // Required on Save Review (a new upload or the file already saved; the server checks)
    const requiredMark = ' <span class="text-danger" title="Required">*</span>';
    resetAttachmentDiv($formPart2, 'reviewPdfAttachmentDiv',   'Training Records - Review (PDF)' + requiredMark);
    resetAttachmentDiv($formPart2, 'reviewExcelAttachmentDiv', 'CSR Matrix - Review (Excel)' + requiredMark);
    resetAttachmentDiv($formPart2, 'reviewImageAttachmentDiv', 'REVIEW IMAGE/s');

    /* Disapproval notice */
    $('#csrDisapprovalNotice').addClass('d-none').removeClass('alert-danger alert-warning').empty();

    /* QAS Review / SCM Approval card (Steps 3-4); the DCC part opens again (applyCSRModalState may collapse it) */
    resetQasScm();
    setCollapseManually('#collapsePart1', true);

    /* Cards and approval buttons: back to the default, so nothing from the previously opened CSR stays */
    setCSRPartUI(3, true);
    setCSRPartUI(4, true);
    toggleElements($('#modalCSR'), ['#btnApproved', '#btnDisapproved', '#btnScmApproved', '#btnScmDisapproved'], false, { syncDisabled: false });

    /* Approvers */
    renderCSRApprovers([]);
}

/**
 * Initialize DataTable
 */
function initCSRTable($table, url = 'view_csr_document') {
    return $table.DataTable({
        processing: true,
        serverSide: true,
        ajax: {
            url: url,
            data: function (d) {
                d.tab = getActiveCSRTab();
                d.filter = csrListFilter || '';
            }
        },
        fixedHeader: true,
        columns: [
            { data: 'action', orderable: false, searchable: false },
            { data: 'status_label' },
            { data: 'control_no' },
            { data: 'document_no', defaultContent: 'N/A' },
            { data: 'customer_info.customer_name' },
            // Comma-separated copy of the CSR's business processes; searched as plain text, shown as one badge per value
            { data: 'business_process', render: renderCSRBusinessProcesses },
            { data: 'date_applied_label' },
            { data: 'revision_no' },
            { data: 'change_description' },
            { data: 'prepared_by_info.name' }
        ]
    });
}

/**
 * Bind events for buttons, forms, etc.
 */
function bindCSREvents($table, $form, $formPart2, $modal, $addButtonCSR, dtCSR, $exportReportButton) {

    // Status tabs: reload from page 1, keeping the search text and sort order
    $('#csrStatusTabs').on('click', '.nav-link', function () {
        const tab = $(this).data('tab');
        if (tab === getActiveCSRTab()) return;

        setActiveCSRTab(tab);
        saveCSRTab(tab);

        // A dashboard filter belongs to the Pending tab: switching tabs drops it
        if (csrListFilter) {
            setCSRListFilter(null);
            clearCSRUrlParams();
        }

        dtCSR.ajax.reload();
    });

    // Clear the dashboard filter: back to the plain tab, page 1
    $('#btnClearCSRListFilter').on('click', function () {
        setCSRListFilter(null);
        clearCSRUrlParams();
        dtCSR.ajax.reload();
    });

    // Document No. fills the readonly Title and Rev No. (the server re-fetches both on save)
    $form.on('change', '#documentNo', function () {
        const $selected = $(this).find('option:selected');
        fillFields($form, {
            '#documentTitle': $selected.data('title'),
            '#revNo':         $selected.data('rev'),
        });
    });

    // Business Process change (Add / Edit): reload the YEC Email Recipients of the selected business processes.
    // Ignored in View mode, where the saved recipients are shown as they are.
    $form.on('change', '#businessProcess', function () {
        const $recipients = $form.find('#selectRecipients');
        if ($recipients.data('recipientMode') !== 'edit') return;
        reloadCSRRecipientOptions($recipients, $(this).val() || []);
    });

    $addButtonCSR.on('click', function () {
        csrFetchSeq++;                 // a late reply for a previously opened CSR must not fill the Add form
        $modal.removeData('csrId');    // no CSR open: refreshCSRAfterAction leaves this modal alone
        resetCSR($form, $formPart2);
        getCustomerName($('.selectCustomer'));
        getCSRDocumentNoList($form.find('.selectDocumentNo'));
        // Email Recipients stay empty until a business process is picked (resetCSR set the hint)

        setFormDisabled($form, false);
        setFormDisabled($formPart2, true);

        //Hide the review staff card upon creating new CSR document
        // setCSRPartUI(1, true);  // Show Part 1 footer + button
        setCSRPartUI(2, false);  // Hide Part 2 Footer + Button
        setCSRPartUI(4, false);  // Hide Part 2 Div
        $('#modalCSR').modal('show');
    });

    // Submit form (Add / Edit)
    $form.on('submit', function (e) {
        console.log('Submitting form1');
        e.preventDefault();
        saveCSR($form, $modal, dtCSR);
    });

    // Submit form (Add / Edit)
    $formPart2.on('submit', function (e) {
        console.log('Submitting form2');
        e.preventDefault();
        saveCSR($formPart2, $modal, dtCSR);
    });

    // Edit / View buttons: what is editable (and the Approve/Disapprove buttons) comes from the server's permissions
    $table.on('click', '.btnEdit, .btnView', function () {
        const id = $(this).data('id');
        fetchCSRById(id, $modal, $form, $formPart2);
    });

    // Final Submit button (DCC hands over to QAS Review, Step 2 -> 3)
    $table.on('click', '.btnFinalSubmit', function () {
        const id = $(this).data('id');
        let updateStatusTo = CSR_STATUS.FOR_QAS_REVIEW;
        confirmAction('Submit this CSR to QAS for review?', function () {
            updateCSRStatus(id, dtCSR, updateStatusTo);
        });
    });

    // Final Submit Review button
    $table.on('click', '.btnFinalSubmitReview', function () {
        const id = $(this).data('id');
        let updateStatusTo = CSR_STATUS.FOR_APPROVAL;
        confirmAction('Are you sure you want to submit this?', function () {
            updateCSRStatus(id, dtCSR, updateStatusTo);
        });
    });

    // Resubmit for Approval button (Disapproved -> For Approval): new round, goes to the review's selected Section Head
    $table.on('click', '.btnResubmitApproval', function () {
        const id = $(this).data('id');
        confirmAction('Resubmit this CSR for approval? It goes to the Section Head selected in the review.', function () {
            updateCSRStatus(id, dtCSR, CSR_STATUS.FOR_APPROVAL);
        });
    });

    // Disable button
    $table.on('click', '.btnDisable', function () {
        const id = $(this).data('id');
        let updateStatusTo = CSR_STATUS.CANCELLED;
        confirmAction('Are you sure you want to disable this?', function () {
            updateCSRStatus(id, dtCSR, updateStatusTo);
        });
    });

    // Enable button
    $table.on('click', '.btnEnable', function () {
        const id = $(this).data('id');
        let updateStatusTo = CSR_STATUS.PENDING;
        confirmAction('Are you sure you want to enable this?', function () {
            updateCSRStatus(id, dtCSR, updateStatusTo);
        });
    });

    // Approve button (current step: Section Head or QAS Head; the server decides which and who may act)
    $modal.find('#btnApproved').click( function () {
        const id = $modal.data('csrId');
        promptCSRApproval('approve', function (remarks) {
            actCSRApproval(id, 'approve', remarks, dtCSR);
        });
    });

    // Disapprove button (remarks required)
    $modal.find('#btnDisapproved').click( function () {
        const id = $modal.data('csrId');
        promptCSRApproval('disapprove', function (remarks) {
            actCSRApproval(id, 'disapprove', remarks, dtCSR);
        });

        // Swal.fire({
        //     title: 'Disapprove CSR Document',
        //     input: 'textarea',
        //     id: 'disapproveRemarks',
        //     inputLabel: 'Remarks',
        //     inputPlaceholder: 'Enter reason for disapproval...',
        //     inputAttributes: {
        //         'aria-label': 'Enter remarks'
        //     },
        //     showCancelButton: true,
        //     confirmButtonText: 'Submit',
        //     cancelButtonText: 'Cancel',
        //     inputValidator: (value) => {
        //         if (!value) {
        //             return 'Remarks is required!';
        //         }
        //     }
        // }).then((result) => {
        //     if (result.isConfirmed) {
        //         let remarks = result.value;
        //         updateCSRStatus(id, dtCSR, updateStatusTo);
        //         // updateHrMemoApprovalStatus(id, dtHMA, updateStatusTo, $modal, remarks);
        //     }
        // });

        // let forApproval = true;
        // confirmAction('Disapprove HR Memo Document?', function () {
        //     updateHrMemoApprovalStatus(id, dtHMA, updateStatusTo, $modal);
        // });
    });

    // --------------------
    // IMAGE PREVIEW
    // --------------------
    $('#attachment').on('change', function() {
        let file = this.files[0];
        if (!file) return;

        let reader = new FileReader();
        reader.onload = function(e) {
            $('#previewImage').attr('src', e.target.result).show();
        };
        reader.readAsDataURL(file);
    });

    $('#section').on('change', function() {
        console.log('set readonly false');
        $('#selectDeviceName').prop('disabled', false);
        getDeviceName($('#selectDeviceName'), $(this).val());
    });

    // ================================= RE-UPLOAD FILE =================================
    $('#btnReuploadPdfTrigger').on('click', function(){
        $('#btnReuploadPdfTrigger').attr('checked', 'checked');
        if($(this).is(":checked")){
            $form.find("#pdfAttachment").removeClass('d-none');
            $form.find("#pdfAttachment").attr('required', true);
            $form.find("#pdfAttachmentFileName").addClass('d-none');
            $form.find("#downloadPdfFile").addClass('d-none');
        }else{
            $form.find("#pdfAttachment").addClass('d-none');
            $form.find("#pdfAttachment").removeAttr('required');
            $form.find("#pdfAttachment").val('');
            $form.find("#pdfAttachmentFileName").removeClass('d-none');
            $form.find("#downloadPdfFile").removeClass('d-none');
        }
    });

    $('#btnReuploadExcelTrigger').on('click', function(){
        $('#btnReuploadExcelTrigger').attr('checked', 'checked');
        if($(this).is(":checked")){
            $form.find("#excelAttachment").removeClass('d-none');
            $form.find("#excelAttachment").attr('required', true);
            $form.find("#excelAttachmentFileName").addClass('d-none');
            $form.find("#downloadExcelFile").addClass('d-none');
        }else{
            $form.find("#excelAttachment").addClass('d-none');
            $form.find("#excelAttachment").removeAttr('required');
            $form.find("#excelAttachment").val('');
            $form.find("#excelAttachmentFileName").removeClass('d-none');
            $form.find("#downloadExcelFile").removeClass('d-none');
        }
    });

    // ================================= RE-UPLOAD FILE =================================
    $('#btnReuploadReviewPdfTrigger').on('click', function(){
        $('#btnReuploadReviewPdfTrigger').attr('checked', 'checked');
        if($(this).is(":checked")){
            $formPart2.find("#reviewPdfAttachment").removeClass('d-none');
            $formPart2.find("#reviewPdfAttachment").attr('required', true);
            $formPart2.find("#reviewPdfAttachmentFileName").addClass('d-none');
            $formPart2.find("#downloadReviewPdfFile").addClass('d-none');
        }else{
            $formPart2.find("#reviewPdfAttachment").addClass('d-none');
            $formPart2.find("#reviewPdfAttachment").removeAttr('required');
            $formPart2.find("#reviewPdfAttachment").val('');
            $formPart2.find("#reviewPdfAttachmentFileName").removeClass('d-none');
            $formPart2.find("#downloadReviewPdfFile").removeClass('d-none');
        }
    });

    // ================================= RE-UPLOAD FILE =================================
    $('#btnReuploadReviewExcelTrigger').on('click', function(){
        $('#btnReuploadReviewExcelTrigger').attr('checked', 'checked');
        if($(this).is(":checked")){
            $formPart2.find("#reviewExcelAttachment").removeClass('d-none');
            $formPart2.find("#reviewExcelAttachment").attr('required', true);
            $formPart2.find("#reviewExcelAttachmentFileName").addClass('d-none');
            $formPart2.find("#downloadReviewExcelFile").addClass('d-none');
        }else{
            $formPart2.find("#reviewExcelAttachment").addClass('d-none');
            $formPart2.find("#reviewExcelAttachment").removeAttr('required');
            $formPart2.find("#reviewExcelAttachment").val('');
            $formPart2.find("#reviewExcelAttachmentFileName").removeClass('d-none');
            $formPart2.find("#downloadReviewExcelFile").removeClass('d-none');
        }
    });

    // ================================= RE-UPLOAD FILE =================================
    $('#btnReuploadReviewImageTrigger').on('click', function(){
        $('#btnReuploadReviewImageTrigger').attr('checked', 'checked');
        if($(this).is(":checked")){
            $formPart2.find("#reviewImageAttachment").removeClass('d-none');
            $formPart2.find("#reviewImageAttachment").attr('required', true);
            $formPart2.find("#reviewImageAttachmentFileName").addClass('d-none');
            $formPart2.find("#downloadReviewImageFile").addClass('d-none');
        }else{
            $formPart2.find("#reviewImageAttachment").addClass('d-none');
            $formPart2.find("#reviewImageAttachment").removeAttr('required');
            $formPart2.find("#reviewImageAttachment").val('');
            $formPart2.find("#reviewImageAttachmentFileName").removeClass('d-none');
            $formPart2.find("#downloadReviewImageFile").removeClass('d-none');
        }
    });

    $exportReportButton.on('click', function (){
        const $formExport = $('#exportPTHSReportForm');
        $formExport[0].reset();
        // getSituations($('#selectSituationToExport'), '', 'Export');
        // getDefects($('#defectIdToExport'), '', 'Export');
        $('#modalExportReport').modal('show');
    });

    $('#selectSectionToExport').on('change', function (){
        const section = $(this).val();
        console.log('section to export', $(this).val());
        if($(this).val() != 'ALL'){
            getDeviceName($('#selectDeviceNameToExport'), section, '', 'Export');
            $('#selectDeviceNameToExport').prop('disabled', false);
        }else{
            $('#selectDeviceNameToExport').prop('disabled', true);
        }
    });

    $form.on('input', '#situation, #section, #selectDeviceName, #defectId, #dateEncountered', function (){
        console.log('change no of occurence');

        if($('#selectSituation').val() != '' && $('#section').val() != '' && $('#selectDeviceName').val() != null && $('#defectId').val() != null && $('#dateEncountered').val() != ''){
            $.ajax({
                method: "get",
                url: "get_count_no_of_occurrence",
                data: {
                    situation: $('#selectSituation').val(),
                    section: $('#section').val(),
                    model: $('#selectDeviceName').val(),
                    defect_id: $('#defectId').val(),
                    date_encountered: $('#dateEncountered').val(),
                },
                dataType: "json",
                success: function (response) {
                    $('#noOfOccurrence').val(response.ordinal);
                },
                error: function(data, xhr, status) {
                    console.log('Data: ' + data + "\n" + "XHR: " + xhr + "\n" + "Status: " + status);
                }
            });
        }else{
            console.log('missing parameter');
        }
    });

    $('#reviewImagesModal').on('show.bs.modal', function (event) {
        const button = $(event.relatedTarget);
        const reviewId = button.data('review-id');

        $('#reviewImagesGallery').html('<div class="col-12 text-center">Loading...</div>');

        $.ajax({
            url: 'view_images',
            method: 'GET',
            data: {
                review_id: reviewId
            },
            success: function (response) {
                let images = response[0].review_image_info
                let html = '';
                
                images.forEach(function (image) {
                    html += `
                        <div class="col-md-3 mb-3">
                            <a href="${image.url}" target="_blank" style="text-decoration: none;">
                                <div style=" border: 2px solid #dee2e6; border-radius: 8px; padding: 5px; background-color: #fff; ">
                                    <img src="${image.thumbnail_url || image.url}" class="img-fluid rounded" style="height:300px; width:100%; object-fit:cover; display: block;">
                                </div>
                            </a>
                        </div>
                    `;
                });

                $('#reviewImagesGallery').html(html);
            }
        });
    });
}

function setCSRPartUI(part, show) {
    const { $scope, ui } = $csrParts[part]();
    toggleElements($scope, ui, show);
}

function toggleElements($scope, selectors, show = true, { syncDisabled = true } = {}) {
  [].concat(selectors).forEach((selector) => {
    // const $el = $scope.find(selector);
    const $el = selector instanceof $ ? selector : $scope.find(selector);
    console.log('Toggling element:', $el, 'Show:', show);

    $el.toggleClass('d-none', !show);

    // Buttons/inputs: disabled when hidden, enabled when shown
    if (syncDisabled) {
      $el.filter(':input').prop('disabled', !show);
    }
  });
}
    
function updateRemoveButtons($tableIA) {
//     let rowCount = $tableIA.find('tbody tr').length;
//     $tableIA.find('.removeIA').prop('disabled', rowCount <= 1);
    let rowCount = $tableIA.find('.data-row').length;
    console.log('rowCount:', rowCount);

    if (rowCount <= 1) {
        $tableIA.find('.removeIA').prop('disabled', true);
    } else {
        $tableIA.find('.removeIA').prop('disabled', false);
    }
}

function getDefects(cboElement, defectId = null, mode = null){
    let result = '<option value="" disabled selected> Select Defect </option>';
    $.ajax({
        method: "get",
        url: "get_defects",
        dataType: "json",
        beforeSend: function(){
            result = '<option value="" disabled selected>--Loading--</option>';
        },
        success: function (response) {
            if(response.length > 0){
                    result = '<option value="" disabled selected> Select Defect </option>';

                if(mode == 'Export'){
                    result += '<option value="ALL"> ALL </option>';
                }

                for (let di = 0; di < response.length; di++) {
                    result += '<option value="' + response[di]['id'] + '">' + response[di]['defect_name'] + '</option>';
                }
            }else{
                result = '<option value="0" selected disabled> -- No record found -- </option>';
            }
            cboElement.html(result);
            if(defectId != null){
                cboElement.val(defectId).trigger('change');
            }

            if(mode == 'view'){
                cboElement.prop('disabled', true).trigger('change.select2');
            }
        },
        error: function(data, xhr, status) {
            result = '<option value="0" selected disabled> -- Reload Again -- </option>';
            cboElement.html(result);
            console.log('Data: ' + data + "\n" + "XHR: " + xhr + "\n" + "Status: " + status);
        }
    });
}

function getDeviceName(cboElement, section, deviceName = null, mode = null){
    let result = '<option value="" disabled selected> Select Series Name </option>';
    $.ajax({
        method: "get",
        url: "get_device_name",
        data: { section },
        dataType: "json",
        beforeSend: function(){
            result = '<option value="" disabled selected>--Loading--</option>';
        },
        success: function (response) {
            console.log('response', response);
            $('#selectDeviceName').prop('disabled', false);
            if(response.length > 0){
                    result = '<option value="" disabled selected> Select Series Name </option>';

                if(mode == 'Export'){
                    result += '<option value="ALL"> ALL </option>';
                }

                for (let dni = 0; dni < response.length; dni++) {
                    result += '<option value="' + response[dni]['materials'] + '">' + response[dni]['materials'] + '</option>';
                }
            }else{
                // result = '<option value="0" selected disabled> -- No record found -- </option>';
                result = '<option value="" disabled selected>--Loading--</option>';
            }
            cboElement.html(result);
            if(deviceName != null){
                cboElement.val(deviceName).trigger('change');
            }

            if(mode == 'view'){
                cboElement.prop('disabled', true).trigger('change.select2');
            }
        },
        error: function(data, xhr, status) {
            result = '<option value="0" selected disabled> -- Reload Again -- </option>';
            cboElement.html(result);
            console.log('Data: ' + data + "\n" + "XHR: " + xhr + "\n" + "Status: " + status);
        }
    });
}

function getSituations(cboElement, situationId = null, mode = null){
    let result = '<option value="" disabled selected> Select Situation </option>';
    $.ajax({
        method: "get",
        url: "get_situations",
        // data: { section },
        dataType: "json",
        beforeSend: function(){
            result = '<option value="" disabled selected>--Loading--</option>';
        },
        success: function (response) {
            if(response.length > 0){
                    result = '<option value="" disabled selected> Select Situation </option>';

                if(mode == 'Export'){
                    result += '<option value="ALL"> ALL </option>';
                }

                for (let si = 0; si < response.length; si++){
                    result += '<option value="' + response[si]['id'] + '">' + response[si]['situation_name'] + '</option>';
                }
            }else{
                result = '<option value="0" selected disabled> -- No record found -- </option>';
            }
            cboElement.html(result);
            if(situationId != null){
                cboElement.val(situationId).trigger('change');
            }

            if(mode === 'view'){
                cboElement.prop('disabled', true).trigger('change.select2');
            }
        },
        error: function(data, xhr, status) {
            result = '<option value="0" selected disabled> -- Reload Again -- </option>';
            cboElement.html(result);
            console.log('Data: ' + data + "\n" + "XHR: " + xhr + "\n" + "Status: " + status);
        }
    });
}

function getPic(cboElement, picId = null, $mode = null){
    let result = '<option value="" disabled selected> Select Person-In Charge </option>';
    $.ajax({
        method: "get",
        url: "get_users",
        dataType: "json",
        beforeSend: function(){
            result = '<option value="" disabled selected>--Loading--</option>';
        },
        success: function (response) {
            let users = response.users_data;
            if(users.length > 0){
                    result = '<option value="" disabled selected> Select Person-In Charge </option>';

                for (let ui = 0; ui < users.length; ui++) {
                    let id = users[ui]['id'];
                    let name = users[ui]['name'];

                    result += '<option value="'+id+'">' + name + '</option>';
                }
            }else{
                result = '<option value="0" selected disabled> -- No record found -- </option>';
            }
            cboElement.html(result);

            if (picId != null) {
                cboElement.val(picId).trigger('change');
            }

            if($mode === 'view'){
                cboElement.prop('disabled', true).trigger('change.select2');
            }
        },
        error: function(data, xhr, status){
            result = '<option value="0" selected disabled> -- Reload Again -- </option>';
            cboElement.html(result);
            console.log('Data: ' + data + "\n" + "XHR: " + xhr + "\n" + "Status: " + status);
        }
    });
}

/**
 * Save (add/update) csr_document data
 */
function saveCSR($form, $modal, dtCSR) {
    let formData = new FormData($form[0]);
    const csrId = $form.find('[name="csr_document_id"]').val();

    $.ajax({
        url: 'add_csr_document',
        method: 'POST',
        data: formData,
        contentType: false,   // required for file upload
        processData: false,   // required for file upload
        cache: false,
        beforeSend: function() {
            console.log("Submitting...");
            $('#btnSubmitCSRPart1, #btnSubmitCSRPart2').prop('disabled', true);
        },
        success: function (response) {
            if (response.result === 1) {
                $modal.modal('hide');
                $form[0].reset();
                showSuccess('Successfully saved!');
                refreshCSRAfterAction(csrId, dtCSR);
            } else if (response.error) {
                showValidationErrors(response.error);   // e.g. duplicate Document No. + Rev No.
            }
        },
        error: function (xhr) {
            console.error('Save failed:', xhr.responseText);
            const json = xhr.responseJSON ?? {};

            // 422 e.g. the Section Head is not in this CSR's business process group, or the part is locked at this status
            if (json.error) {
                showValidationErrors(json.error);
            } else {
                showError(json.message || 'Failed to save data.');
            }

            // Status changed, part locked, not allowed, or CSR gone: show the current state (field errors keep the typed values)
            if ([403, 404, 409].includes(xhr.status) || (xhr.status === 422 && json.error?.status)) {
                refreshCSRAfterAction(csrId, dtCSR);
            }
        },
        complete: function() {
            $('#btnSubmitCSRPart1, #btnSubmitCSRPart2').prop('disabled', false);
        }
    });
}

/* ---------- Helpers ---------- */
 
const cap = (s) => s.charAt(0).toUpperCase() + s.slice(1);
 
// Link styled as a button (valid HTML, no <button> inside <a>)
function renderDownloadLink($container, { url, buttonId }) {
    $('<a>', {
        href: url,
        target: '_blank',
        rel: 'noopener',
        id: buttonId,
        class: 'btn btn-primary btn-sm',
        html: '<i class="fa-solid fa-file-arrow-down"></i>&nbsp;See Attachment',
    }).appendTo($container);
}
 
function renderViewImagesButton($container, { id, count }) {
    $('<button>', {
        type: 'button',
        id: 'downloadReviewImageFile',
        class: 'btn btn-sm btn-primary',
        'data-bs-toggle': 'modal',
        'data-bs-target': '#reviewImagesModal',
        'data-review-id': id,
        html: `<i class="fa fa-images"></i> View Images (${count})`,
    }).appendTo($container);
}
 
/**
 * Shows the "reupload" checkbox + existing filename, hides the file input.
 * key examples: 'pdf', 'excel', 'reviewPdf', 'reviewExcel', 'reviewImage'
 * Expects these IDs:
 *   #btnReupload{Key}TriggerDiv, #btnReupload{Key}Trigger, #btnReupload{Key}TriggerLabel,
 *   #{key}AttachmentFileName, #{key}Attachment
 */
function setupReuploadUI($scope, key) {
  const K = cap(key);
  const $input = $scope.find(`#${key}Attachment`);

  $scope
    .find([
      `#btnReupload${K}TriggerDiv`,
      `#btnReupload${K}Trigger`,
      `#btnReupload${K}TriggerLabel`,
      `#${key}AttachmentFileName`,
    ].join(','))
    .removeClass('d-none');

  $scope.find(`#btnReupload${K}Trigger`).prop('checked', false);

  // Remember that it was required so reset can restore it
  if ($input.prop('required')) $input.data('was-required', true);
  $input.addClass('d-none').removeAttr('required');
}

// function setupReuploadUI($scope, key) {
//     const K = cap(key);
 
//     $scope
//         .find([
//             `#btnReupload${K}TriggerDiv`,
//             `#btnReupload${K}Trigger`,
//             `#btnReupload${K}TriggerLabel`,
//             `#${key}AttachmentFileName`,
//         ].join(','))
//         .removeClass('d-none');
 
//     $scope.find(`#btnReupload${K}Trigger`).prop('checked', false);
//     $scope.find(`#${key}Attachment`).addClass('d-none').removeAttr('required');
// }

// function resetReuploadUI($scope, key) {
//   const K = cap(key);
//   const $input = $scope.find(`#${key}Attachment`);

//   $scope
//     .find([
//       `#btnReupload${K}TriggerDiv`,
//       `#btnReupload${K}Trigger`,
//       `#btnReupload${K}TriggerLabel`,
//       `#${key}AttachmentFileName`,
//     ].join(','))
//     .addClass('d-none');

//   $scope.find(`#btnReupload${K}Trigger`).prop('checked', false);
//   $scope.find(`#${key}AttachmentFileName`).val('');

//   $input
//     .val('')                                   // clear any chosen file
//     .removeClass('d-none')                     // show the upload input again
//     .prop('required', !!$input.data('was-required'));
// }
 
// Fill many fields at once: { '#selector': value }
function fillFields($scope, map) {
    $.each(map, (selector, value) => $scope.find(selector).val(value ?? ''));
}
 
/* ---------- Status-based UI ---------- */
 
/**
 * Sets EVERY part of the modal from the server's permissions (getCsrDocumentById), so nothing from the
 * previously opened CSR stays (that is what left Approve/Disapprove visible after a disapproval).
 *   edit_dcc     - QAS DCC part editable (Pending only)
 *   edit_qas     - QAS Review part: upload a CSR Matrix version / submit for SCM approval (For QAS Review)
 *   act_scm      - SCM Approve/Disapprove buttons (For SCM Approval)
 *   edit_review  - Review Staff part editable (For Review, and Disapproved after a disapproval)
 *   act_approval - Approve/Disapprove buttons (For Approval, current step's approver)
 * The server checks the same rules again on save. Runs after populatePart1/2 and populateQasScm.
 */
function applyCSRModalState(response, { $modal, $form, $formPart2 }) {
    const permissions = response.permissions ?? {};
    const canEditDcc = !!permissions.edit_dcc;
    const canEditQas = !!permissions.edit_qas;
    const canActScm = !!permissions.act_scm;
    const canEditReview = !!permissions.edit_review;
    const showReview = canEditReview || !!response.review_info;

    setCSRPartEditable($form, 1, canEditDcc);
    setCSRPartEditable($formPart2, 2, canEditReview);

    setCSRPartUI(3, true);
    setCSRPartUI(4, showReview);
    setCollapseManually('#collapsePart2', showReview && !canEditDcc);

    // QAS Review / SCM Approval card: shown once the CSR left Pending or has Step 3-4 history; open when the user must act there
    const showQasScm = Number(response.status) !== CSR_STATUS.PENDING
        || (response.scm_approvals_info ?? []).length > 0
        || (response.matrix_versions_info ?? []).length > 0;
    $('#cardQasScm').toggleClass('d-none', !showQasScm);
    $('#formCSRQasMatrix').toggleClass('d-none', !canEditQas);
    setCollapseManually('#collapseQasScm', canEditQas || canActScm);
    // The DCC part is view-only from Step 3 on; collapse it when the user acts on Steps 3-4
    if (canEditQas || canActScm) {
        setCollapseManually('#collapsePart1', false);
    }

    toggleElements($modal, ['#btnScmApproved', '#btnScmDisapproved'], canActScm, { syncDisabled: false });
    toggleElements($modal, ['#btnApproved', '#btnDisapproved'], !!permissions.act_approval, { syncDisabled: false });
}

// Editable: inputs enabled + Save shown. Read-only: inputs disabled, Save and the re-upload checkboxes hidden.
// A read-only form is never submitted, so its disabled inputs never change what is saved.
function setCSRPartEditable($scope, part, editable) {
    setFormDisabled($scope, !editable);
    setCSRPartUI(part, editable);

    if (!editable) {
        $scope.find('[id^="btnReupload"][id$="TriggerDiv"]').addClass('d-none');
    }

    // Select2 keeps showing the selected value; this only refreshes its enabled/disabled look
    $scope.find('select.select2-hidden-accessible').trigger('change.select2');
}
 
/* ---------- Part renderers ---------- */
 
function populatePart1(response, $form) {
    ['pdf', 'excel'].forEach((type) => {
        setupReuploadUI($form, type);
        renderDownloadLink($form.find(`#${type}AttachmentDiv`), {
            url: `download_file/${response.id}/${type}`,
            buttonId: `download${cap(type)}File`,
        });
    });
 
    // Saved customer stays listed even if it is no longer in the dropdown list
    getCustomerName($('.selectCustomer'), response.customer_info?.id ?? null, response.customer_info?.customer_name ?? null);
    // Edit: the saved recipients are reselected when the business process change below loads the filtered list
    // (those that no longer match are dropped with a warning). View: the saved recipients exactly as saved.
    const $recipients = $form.find('#selectRecipients');
    if (response.permissions?.edit_dcc) {
        setCSRPendingRecipients($recipients, response.email_recipients_info ?? []);
    } else {
        showSavedCSRRecipients($recipients, response.email_recipients_info ?? []);
    }
    setCSRBusinessProcesses($form.find('#businessProcess'), response.business_process_list ?? [], {
        keepSaved: !response.permissions?.edit_dcc,
    });

    const savedDocument = { document_no: response.document_no, document_title: response.document_title, revision_no: response.revision_no };

    if (response.permissions?.edit_dcc) {
        // Pending: Document No. can be changed; picking another one refills Title and Rev No. (the server re-fetches both)
        getCSRDocumentNoList($form.find('#documentNo'), savedDocument);
    } else {
        // Read-only: show the saved value only
        $form.find('#documentNo')
            .empty()
            .append($('<option>', { value: response.document_no ?? '', text: response.document_no ?? 'N/A', selected: true })
                .data({ title: response.document_title, rev: response.revision_no }))
            .trigger('change.select2');
    }
 
    fillFields($form, {
        '#txtCSRId':           response.id,
        '#controlNo':          response.control_no,
        '#documentTitle':      response.document_title,
        '#dateApplied':        response.date_applied,
        '#revNo':              response.revision_no,
        '#changeDescription':  response.change_description,
        '#reviewDueDate':      response.review_due_date,
        '#pdfAttachmentFileName':   response.pdf_attachment_info?.original_name,
        '#excelAttachmentFileName': response.excel_attachment_info?.original_name,
        '#preparedByName':     response.prepared_by_info?.name,
        '#remarks':            response.remarks,
    });
}
 
function populatePart2(response, $formPart2) {
    $formPart2.find('#txtCSRIdReviewStaff').val(response.id);
 
    const review = response.review_info;
    // Read-only: the saved Section Head is shown even if no longer eligible. Editable: an ineligible one must be picked again.
    getCSRSectionHeads($formPart2.find('.selectSectionHead'), response.id, review?.section_head ?? null, {
        keepSaved: response.permissions?.edit_review ? null : (review?.section_head_info ?? null),
    });
    if (review){   
        ['reviewPdf', 'reviewExcel', 'reviewImage'].forEach((key) => setupReuploadUI($formPart2, key));
    
        [
            { type: 'pdf',   key: 'review' + 'Pdf' },
            { type: 'excel', key: 'review' + 'Excel' },
        ].forEach(({ type, key }) => {
            renderDownloadLink($formPart2.find(`#${key}AttachmentDiv`), {
                url: `download_evidence_file/${response.id}/${type}`,
                buttonId: `download${cap(key)}File`,
            });
        });
    
        const images = review.review_image_info;
        renderViewImagesButton($formPart2.find('#reviewImageAttachmentDiv'), {
            id: response.id,
            count: images?.length ?? 0,
        });
    
        fillFields($formPart2, {
            '#txtCSREvidenceIdReviewStaff':  review.id,
            '#reviewDate':                   review.date_reviewed,
            '#reviewedByName':               review.reviewed_by_info?.name,
            '#reviewRemarks':                review.remarks,
            '#reviewPdfAttachmentFileName':  review.review_pdf_info?.original_name,
            '#reviewExcelAttachmentFileName': review.review_excel_info?.original_name,
            '#reviewImageAttachmentFileName': images ? `${images.length} image(s) uploaded` : '',
        });
    }
}

/* ---------- Main ---------- */

let csrFetchSeq = 0; // only the latest fetchCSRById reply may fill the modal

/**
 * Opens the modal for a CSR, or rebuilds it in place when it is already open (refreshCSRAfterAction).
 * Editable parts and the Approve/Disapprove buttons come from response.permissions.
 */
function fetchCSRById(id, $modal, $form, $formPart2) {
    const fetchSeq = ++csrFetchSeq;

    $.ajax({
        type: 'GET',
        url: 'get_csr_document_by_id',
        data: { id },
        dataType: 'json',
        beforeSend: () => resetCSR($form, $formPart2),
        success: (response) => {
            if (fetchSeq !== csrFetchSeq) return; // another CSR was opened since

            $modal.data('csrId', response.id);
            populatePart1(response, $form);
            populateQasScm(response);
            populatePart2(response, $formPart2);
            renderCSRApprovers(response.approvals_info ?? []);
            renderCSRDisapprovalNotice(response);
            applyCSRModalState(response, { $modal, $form, $formPart2 });

            // Saves send the status this modal was opened with; the server answers 409 if it changed since
            $form.find('#txtCSRLoadedStatus').val(response.status);
            $formPart2.find('#txtCSRLoadedStatusReviewStaff').val(response.status);

            if (!$modal.hasClass('show')) {
                $modal.modal('show');
            }
        },
        error: (xhr) => {
            if (fetchSeq !== csrFetchSeq) return;

            console.error('Fetch failed:', xhr.responseText);
            showError(xhr.responseJSON?.message || 'Failed to fetch data.');

            // e.g. the CSR was deleted while its modal was open
            if (xhr.status === 404) {
                $modal.removeData('csrId').modal('hide');
            }
        },
    });
}

/**
 * After ANY action (save, submit, resubmit, final submit review, cancel, enable, approve, disapprove), also on errors:
 * reloads the list in place (current page, search, sort and tab kept) and, when the modal is open on
 * this CSR, rebuilds it from the server (editable parts, Approvers table, Approve/Disapprove buttons).
 */
function refreshCSRAfterAction(id, dtCSR) {
    dtCSR.ajax.reload(null, false);

    const $modal = $('#modalCSR');
    if (id && $modal.hasClass('show') && String($modal.data('csrId')) === String(id)) {
        fetchCSRById(id, $modal, $('#formCSR'), $('#formCSRReviewStaff'));
    }
}

function setCollapseManually(collapseSelector, show) {
  const $collapse = $(collapseSelector);
  $collapse.toggleClass('show', show);

  // Keep the trigger button in sync
  $(`[data-bs-target="${collapseSelector}"]`)
    .toggleClass('collapsed', !show)
    .attr('aria-expanded', String(show));
}

function setFormDisabled(formSelector, disabled = true, except = "") {
  $(formSelector).find(":input").not(except).prop("disabled", disabled);
}

function disableForm($form, $formPart2) {
    $form.find('#modalCSRPart1Footer').prop('hidden', true);
    $form.find('#btnSubmitCSRPart1').prop('disabled', true);
    $form.find('#btnSubmitCSRPart1').prop('hidden', true);
    $form.find('input, textarea, select').prop('disabled', true);

    $formPart2.find('#modalCSRPart2Footer').prop('hidden', true);
    $formPart2.find('#btnSubmitCSRPart2').prop('disabled', true);
    $formPart2.find('#btnSubmitCSRPart2').prop('hidden', true);
    $formPart2.find('input, textarea, select').prop('disabled', true);
}

/**
 * Disable or update csr_document status
 */
function updateCSRStatus(id, dtCSR, updateToStatus = null) {
    console.log('Updating CSR status for ID:', id, 'to new status:', updateToStatus);
    
    $.ajax({
        type: 'POST',
        url: 'update_csr_document_status',
        data: {
            id: id,
            new_status: updateToStatus,
        },
        dataType: 'json',
        success: function (response) {
            if(response.success == true) {
                // The server sends the email itself, after the status change is saved
                showCSRSavedResult('Status updated successfully.', response.email);
            }

            refreshCSRAfterAction(id, dtCSR);
        },
        error: function (xhr) {
            console.error('Status update failed:', xhr.responseText);
            showError(xhr.responseJSON?.message || 'Failed to update status.');

            // e.g. someone else already changed it (409): show the current buttons
            refreshCSRAfterAction(id, dtCSR);
        }
    });
}

/**
 * Approve / disapprove the current approval step (act_csr_approval).
 * The server checks who may act; a 409 means someone else acted first.
 */
function actCSRApproval(id, decision, remarks, dtCSR) {
    $.ajax({
        type: 'POST',
        url: 'act_csr_approval',
        data: {
            id: id,
            decision: decision,
            remarks: remarks,
        },
        dataType: 'json',
        success: function (response) {
            if (response.success == true) {
                showCSRSavedResult(response.message, response.email);
            }

            // The modal stays open and is rebuilt: new Approvers row, buttons gone, read-only state
            refreshCSRAfterAction(id, dtCSR);
        },
        error: function (xhr) {
            console.error('Approval failed:', xhr.responseText);
            showError(xhr.responseJSON?.message || 'Failed to save the approval.');

            // e.g. someone else acted first (409) or not allowed (403): show the current state
            refreshCSRAfterAction(id, dtCSR);
        }
    });
}

/**
 * Remarks prompt for Approve (optional) / Disapprove (required). Calls back with the remarks text.
 */
function promptCSRApproval(decision, callback) {
    const isApprove = decision === 'approve';

    Swal.fire({
        // Inside the CSR modal: Bootstrap 5.0.2's modal focus trap pulls focus back from anything outside it,
        // which made the remarks textarea impossible to type in when the popup was added to <body>
        target: '#modalCSR',
        title: isApprove ? 'Approve CSR Document?' : 'Disapprove CSR Document?',
        input: 'textarea',
        inputLabel: isApprove ? 'Remarks (optional)' : 'Remarks',
        inputPlaceholder: isApprove ? 'Enter remarks...' : 'Enter reason for disapproval...',
        inputAttributes: {
            'aria-label': 'Enter remarks',
            maxlength: 1000
        },
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#3085d6',
        cancelButtonColor: '#d33',
        confirmButtonText: isApprove ? 'Approve' : 'Disapprove',
        inputValidator: (value) => {
            if (!isApprove && !value.trim()) {
                return 'Remarks is required!';
            }
        }
    }).then((result) => {
        if (result.isConfirmed) callback(result.value.trim());
    });
}

/**
 * Success message after a status change / approval, or a warning when the change was saved but the email wasn't sent.
 * email: null (event without email) or { status: sent|test|skipped|failed, message }
 */
function showCSRSavedResult(message, email) {
    if (email && (email.status === 'failed' || email.status === 'skipped')) {
        showWarning(email.message);
    } else if (email && email.status === 'test') {
        showSuccess(message + ' ' + email.message);
    } else {
        showSuccess(message);
    }
}

/**
 * Approvers table in the CSR modal (csr_approvals rows, oldest round first).
 * "Approval Rev." = csr_approvals.round (approval attempt), not the document's Rev No.
 * "Position" = position_label from the CsrApprovals model (the only label mapping).
 */
function renderCSRApprovers(approvals) {
    const $body = $('#tblCSRApproversBody').empty();

    if (!approvals || approvals.length === 0) {
        $body.append('<tr><td colspan="6" class="text-center">No approval records</td></tr>');
        return;
    }

    const decisions = {
        '0': { text: 'Pending',     badge: 'bg-warning' },
        '1': { text: 'Approved',    badge: 'bg-success' },
        '2': { text: 'Disapproved', badge: 'bg-danger' },
    };

    approvals.forEach((approval) => {
        const assigned = approval.assigned_user_info?.name;
        const actedBy = approval.acted_by_info?.name;
        let approver = actedBy || assigned || 'Any QAS Head';

        // Admin acted instead of the assigned Section Head
        if (actedBy && assigned && approval.acted_by != approval.assigned_user_id) {
            approver = `${actedBy} (for ${assigned})`;
        }

        const decision = decisions[String(approval.status)] ?? { text: 'N/A', badge: 'bg-secondary' };

        // .text() everywhere: names and remarks are user input
        $('<tr>')
            .append($('<td>').text(approval.round))
            .append($('<td>').text(approval.position_label ?? 'N/A'))
            .append($('<td>').text(approver))
            .append($('<td>').append($('<span>', { class: `badge rounded-pill ${decision.badge}`, text: decision.text })))
            .append($('<td>').text(approval.acted_at ?? ''))
            .append($('<td>').css('white-space', 'pre-line').text(approval.remarks ?? ''))
            .appendTo($body);
    });
}

/**
 * Notice at the top of the modal (response.latest_disapproval / latest_scm_disapproval from getCsrDocumentById):
 *   For QAS Review   - returned by SCM (only when an SCM disapproval was recorded): QAS updates the CSR Matrix and resubmits
 *   For SCM Approval - resubmitted after an SCM disapproval
 *   Disapproved      - waiting for the Review Staff to update the review and resubmit
 *   For Approval     - resubmitted after a disapproval (shown only when a disapproval was recorded)
 * Hidden at every other status (the history tables keep the full history).
 */
function renderCSRDisapprovalNotice(response) {
    const $notice = $('#csrDisapprovalNotice').addClass('d-none').removeClass('alert-danger alert-warning').empty();
    const status = Number(response.status);
    const disapproval = response.latest_disapproval;
    const scmDisapproval = response.latest_scm_disapproval;

    // Steps 3-4: SCM disapproval
    if (scmDisapproval && (status === CSR_STATUS.FOR_QAS_REVIEW || status === CSR_STATUS.FOR_SCM_APPROVAL)) {
        const isReturned = status === CSR_STATUS.FOR_QAS_REVIEW;

        // .text() everywhere: names and remarks are user input
        $('<strong>').text(isReturned
            ? 'Disapproved by SCM - waiting for QAS Staff to update the CSR Matrix and resubmit it for SCM approval'
            : 'Resubmitted for SCM approval after a disapproval').appendTo($notice);
        $('<div>').text(`Disapproved by ${scmDisapproval.by} on ${scmDisapproval.acted_at}, SCM round ${scmDisapproval.round}, CSR Matrix v${scmDisapproval.matrix_version_no}`).appendTo($notice);
        $('<div>').css('white-space', 'pre-line').text(`Remarks: ${scmDisapproval.remarks || 'None'}`).appendTo($notice);

        $notice.addClass(isReturned ? 'alert-danger' : 'alert-warning').removeClass('d-none');
        return;
    }

    if (status !== CSR_STATUS.DISAPPROVED && !(status === CSR_STATUS.FOR_APPROVAL && disapproval)) return;

    const title = status === CSR_STATUS.DISAPPROVED
        ? 'Disapproved - waiting for the Review Staff to update the review and resubmit it for approval'
        : 'Resubmitted for approval after a disapproval';

    // .text() everywhere: names and remarks are user input
    $('<strong>').text(title).appendTo($notice);

    if (disapproval) {
        $('<div>').text(`Disapproved by ${disapproval.by} (${disapproval.position}) on ${disapproval.acted_at}, Approval Rev. ${disapproval.round}`).appendTo($notice);
        $('<div>').css('white-space', 'pre-line').text(`Remarks: ${disapproval.remarks || 'None'}`).appendTo($notice);
    } else {
        $('<div>').text('Who disapproved and the remarks were not recorded (disapproved before approver tracking).').appendTo($notice);
    }

    $notice.addClass(status === CSR_STATUS.DISAPPROVED ? 'alert-danger' : 'alert-warning').removeClass('d-none');
}

/* ---------- Steps 3-4: QAS Review / SCM Approval ---------- */

// Empties the QAS Review / SCM Approval card; applyCSRModalState shows it again when needed
function resetQasScm() {
    const $qasForm = $('#formCSRQasMatrix');
    $qasForm[0].reset();
    $qasForm.addClass('d-none');
    $qasForm.find('#txtCSRIdQas, #txtCSRLoadedStatusQas').val('');

    $('#cardQasScm').addClass('d-none');
    setCollapseManually('#collapseQasScm', false);
    setCollapseManually('#collapseQasScmLog', false);
    $('#qasScmDownloads').empty();
    $('#qasScmLogCount').text('0');
    $('#tblCSRMatrixVersionsBody').html('<tr><td colspan="7" class="text-center">No CSR Matrix uploaded</td></tr>');
    $('#tblCSRScmApprovalsBody').html('<tr><td colspan="7" class="text-center">No SCM approval records</td></tr>');
    $('#tblCSRActivityLogBody').html('<tr><td colspan="6" class="text-center">No activity recorded</td></tr>');
}

// Fills the card from getCsrDocumentById (matrix_history, scm_approvals_info, activity_logs_info)
function populateQasScm(response) {
    const $qasForm = $('#formCSRQasMatrix');
    $qasForm.find('#txtCSRIdQas').val(response.id);
    $qasForm.find('#txtCSRLoadedStatusQas').val(response.status);

    const history = response.matrix_history ?? [];
    const latest = history.length ? history[history.length - 1] : null;

    // Downloads go through the logged routes (download_csr_manual / download_csr_matrix)
    const $downloads = $('#qasScmDownloads').empty();
    if (response.pdf_attachment_info) {
        $('<a>', {
            href: `download_csr_manual/${response.id}`,
            target: '_blank',
            rel: 'noopener',
            class: 'btn btn-sm btn-outline-primary mr-2 mb-1',
            html: '<i class="fa-solid fa-file-pdf"></i>&nbsp;CSR Manual (PDF)',
        }).appendTo($downloads);
    }
    if (latest) {
        $('<a>', {
            href: latest.download_url,
            target: '_blank',
            rel: 'noopener',
            class: 'btn btn-sm btn-outline-success mb-1',
            html: `<i class="fa-solid fa-file-excel"></i>&nbsp;Latest CSR Matrix (v${latest.version_no})`,
        }).appendTo($downloads);
    }

    renderCSRMatrixVersions(history);
    renderCSRScmApprovals(response.scm_approvals_info ?? []);
    renderCSRActivityLog(response.activity_logs_info ?? []);
}

function renderCSRMatrixVersions(history) {
    const $body = $('#tblCSRMatrixVersionsBody').empty();

    if (!history.length) {
        $body.append('<tr><td colspan="7" class="text-center">No CSR Matrix uploaded</td></tr>');
        return;
    }

    // Newest first; .text() everywhere: names and remarks are user input
    history.slice().reverse().forEach((version, index) => {
        const $version = $('<td>').text(`v${version.version_no}`);
        if (index === 0) {
            $version.append(' ').append($('<span>', { class: 'badge rounded-pill bg-success', text: 'Latest' }));
        }

        $('<tr>')
            .append($version)
            .append($('<td>').text(version.source))
            .append($('<td>').text(version.original_name ?? ''))
            .append($('<td>').text(version.uploaded_by ?? ''))
            .append($('<td>').text(version.uploaded_at ?? ''))
            .append($('<td>').css('white-space', 'pre-line').text(version.remarks ?? ''))
            .append($('<td>').append($('<a>', {
                href: version.download_url,
                target: '_blank',
                rel: 'noopener',
                class: 'btn btn-sm btn-primary',
                title: 'Download',
                html: '<i class="fa-solid fa-file-arrow-down"></i>',
            })))
            .appendTo($body);
    });
}

function renderCSRScmApprovals(approvals) {
    const $body = $('#tblCSRScmApprovalsBody').empty();

    if (!approvals.length) {
        $body.append('<tr><td colspan="7" class="text-center">No SCM approval records</td></tr>');
        return;
    }

    const decisions = {
        '0': { text: 'Pending',     badge: 'bg-warning' },
        '1': { text: 'Approved',    badge: 'bg-success' },
        '2': { text: 'Disapproved', badge: 'bg-danger' },
    };

    approvals.forEach((approval) => {
        const decision = decisions[String(approval.status)] ?? { text: 'N/A', badge: 'bg-secondary' };
        const submitted = `${approval.submitted_by_info?.name ?? 'N/A'}` + (approval.submitted_at ? ` (${approval.submitted_at})` : '');

        $('<tr>')
            .append($('<td>').text(approval.round))
            .append($('<td>').text(`v${approval.matrix_version_no}`))
            .append($('<td>').text(submitted))
            .append($('<td>').append($('<span>', { class: `badge rounded-pill ${decision.badge}`, text: decision.text })))
            .append($('<td>').text(approval.acted_by_info?.name ?? (String(approval.status) === '0' ? 'Any SCM Approver' : '')))
            .append($('<td>').text(approval.acted_at ?? ''))
            .append($('<td>').css('white-space', 'pre-line').text(approval.remarks ?? ''))
            .appendTo($body);
    });
}

function renderCSRActivityLog(logs) {
    const $body = $('#tblCSRActivityLogBody').empty();
    $('#qasScmLogCount').text(logs.length);

    if (!logs.length) {
        $body.append('<tr><td colspan="6" class="text-center">No activity recorded</td></tr>');
        return;
    }

    // Newest first (server order)
    logs.forEach((log) => {
        $('<tr>')
            .append($('<td>').text(log.created_at ?? ''))
            .append($('<td>').text(log.user_info?.name ?? 'N/A'))
            .append($('<td>').text(log.action_label ?? log.action))
            .append($('<td>').text(log.stage ?? ''))
            .append($('<td>').text(log.file_ref ?? ''))
            .append($('<td>').css('white-space', 'pre-line').text(log.remarks ?? ''))
            .appendTo($body);
    });
}

// QAS: upload a new CSR Matrix version; the modal stays open and is rebuilt (new version row, activity log)
function uploadCSRMatrixVersion($qasForm, dtCSR) {
    const csrId = $qasForm.find('[name="csr_document_id"]').val();
    const $buttons = $('#btnUploadMatrixVersion, #btnSubmitScmModal');

    $.ajax({
        url: 'upload_csr_matrix_version',
        method: 'POST',
        data: new FormData($qasForm[0]),
        contentType: false,
        processData: false,
        cache: false,
        beforeSend: () => $buttons.prop('disabled', true),
        success: function (response) {
            if (response.result === 1) {
                showSuccess(response.msg || 'CSR Matrix uploaded.');
                refreshCSRAfterAction(csrId, dtCSR);
            } else if (response.error) {
                showValidationErrors(response.error);
            }
        },
        error: function (xhr) {
            console.error('CSR Matrix upload failed:', xhr.responseText);
            const json = xhr.responseJSON ?? {};

            if (json.error) {
                showValidationErrors(json.error);
            } else {
                showError(json.message || 'Failed to upload the CSR Matrix.');
            }

            // Status changed, not allowed, or CSR gone: show the current state
            if ([403, 404, 409].includes(xhr.status) || (xhr.status === 422 && json.error?.status)) {
                refreshCSRAfterAction(csrId, dtCSR);
            }
        },
        complete: () => $buttons.prop('disabled', false),
    });
}

// QAS: For QAS Review -> For SCM Approval
function submitCSRToScm(id, dtCSR) {
    $.ajax({
        type: 'POST',
        url: 'submit_csr_to_scm',
        data: { id },
        dataType: 'json',
        success: function (response) {
            if (response.success == true) {
                showCSRSavedResult(response.message, response.email);
            }
            refreshCSRAfterAction(id, dtCSR);
        },
        error: function (xhr) {
            console.error('Submit to SCM failed:', xhr.responseText);
            showError(xhr.responseJSON?.message || 'Failed to submit the CSR for SCM approval.');
            refreshCSRAfterAction(id, dtCSR);
        }
    });
}

// SCM: approve (-> For Review) or disapprove (-> For QAS Review, remarks required)
function actCSRScmApproval(id, decision, remarks, dtCSR) {
    $.ajax({
        type: 'POST',
        url: 'act_csr_scm_approval',
        data: { id, decision, remarks },
        dataType: 'json',
        success: function (response) {
            if (response.success == true) {
                showCSRSavedResult(response.message, response.email);
            }
            refreshCSRAfterAction(id, dtCSR);
        },
        error: function (xhr) {
            console.error('SCM approval failed:', xhr.responseText);
            showError(xhr.responseJSON?.message || 'Failed to save the SCM decision.');
            refreshCSRAfterAction(id, dtCSR);
        }
    });
}

function bindQasScmEvents($table, $modal, dtCSR) {
    const confirmText = 'Submit this CSR for SCM approval? The latest CSR Matrix version is sent to SCM.';

    // List button (For QAS Review, QAS Staff)
    $table.on('click', '.btnSubmitScm', function () {
        const id = $(this).data('id');
        confirmAction(confirmText, () => submitCSRToScm(id, dtCSR));
    });

    // Same action from the modal
    $('#btnSubmitScmModal').on('click', function () {
        const id = $modal.data('csrId');
        // A file picked but not uploaded yet would be lost: upload it first
        if ($('#matrixExcelAttachment').val()) {
            showWarning('Upload the selected CSR Matrix first (Upload New Version), or clear the file, then submit.');
            return;
        }
        confirmAction(confirmText, () => submitCSRToScm(id, dtCSR));
    });

    $('#formCSRQasMatrix').on('submit', function (e) {
        e.preventDefault();
        uploadCSRMatrixVersion($(this), dtCSR);
    });

    $('#btnScmApproved').on('click', function () {
        const id = $modal.data('csrId');
        promptCSRApproval('approve', (remarks) => actCSRScmApproval(id, 'approve', remarks, dtCSR));
    });

    $('#btnScmDisapproved').on('click', function () {
        const id = $modal.data('csrId');
        promptCSRApproval('disapprove', (remarks) => actCSRScmApproval(id, 'disapprove', remarks, dtCSR));
    });
}

// confirmAction, showSuccess, showError, showWarning, showValidationErrors: see Common.js

/* ---------- Dropdowns ---------- */

/**
 * Document No. list for ADD and for EDIT while Pending. Each option carries its title/rev for the readonly fields.
 * savedDocument (EDIT): { document_no, document_title, revision_no }. It is selected, shows the SAVED Title and
 * Rev No. (the server keeps them when the Document No. is not changed), and stays listed even if no longer active.
 * Only the latest request for this select may fill it.
 */
function getCSRDocumentNoList($select, savedDocument = null) {
    cancelCSRDocumentNoList($select);
    const requestSeq = $select.data('documentNoSeq');

    $select.html('<option value="" disabled selected>--Loading--</option>');

    $.ajax({
        method: 'get',
        url: 'get_csr_document_list',
        dataType: 'json',
        success: function (response) {
            if ($select.data('documentNoSeq') !== requestSeq) return;

            $select.html('<option value="" disabled selected> Select Document No. </option>');

            response.forEach((doc) => {
                $('<option>', { value: doc.doc_no, text: `${doc.doc_no}` })
                    .data({ title: doc.doc_title, rev: doc.rev_no })
                    .appendTo($select);
            });

            const savedNo = savedDocument?.document_no;
            if (savedNo) {
                let $saved = $select.find('option').filter(function () { return this.value === savedNo; }).first();

                if (!$saved.length) {
                    $saved = $('<option>', { value: savedNo, text: `${savedNo} - ${savedDocument.document_title ?? ''}` }).appendTo($select);
                }

                $saved.data({ title: savedDocument.document_title, rev: savedDocument.revision_no });
                $select.val(savedNo);
            }

            $select.trigger('change');
        },
        error: function (xhr) {
            if ($select.data('documentNoSeq') !== requestSeq) return;

            $select.html('<option value="" disabled selected> -- Reload Again -- </option>');
            console.error('Document No. list failed:', xhr.responseText);
        }
    });
}

/**
 * Makes any Document No. list request still running for this select ignore its reply.
 */
function cancelCSRDocumentNoList($select) {
    $select.data('documentNoSeq', ($select.data('documentNoSeq') ?? 0) + 1);
}

/**
 * Business Process multi-select (options are rendered by the Blade from config('csr.business_processes')).
 * Selects the saved values that are in the list. Edit: a saved value no longer in the list is dropped,
 * so the user must pick from the list (the server accepts listed values only).
 * keepSaved (read-only modal): saved values not in the list are added as extra options, so old CSRs still show them.
 */
function setCSRBusinessProcesses($select, savedValues, { keepSaved = false } = {}) {
    const values = (Array.isArray(savedValues) ? savedValues : [savedValues])
        .map((value) => String(value ?? '').trim())
        .filter(Boolean);

    if (keepSaved) {
        values.forEach((value) => {
            const exists = $select.find('option').filter(function () { return this.value === value; }).length > 0;
            if (!exists) {
                $('<option>', { value, text: value, 'data-legacy': '1' }).appendTo($select);
            }
        });
    }

    $select.val(values.filter((value) => $select.find('option').filter(function () { return this.value === value; }).length > 0))
        .trigger('change');
}

// Back to no selection, without the extra options a read-only CSR added
function resetCSRBusinessProcesses($select) {
    $select.find('option[data-legacy]').remove();
    $select.val([]).trigger('change');
}

// DataTables render for the "Business Process" column: plain text for search/sort, badges for display
function renderCSRBusinessProcesses(data, type) {
    const text = data ?? '';
    if (type !== 'display') return text;

    const values = String(text).split(',').map((value) => value.trim()).filter(Boolean);
    if (!values.length) return '<center>N/A</center>';

    // .text(): values are stored data
    const $wrap = $('<center>');
    values.forEach((value) => {
        $('<span>', { class: 'badge rounded-pill bg-secondary mr-1 mb-1', text: value }).appendTo($wrap);
    });
    return $wrap.prop('outerHTML');
}

/* ---------- YEC Email Recipients (filtered by business process) ---------- */

let csrRecipientSeq = 0; // a late list reply for an older business process selection must not fill the dropdown

const CSR_RECIPIENT_HINTS = {
    noBusinessProcess: 'Select a business process first',
    noMatch:           'No YEC email recipient found for this business process',
    loading:           'Loading email recipients...',
    failed:            'Failed to load email recipients.',
};

const formatCSRRecipient = (recipient) => `${recipient.name} <${recipient.email}> (${recipient.section})`;

// Hint under the select and the text of an empty dropdown ('' hides the hint)
function setCSRRecipientHint($select, text) {
    $select.data('emptyText', text || '');
    $select.closest('.form-group').find('.csr-recipients-hint').text(text || '').toggleClass('d-none', !text);
}

// Add / reset: no options until a business process is picked
function resetCSRRecipients($select) {
    csrRecipientSeq++;
    $select.removeData('pendingRecipients').data('recipientMode', 'edit');
    $select.empty().trigger('change');
    setCSRRecipientHint($select, CSR_RECIPIENT_HINTS.noBusinessProcess);
}

// View mode: the saved recipients exactly as saved (no list request, no filter)
function showSavedCSRRecipients($select, savedRecipients) {
    csrRecipientSeq++;
    $select.removeData('pendingRecipients').data('recipientMode', 'view').empty();
    savedRecipients.forEach((recipient) => {
        $('<option>', { value: recipient.id, text: formatCSRRecipient(recipient), selected: true }).appendTo($select);
    });
    $select.trigger('change');
    setCSRRecipientHint($select, '');
}

// Edit mode: the saved recipients to reselect once the filtered list is loaded
function setCSRPendingRecipients($select, savedRecipients) {
    $select.data({
        recipientMode: 'edit',
        pendingRecipients: savedRecipients.map((recipient) => ({ id: String(recipient.id), label: formatCSRRecipient(recipient) })),
    });
}

/**
 * Loads the active YEC recipients of the selected business processes (the server uses the same lookup as its
 * save check). Selected recipients that are still listed stay selected; the others are removed and named in a warning.
 */
function reloadCSRRecipientOptions($select, businessProcesses) {
    const seq = ++csrRecipientSeq;
    const current = $select.find('option:selected').map(function () {
        return { id: String(this.value), label: $(this).text() };
    }).get();
    const wanted = $select.data('pendingRecipients') ?? current; // saved recipients on the first load of Edit

    if (!businessProcesses.length) {
        // Kept until a business process is picked again
        $select.data('pendingRecipients', wanted).empty().trigger('change');
        setCSRRecipientHint($select, CSR_RECIPIENT_HINTS.noBusinessProcess);
        return;
    }

    setCSRRecipientHint($select, CSR_RECIPIENT_HINTS.loading);

    $.ajax({
        method: 'get',
        url: 'get_csr_email_recipients',
        data: { business_process: businessProcesses },
        dataType: 'json',
        success: function (response) {
            if (seq !== csrRecipientSeq) return;

            const list = Array.isArray(response) ? response : [];
            const listedIds = list.map((recipient) => String(recipient.id));
            const kept = wanted.filter((item) => listedIds.includes(item.id));
            const removed = wanted.filter((item) => !listedIds.includes(item.id));

            $select.removeData('pendingRecipients').empty();
            list.forEach((recipient) => {
                $('<option>', { value: recipient.id, text: formatCSRRecipient(recipient) }).appendTo($select);
            });
            $select.val(kept.map((item) => item.id)).trigger('change');

            setCSRRecipientHint($select, list.length ? '' : CSR_RECIPIENT_HINTS.noMatch);

            if (removed.length) {
                showWarning(`These email recipients were removed because they don't match the selected business process or are no longer active: ${removed.map((item) => item.label).join(', ')}`);
            }
        },
        error: function (xhr) {
            if (seq !== csrRecipientSeq) return;

            console.error('Email recipients list failed:', xhr.responseText);
            $select.data('pendingRecipients', wanted).empty().trigger('change'); // reselected on the next successful load
            setCSRRecipientHint($select, CSR_RECIPIENT_HINTS.failed);
            showError(CSR_RECIPIENT_HINTS.failed);
        }
    });
}

/**
 * Stops any Section Head list request still running for this select; its reply is then ignored.
 */
function cancelCSRSectionHeads($select) {
    $select.data('sectionHeadSeq', ($select.data('sectionHeadSeq') ?? 0) + 1);

    const pendingXhr = $select.data('sectionHeadXhr');
    if (pendingXhr) {
        pendingXhr.abort();
        $select.removeData('sectionHeadXhr');
    }
}

/**
 * Active Section Heads (position 3) of the CSR's business process group; the server filters the list.
 * The saved Section Head is selected only while still in that list, otherwise the selection resets.
 * Only the latest request for this select may fill it (a late reply for a previously opened CSR is ignored).
 * keepSaved ({ id, name, section }, read-only modal): the saved Section Head is listed and selected even if no longer eligible.
 */
function getCSRSectionHeads($select, csrId, savedSectionHeadId = null, { keepSaved = null } = {}) {
    cancelCSRSectionHeads($select);
    const requestSeq = $select.data('sectionHeadSeq');

    $select.html('<option value="" disabled selected>--Loading--</option>').trigger('change');

    const xhr = $.ajax({
        method: 'get',
        url: 'get_csr_section_heads',
        data: { csr_id: csrId },
        dataType: 'json',
        success: function (response) {
            if ($select.data('sectionHeadSeq') !== requestSeq) return;

            let users = response.users ?? [];

            if (keepSaved?.id && !users.some((user) => String(user.id) === String(keepSaved.id))) {
                users = users.concat([{ id: keepSaved.id, name: keepSaved.name, section: keepSaved.section }]);
            }

            if (!users.length) {
                // Required select with only a disabled option: Save Review stays blocked
                $select.empty()
                    .append($('<option>', { value: '', text: response.message || 'No Section Head found for this business process', disabled: true, selected: true }))
                    .trigger('change');
                return;
            }

            $select.html('<option value="" disabled selected> Select Section Head </option>');

            users.forEach((user) => {
                $('<option>', { value: user.id, text: user.section ? `${user.name} (${user.section})` : user.name }).appendTo($select);
            });

            if (savedSectionHeadId && users.some((user) => String(user.id) === String(savedSectionHeadId))) {
                $select.val(String(savedSectionHeadId));
            }
            $select.trigger('change');
        },
        error: function (xhr) {
            if (xhr.statusText === 'abort' || $select.data('sectionHeadSeq') !== requestSeq) return;

            $select.html('<option value="" disabled selected> -- Reload Again -- </option>').trigger('change');
            console.error('Section Head list failed:', xhr.responseText);
        },
        complete: function () {
            if ($select.data('sectionHeadSeq') === requestSeq) {
                $select.removeData('sectionHeadXhr');
            }
        }
    });

    $select.data('sectionHeadXhr', xhr);
}
