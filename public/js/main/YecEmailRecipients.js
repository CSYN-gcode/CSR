
$(document).ready(function () {
    // --------------------------------------
    // Cache DOM elements
    // --------------------------------------
    const $table = $('#tblYecEmailRecipients');
    const $form = $('#formYecEmailRecipients');
    const $modal = $('#modalAddYecEmailRecipients');

    // --------------------------------------
    // Initialize global AJAX setup (once per project)
    // --------------------------------------
    $.ajaxSetup({
        headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
        }
    });

    // --------------------------------------
    // Initialize DataTable
    // --------------------------------------
    const dtYecEmailRecipients = initYecEmailRecipientsTable($table);

    // --------------------------------------
    // Bind all event handlers
    // --------------------------------------
    bindYecEmailRecipientsEvents($table, $form, $modal, dtYecEmailRecipients);
});

/**
 * Reset a form and clear hidden fields
 * @param {string|jQuery} formSelector - the form element or selector
 */
function resetYecEmailRecipientForm(formSelector) {
    const $form = $(formSelector);
    $form[0].reset();
    $form.find('input[type="hidden"]').val('');
}

/**
 * Initialize DataTable
 */
function initYecEmailRecipientsTable($table, url = 'view_yec_email_recipients') {
    return $table.DataTable({
        processing: true,
        serverSide: true,
        ajax: { url: url },
        fixedHeader: true,
        columns: [
            { data: 'action', orderable: false, searchable: false },
            { data: 'name' },
            { data: 'email' },
            { data: 'section' },
            { data: 'status_label' }
        ]
    });
}

/**
 * Bind events for buttons, forms, etc.
 */
function bindYecEmailRecipientsEvents($table, $form, $modal, dtYecEmailRecipients){

    $('#btnShowAddYecEmailRecipientModal').on('click', function () {
        resetYecEmailRecipientForm($form);
        $modal.modal('show');
    });

    // Submit form (Add / Edit)
    $form.on('submit', function (e) {
        e.preventDefault();
        saveYecEmailRecipients($form, $modal, dtYecEmailRecipients);
    });

    // Edit button
    $table.on('click', '.btnEdit', function () {
        const id = $(this).data('id');
        fetchYecEmailRecipientsById(id, $modal);
    });

    // Disable button
    $table.on('click', '.btnDisable', function () {
        const id = $(this).data('id');
        confirmAction('Are you sure you want to disable this recipient?', function () {
            updateYecEmailRecipientsStatus(id, dtYecEmailRecipients);
        });
    });

    // Enable button
    $table.on('click', '.btnEnable', function () {
        const id = $(this).data('id');
        confirmAction('Are you sure you want to enable this recipient?', function () {
            updateYecEmailRecipientsStatus(id, dtYecEmailRecipients);
        });
    });
}

/**
 * Save (add/update) YEC email recipient data
 */
function saveYecEmailRecipients($form, $modal, dtYecEmailRecipients) {
    $.ajax({
        type: 'POST',
        url: 'add_yec_email_recipients',
        data: $form.serialize(),
        dataType: 'json',
        success: function (response) {
            if (response.result === 1) {
                dtYecEmailRecipients.draw(false);
                $modal.modal('hide');
                $form[0].reset();
                showSuccess('Successfully saved!');
            } else if (response.error) {
                showValidationErrors(response.error);
            }
        },
        error: function (xhr) {
            console.error('Save failed:', xhr.responseText);
            showError('Failed to save data.');
        }
    });
}

/**
 * Fetch YEC email recipient data by ID
 */
function fetchYecEmailRecipientsById(id, $modal) {
    $.ajax({
        type: 'GET',
        url: 'get_yec_email_recipients_by_id',
        data: { id },
        dataType: 'json',
        success: function (response) {
            $('#txtYecEmailRecipientId').val(response.id);
            $('#txtYecEmailRecipientName').val(response.name);
            $('#txtYecEmailRecipientEmail').val(response.email);
            $('#txtYecEmailRecipientSection').val(response.section);

            $modal.modal('show');
        },
        error: function (xhr) {
            console.error('Fetch failed:', xhr.responseText);
            showError('Failed to fetch data.');
        }
    });
}

/**
 * Disable or enable YEC email recipient
 */
function updateYecEmailRecipientsStatus(id, dtYecEmailRecipients) {
    $.ajax({
        type: 'POST',
        url: 'update_yec_email_recipients_status',
        data: { id },
        dataType: 'json',
        success: function (response) {
            if (response.success) {
                showSuccess('Status updated successfully.');
                dtYecEmailRecipients.draw(false);
            }else {
                Swal.fire({
                    title: 'Error',
                    text: response.message,
                    icon: 'error'
                });
            }
        },
        error: function (xhr) {
            console.error('Status update failed:', xhr.responseText);
            showError('Failed to update status.');
        }
    });
}
